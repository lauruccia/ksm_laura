<?php

namespace Tests\Feature;

use App\Models\CompanyCategory;
use App\Models\Domain;
use App\Models\DomainName;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\User;
use App\Support\DomainNameList;
use App\Support\Domains\CategoryAssignment;
use App\Support\Domains\DnsResolver;
use App\Support\Punycode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

/** Aggiunta dei nomi da Serverplan e SupportHost, e categorie assegnate in blocco ai domini. */
class DomainImportAndCategoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Niente DNS vero nei test: ogni dominio risulta libero.
        $this->app->instance(DnsResolver::class, new FakeDnsResolver);
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(
            ['slug' => Role::SUPER_ADMIN],
            ['name' => 'Super amministratore', 'is_system' => true]
        );

        return User::create([
            'name' => 'Amministratore',
            'email' => 'admin'.uniqid().'@example.test',
            'password' => 'password',
            'user_type' => 'admin',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    private const SERVERPLAN = <<<'CSV'
Hostname,Product,ID,Status,Expire Date,Creation Date
koaching.it,Mantenimento dominio,1044267,Attivo,2027-11-19,2026-11-19
amministrazione@pec.dominointerni.it,Email Certificata 1GB,570948,Attivo,2027-10-27,2026-10-27
amministrazione@pec.dominointerni.it,Mantenimento dominio,570947,Attivo,2027-10-27,2026-10-27
xn--lamss-6ra.it,Mantenimento dominio,1038013,Attivo,2027-10-07,2026-10-07
v00sqm-vmmagento.sphostserver.com,VPS Professional,1012085,Attivo,2026-12-24,2026-02-20
caffèhaiti.it,Mantenimento dominio,490204,Attivo,2027-01-26,2024-01-26
kosmopay.it,Reseller Linux Pro,503828,Attivo,2027-05-20,2024-05-20
kosmopay.it,Mantenimento dominio,471791,Attivo,2027-08-10,2023-08-10
kosmoprof.eu,Mantenimento dominio,386269,Attivo,2027-07-09,2021-07-08
kosmoprof.eu,Mantenimento dominio,377259,Attivo,2027-04-28,2021-04-28
evosrent.it,Mantenimento dominio,481206,Scaduto,2026-11-07,2023-11-07
vecchio.it,Mantenimento dominio,481207,Attivo,2026-01-01,2023-11-07
CSV;

    public function test_il_punycode_va_e_torna(): void
    {
        $this->assertSame('xn--lamss-6ra.it', Punycode::toAscii('lamèss.it'));
        $this->assertSame('xn--bcher-kva.de', Punycode::toAscii('bücher.de'));
        $this->assertSame('xn--mnchen-3ya.de', Punycode::toAscii('münchen.de'));
        $this->assertSame('lamèss.it', Punycode::toUnicode('xn--lamss-6ra.it'));
        $this->assertSame('caffèhaiti.it', Punycode::toUnicode(Punycode::toAscii('caffèhaiti.it')));
        $this->assertSame('pub.it', Punycode::toAscii('pub.it'));
    }

    public function test_i_nomi_con_accento_si_salvano_in_punycode(): void
    {
        $host = DomainNameList::normalize('www.Caffèhaiti.it');

        $this->assertStringStartsWith('xn--', $host);
        $this->assertSame('caffèhaiti.it', DomainNameList::unicode($host));
        $this->assertSame('Servizi e imprese', DomainNameList::theme('rishò.it'));
        $this->assertSame('Ristoranti e cibo', DomainNameList::theme('caffèhaiti.it'));
        $this->assertSame('www.caffèhaiti.it', DomainName::create(['name' => 'caffèhaiti.it'])->display);
    }

    public function test_il_csv_serverplan_tiene_solo_i_domini_attivi(): void
    {
        $parsed = DomainNameList::parseSource(self::SERVERPLAN, '2026-12-03');

        $this->assertEqualsCanonicalizing(
            ['koaching.it', 'xn--lamss-6ra.it', DomainNameList::normalize('caffèhaiti.it'), 'kosmopay.it', 'kosmoprof.eu'],
            array_values($parsed['valid'])
        );
        $this->assertSame(1, $parsed['duplicates']);

        $reasons = collect($parsed['skipped'])->mapWithKeys(fn ($row) => [$row['host'] => $row['reason']]);

        $this->assertSame('scaduto', $reasons['evosrent.it']);
        $this->assertSame('scaduto', $reasons['vecchio.it']);
        $this->assertStringContainsString('PEC', $reasons['amministrazione@pec.dominointerni.it']);
        $this->assertStringContainsString('VPS Professional', $reasons['v00sqm-vmmagento.sphostserver.com']);
        // Il pacchetto reseller di kosmopay.it non va segnalato: il dominio c'è già fra i validi.
        $this->assertArrayNotHasKey('kosmopay.it', $reasons->all());
    }

    public function test_l_elenco_del_portale_supporthost_si_legge_com_e(): void
    {
        $text = "Dominio\tStato\tProssima scadenza\n"
            ."\t[italianskin.com](https://portal.supporthost.com/domains/38576)\t\t03/12/2026\t\t\t13,97 €\n"
            ."\t[kaffè.it](https://portal.supporthost.com/domains/38589)\t\t04/12/2026\t\t\t5,90 €\n"
            ."\tpiscineprefabbricate.it\t\t04/12/2026\t\t\t5,90 €\n";

        $parsed = DomainNameList::parseSource($text);

        $this->assertEqualsCanonicalizing(
            ['italianskin.com', DomainNameList::normalize('kaffè.it'), 'piscineprefabbricate.it'],
            array_values($parsed['valid'])
        );
        $this->assertSame([], $parsed['invalid']);
    }

    public function test_l_aggiunta_mostra_il_riepilogo_con_i_motivi(): void
    {
        DomainName::create(['name' => 'koaching.it']);

        $this->actingAs($this->admin())->post(route('admin.domain_names.import.store'), [
            'elenco' => "italianskin.com\nkoaching.it\n",
            'file' => UploadedFile::fake()->createWithContent('serverplan.csv', self::SERVERPLAN),
        ])->assertRedirect(route('admin.domain_names.index'));

        $this->assertDatabaseHas('domain_names', ['name' => 'italianskin.com']);
        $this->assertDatabaseHas('domain_names', ['name' => 'xn--lamss-6ra.it']);
        $this->assertDatabaseMissing('domain_names', ['name' => 'evosrent.it']);
        $this->assertDatabaseMissing('domain_names', ['name' => 'v00sqm-vmmagento.sphostserver.com']);

        $message = session('success');
        $this->assertStringContainsString('già presente', $message);
        $this->assertStringContainsString('Scartati', $message);
        $this->assertStringContainsString('Scaduto (2: evosrent.it', $message);
    }

    private function categories(): array
    {
        $mangiare = CompanyCategory::create(['name' => 'Mangiare e bere', 'slug' => 'mangiare']);

        return [
            'ristoranti' => CompanyCategory::create(['name' => 'Ristoranti', 'slug' => 'ristoranti', 'parent_id' => $mangiare->id]),
            'pub' => CompanyCategory::create(['name' => 'Pub', 'slug' => 'pub']),
            'alberghi' => CompanyCategory::create(['name' => 'Alberghi', 'slug' => 'alberghi']),
            'p_ristoranti' => ProductCategory::create(['name' => 'Ristoranti', 'slug' => 'ristoranti']),
            'p_vini' => ProductCategory::create(['name' => 'Vini', 'slug' => 'vini']),
        ];
    }

    public function test_un_nome_gia_presente_viene_segnalato_per_nome_e_non_duplicato(): void
    {
        DomainName::create(['name' => 'iniezionediesel.com']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.domain_names.import.store'), [
            'elenco' => "iniezionediesel.com\nWWW.IniezioneDiesel.com\nnuovo.it\nnuovo.it",
        ])->assertRedirect()->assertSessionHas('success', function (string $message) {
            return str_contains($message, '1 nome aggiunto')
                && str_contains($message, '1 già presente (iniezionediesel.com)')
                && str_contains($message, 'ripetut');
        });

        $this->assertSame(1, DomainName::where('name', 'iniezionediesel.com')->count());
        $this->assertSame(2, DomainName::count());
    }

    public function test_aggiungere_a_mano_un_nome_presente_dice_che_c_e_gia(): void
    {
        DomainName::create(['name' => 'pub.it']);

        $this->actingAs($this->admin())->post(route('admin.domain_names.store'), ['name' => 'www.PUB.it'])
            ->assertSessionHasErrors(['name' => 'Questo nome a dominio è già presente nell\'elenco: non lo aggiungo due volte.']);

        $this->assertSame(1, DomainName::count());
    }

    public function test_il_suggerimento_confronta_il_nome_con_categorie_e_luoghi(): void
    {
        $cat = $this->categories();
        $assignment = new CategoryAssignment;

        $pub = $assignment->suggest('pub.it');
        $this->assertSame($cat['pub']->id, $pub['company']);
        $this->assertNull($pub['product']);

        $kosher = $assignment->suggest('ristorantikosher.com');
        $this->assertSame($cat['ristoranti']->id, $kosher['company']);
        $this->assertSame($cat['p_ristoranti']->id, $kosher['product']);

        $puglia = $assignment->suggest('alberghipuglia.it');
        $this->assertSame($cat['alberghi']->id, $puglia['company']);
        $this->assertSame('Puglia', $puglia['place']);

        // "romani" non è Roma: le città di quattro lettere valgono solo in fondo al nome.
        $this->assertNull($assignment->suggest('quartieriromani.it')['place']);
        $this->assertSame('Roma', $assignment->suggest('servizifunerariroma.it')['place']);

        $nothing = $assignment->suggest('xyzqwerty.it');
        $this->assertNull($nothing['company']);
    }

    public function test_il_csv_assegna_categorie_e_luogo_e_segnala_gli_errori(): void
    {
        $cat = $this->categories();
        Domain::create(['name' => 'Pub', 'domain' => 'pub.it', 'is_active' => false]);
        Domain::create(['name' => 'Alberghi', 'domain' => 'alberghipuglia.it', 'is_active' => false]);

        $csv = "dominio;categoria;luogo\n"
            ."www.pub.it;Pub;\n"
            ."alberghipuglia.it;az:Alberghi;Puglia\n"
            ."sconosciuto.it;Pub;\n"
            ."pub.it;Categoria che non c'è;\n";

        $rows = (new CategoryAssignment)->rowsFromCsv($csv);

        $this->assertCount(4, $rows);
        $this->assertSame([$cat['pub']->id], $rows[0]['company']);
        $this->assertNull($rows[0]['product']);
        $this->assertSame('Puglia', $rows[1]['place']);
        $this->assertStringContainsString('non c\'è in Domini', $rows[2]['errors'][0]);
        $this->assertStringContainsString('non c\'è fra le categorie', $rows[3]['errors'][0]);

        $result = (new CategoryAssignment)->apply(array_slice($rows, 0, 2));

        $this->assertSame(['updated' => 2, 'unchanged' => 0, 'activated' => 0], $result);
        $domain = Domain::where('domain', 'alberghipuglia.it')->firstOrFail();
        $this->assertSame([$cat['alberghi']->id], $domain->company_category_ids);
        $this->assertSame('Puglia', $domain->filter_place);
        $this->assertSame('category+city', $domain->type);
        $this->assertFalse($domain->is_active);
    }

    public function test_si_accende_solo_chi_ha_una_categoria_o_un_luogo(): void
    {
        $cat = $this->categories();
        $pub = Domain::create(['name' => 'Pub', 'domain' => 'pub.it', 'is_active' => false]);
        $vuoto = Domain::create(['name' => 'Vuoto', 'domain' => 'vuoto.it', 'is_active' => false]);

        $rows = [
            ['id' => $pub->id, 'domain' => 'pub.it', 'company' => [$cat['pub']->id], 'product' => null, 'place' => null, 'errors' => [], 'note' => ''],
            ['id' => $vuoto->id, 'domain' => 'vuoto.it', 'company' => null, 'product' => null, 'place' => null, 'errors' => [], 'note' => ''],
        ];

        $result = (new CategoryAssignment)->apply($rows, activate: true);

        $this->assertSame(1, $result['activated']);
        $this->assertTrue($pub->fresh()->is_active);
        $this->assertFalse($vuoto->fresh()->is_active);
    }

    public function test_anteprima_dei_suggerimenti_e_applicazione(): void
    {
        $cat = $this->categories();
        $pub = Domain::create(['name' => 'Pub', 'domain' => 'pub.it', 'is_active' => false]);
        $altro = Domain::create(['name' => 'Altro', 'domain' => 'xyzqwerty.it', 'is_active' => false]);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.domains.categories.suggest'))
            ->assertOk()
            ->assertSee('pub.it')
            ->assertSee('nessun suggerimento dal nome');

        // Nell'anteprima non è stato toccato niente.
        $this->assertNull($pub->fresh()->company_category_ids);

        preg_match('/name="token" value="([A-Za-z0-9]+)"/', $response->getContent(), $match);

        $this->actingAs($admin)->post(route('admin.domains.categories.apply'), ['token' => $match[1], 'activate' => '1'])
            ->assertRedirect(route('admin.domains.index'))
            ->assertSessionHas('success');

        $this->assertSame([$cat['pub']->id], $pub->fresh()->company_category_ids);
        $this->assertTrue($pub->fresh()->is_active);
        $this->assertFalse($altro->fresh()->is_active);
    }

    public function test_una_riga_messa_da_parte_non_si_applica(): void
    {
        $cat = $this->categories();
        $pub = Domain::create(['name' => 'Pub', 'domain' => 'pub.it', 'is_active' => false]);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.domains.categories.csv'), ['elenco' => "pub.it;Pub\n"])->assertOk();
        preg_match('/name="token" value="([A-Za-z0-9]+)"/', $response->getContent(), $match);

        $this->actingAs($admin)->post(route('admin.domains.categories.apply'), ['token' => $match[1], 'skip' => [$pub->id]]);

        $this->assertNull($pub->fresh()->company_category_ids);
    }

    public function test_il_csv_delle_proposte_si_scarica_e_si_puo_ricaricare(): void
    {
        $cat = $this->categories();
        Domain::create(['name' => 'Alberghi', 'domain' => 'alberghipuglia.it', 'is_active' => false]);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.domains.categories.suggest'))->assertOk();
        preg_match('/name="token" value="([A-Za-z0-9]+)"/', $response->getContent(), $match);

        $csv = $this->actingAs($admin)->post(route('admin.domains.categories.export'), ['token' => $match[1]])
            ->assertOk()->streamedContent();

        $this->assertStringContainsString('dominio;categoria;luogo', $csv);
        $this->assertStringContainsString('alberghipuglia.it;Alberghi;Puglia', $csv);

        $rows = (new CategoryAssignment)->rowsFromCsv($csv);
        $this->assertSame([$cat['alberghi']->id], $rows[0]['company']);
        $this->assertSame([], $rows[0]['errors']);
    }

    public function test_l_azione_in_blocco_assegna_porta_alla_pagina_e_applica_a_tutti_i_scelti(): void
    {
        $cat = $this->categories();
        $a = Domain::create(['name' => 'A', 'domain' => 'a.it', 'is_active' => false]);
        $b = Domain::create(['name' => 'B', 'domain' => 'b.it', 'is_active' => false]);
        $c = Domain::create(['name' => 'C', 'domain' => 'c.it', 'is_active' => false]);
        $admin = $this->admin();

        $redirect = $this->actingAs($admin)->patch(route('admin.domains.bulk'), [
            'action' => 'assign', 'scope' => 'selected', 'ids' => [$a->id, $b->id],
        ])->assertRedirect();

        $url = $redirect->headers->get('Location');
        $this->assertStringContainsString('domini-categorie', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        $this->actingAs($admin)->get($url)->assertOk()->assertSee('2 domini scelti');

        $this->actingAs($admin)->post(route('admin.domains.categories.chosen'), [
            'token' => $query['s'],
            'company_category_ids' => [$cat['pub']->id],
            'filter_place' => 'Calabria',
            'activate' => '1',
        ])->assertRedirect(route('admin.domains.index'));

        $this->assertSame([$cat['pub']->id], $a->fresh()->company_category_ids);
        $this->assertSame('Calabria', $b->fresh()->filter_place);
        $this->assertTrue($a->fresh()->is_active);
        $this->assertNull($c->fresh()->company_category_ids);
        $this->assertFalse($c->fresh()->is_active);
    }

    public function test_punta_e_proponi_porta_ai_suggerimenti_dei_soli_nomi_scelti(): void
    {
        $this->categories();
        $pub = DomainName::create(['name' => 'pub.it']);
        DomainName::create(['name' => 'pizzerie.it']);
        Domain::create(['name' => 'Estraneo', 'domain' => 'estraneo.it', 'is_active' => false]);

        $check = $this->actingAs($this->admin())->patch(route('admin.domain_names.bulk'), [
            'action' => 'point_assign', 'scope' => 'selected', 'ids' => [$pub->id],
        ])->assertRedirect();
        $token = (string) Str::after($check->headers->get('Location'), 's=');
        $redirect = $this->actingAs($this->admin())->post(route('admin.domain_names.point_confirm'), ['token' => $token])->assertRedirect();

        $this->assertDatabaseHas('domains', ['domain' => 'pub.it', 'is_active' => false]);
        $this->assertDatabaseMissing('domains', ['domain' => 'pizzerie.it']);

        $this->actingAs($this->admin())->get($redirect->headers->get('Location'))
            ->assertOk()
            ->assertSee('pub.it')
            ->assertDontSee('estraneo.it');
    }

    public function test_senza_permesso_non_si_entra(): void
    {
        $this->get(route('admin.domains.categories'))->assertRedirect();
    }
}
