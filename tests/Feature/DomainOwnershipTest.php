<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\DomainName;
use App\Models\Role;
use App\Models\User;
use App\Support\Domains\DnsResolver;
use App\Support\Domains\Ownership\DomainOwnership;
use App\Support\Domains\Ownership\DomainOwnershipChecker;
use App\Support\Domains\Ownership\NameserverResolver;
use App\Support\Domains\Ownership\RegistrarInfo;
use App\Support\Domains\Ownership\RegistrarLookup;
use App\Support\Domains\Ownership\WhoisRegistrarLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeDnsResolver;
use Tests\Support\FakeOwnership;
use Tests\TestCase;

/** "Il dominio è ancora nostro?": IP, nameserver e registrar. */
class DomainOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $role = Role::firstOrCreate(
            ['slug' => Role::SUPER_ADMIN],
            ['name' => 'Super amministratore', 'is_system' => true]
        );

        return User::create([
            'name' => 'Amministratore', 'email' => 'admin'.uniqid().'@example.test', 'password' => 'password',
            'user_type' => 'admin', 'role_id' => $role->id, 'is_active' => true,
        ]);
    }

    private function fake(array $addresses = [], array $nameservers = [], array $registrars = []): FakeOwnership
    {
        $ownership = new FakeOwnership($nameservers, $registrars);
        $this->app->instance(DnsResolver::class, new FakeDnsResolver($addresses));
        $this->app->instance(NameserverResolver::class, $ownership);
        $this->app->instance(RegistrarLookup::class, $ownership);

        return $ownership;
    }

    public function test_un_ip_di_un_nostro_server_basta_e_non_chiede_whois(): void
    {
        $fake = $this->fake(['mio.it' => ['86.107.37.22']]);

        $result = app(DomainOwnershipChecker::class)->check('mio.it');

        $this->assertSame(DomainOwnership::MINE, $result->status);
        $this->assertStringContainsString('KosmoPay', $result->note);
        $this->assertSame([], $fake->asked);
    }

    /** Un dominio in Domini con DNS verificato: date di verifica non assegnabili in massa, si impostano a parte. */
    private function connectedDomain(string $host): void
    {
        $domain = Domain::create(['name' => $host, 'domain' => $host, 'is_active' => true]);
        $domain->forceFill(['dns_verified_at' => now(), 'ssl_verified_at' => now()])->save();
    }

    public function test_un_dominio_puntato_a_ksm_e_verificato_e_sempre_nostro(): void
    {
        $fake = $this->fake(['punta.it' => ['203.0.113.9']], ['punta.it' => ['ns1.altro.it']]);
        $this->connectedDomain('punta.it');

        $result = app(DomainOwnershipChecker::class)->check('punta.it');

        $this->assertSame(DomainOwnership::MINE, $result->status);
        $this->assertStringContainsString('Puntato a KSM', $result->note);
        $this->assertSame([], $fake->asked);
    }

    public function test_l_elenco_non_segna_in_rosso_un_dominio_puntato_e_verificato(): void
    {
        $this->fake();
        DomainName::create(['name' => 'punta.it', 'ownership' => 'altrove', 'ownership_note' => 'vecchio esito', 'ownership_checked_at' => now()->subDays(3)]);
        $this->connectedDomain('punta.it');

        $page = $this->actingAs($this->admin())->get(route('admin.domain_names.index'))->assertOk();

        $page->assertSee('Nostro (puntato a KSM)')->assertDontSee('NON PIÙ NOSTRO');
        $this->assertSame(0, substr_count($page->getContent(), 'is-lost'));
    }

    public function test_i_nameserver_di_supporthost_o_serverplan_bastano(): void
    {
        $this->fake([], ['a.com' => ['ns1.supporthost.com'], 'b.it' => ['dns1.serverplan.com']]);
        $checker = app(DomainOwnershipChecker::class);

        $this->assertSame(DomainOwnership::MINE, $checker->check('a.com')->status);
        $this->assertSame(DomainOwnership::MINE, $checker->check('b.it')->status);
    }

    public function test_il_registrar_serverplan_basta_anche_con_dns_altrove(): void
    {
        $this->fake(['c.it' => ['203.0.113.9']], ['c.it' => ['ns1.cloudflare.com']], ['c.it' => new RegistrarInfo('Serverplan s.r.l.')]);

        $result = app(DomainOwnershipChecker::class)->check('c.it');

        $this->assertSame(DomainOwnership::MINE, $result->status);
        $this->assertStringContainsString('Registrar Serverplan', $result->note);
    }

    public function test_registrar_scritto_server_plan_con_lo_spazio_e_nostro(): void
    {
        $this->fake(['d.com' => []], ['d.com' => ['ns1.example.net']], ['d.com' => new RegistrarInfo('Server Plan Srl')]);

        $this->assertSame(DomainOwnership::MINE, app(DomainOwnershipChecker::class)->check('d.com')->status);
    }

    public function test_dns_dnshigh_di_serverplan_basta_per_essere_nostro(): void
    {
        $this->fake(['e.com' => []], ['e.com' => ['ns1.dnshigh.com', 'ns2.dnshigh.com']]);

        $this->assertSame(DomainOwnership::MINE, app(DomainOwnershipChecker::class)->check('e.com')->status);
    }

    public function test_senza_nessun_indizio_e_non_piu_nostro_e_dice_dove_sta(): void
    {
        $this->fake(['perso.it' => ['203.0.113.9']], ['perso.it' => ['ns1.aruba.it']], ['perso.it' => new RegistrarInfo('Aruba S.p.A.')]);

        $result = app(DomainOwnershipChecker::class)->check('perso.it');

        $this->assertSame(DomainOwnership::ELSEWHERE, $result->status);
        $this->assertStringContainsString('Aruba S.p.A.', $result->note);
        $this->assertStringContainsString('ns1.aruba.it', $result->note);
        $this->assertStringContainsString('203.0.113.9', $result->note);
    }

    public function test_un_dominio_libero_nel_registro_non_e_piu_nostro(): void
    {
        $this->fake([], [], ['scaduto.it' => new RegistrarInfo(null, [], false)]);

        $result = app(DomainOwnershipChecker::class)->check('scaduto.it');

        $this->assertSame(DomainOwnership::ELSEWHERE, $result->status);
        $this->assertStringContainsString('Non risulta registrato', $result->note);
    }

    public function test_senza_nessuna_risposta_resta_da_verificare(): void
    {
        $this->fake();

        $this->assertSame(DomainOwnership::UNKNOWN, app(DomainOwnershipChecker::class)->check('muto.it')->status);
    }

    public function test_si_legge_la_risposta_rdap_di_un_com(): void
    {
        $info = WhoisRegistrarLookup::fromRdap([
            'objectClassName' => 'domain',
            'entities' => [['roles' => ['registrar'], 'vcardArray' => ['vcard', [['version', [], 'text', '4.0'], ['fn', [], 'text', 'Internet Domain Service BS Corp']]]]],
            'nameservers' => [['ldhName' => 'NS1.SUPPORTHOST.COM'], ['ldhName' => 'ns2.supporthost.com']],
        ]);

        $this->assertSame('Internet Domain Service BS Corp', $info->registrar);
        $this->assertSame(['ns1.supporthost.com', 'ns2.supporthost.com'], $info->nameservers);
    }

    public function test_si_legge_la_risposta_whois_di_un_it(): void
    {
        $text = "Domain:             koaching.it\nStatus:             ok\n\nRegistrar\n  Organization:     Serverplan s.r.l.\n  Name:             SERVERPLAN-REG\n  Web:              https://www.serverplan.com\n\nNameservers\n  ns1.serverplan.com\n  ns2.serverplan.com\n";

        $info = WhoisRegistrarLookup::fromWhois($text);

        $this->assertSame('Serverplan s.r.l.', $info->registrar);
        $this->assertSame(['ns1.serverplan.com', 'ns2.serverplan.com'], $info->nameservers);
        $this->assertFalse(WhoisRegistrarLookup::fromWhois("Domain: libero.it\nStatus: AVAILABLE\n")->registered);
    }

    public function test_il_giro_controlla_prima_i_mai_controllati_e_rispetta_il_limite(): void
    {
        $this->fake(['a.it' => ['86.107.33.88'], 'b.it' => ['203.0.113.9'], 'c.it' => ['86.107.33.88']], ['b.it' => ['ns.altro.it']], ['b.it' => new RegistrarInfo('Altro')]);
        DomainName::create(['name' => 'a.it', 'ownership' => 'nostro', 'ownership_checked_at' => now()->subDays(60)]);
        DomainName::create(['name' => 'b.it']);
        DomainName::create(['name' => 'c.it', 'ownership' => 'nostro', 'ownership_checked_at' => now()->subDay()]);

        $this->artisan('domains:check-ownership', ['--limit' => 2])->assertSuccessful();

        $b = DomainName::where('name', 'b.it')->first();
        $this->assertSame('altrove', $b->ownership);
        $this->assertSame('Altro', $b->registrar);
        // a.it risaliva a 60 giorni fa: si rivede.
        $this->assertTrue(DomainName::where('name', 'a.it')->first()->ownership_checked_at->isToday());
        // c.it e' stato controllato ieri: non si rivede prima di 30 giorni.
        $this->assertTrue(DomainName::where('name', 'c.it')->first()->ownership_checked_at->isYesterday());
    }

    public function test_l_elenco_evidenzia_i_non_piu_nostri_e_li_filtra(): void
    {
        $this->fake();
        DomainName::create(['name' => 'perso.it', 'ownership' => 'altrove', 'ownership_note' => 'Non è su Serverplan, SupportHost né sui tuoi IP. Registrar: Aruba.', 'ownership_checked_at' => now()]);
        DomainName::create(['name' => 'mio.it', 'ownership' => 'nostro', 'ownership_note' => 'Punta a KosmoPay.', 'ownership_checked_at' => now()]);
        DomainName::create(['name' => 'nuovo.it']);
        $admin = $this->admin();

        $page = $this->actingAs($admin)->get(route('admin.domain_names.index'))->assertOk();
        $page->assertSee('Non più nostri')->assertSee('NON PIÙ NOSTRO')->assertSee('Registrar: Aruba');
        $this->assertSame(1, substr_count($page->getContent(), 'is-lost'));

        $this->actingAs($admin)->get(route('admin.domain_names.index', ['puntamento' => 'non_nostri']))
            ->assertSee('perso.it')->assertDontSee('mio.it')->assertDontSee('nuovo.it');

        $this->actingAs($admin)->get(route('admin.domain_names.index', ['puntamento' => 'da_controllare']))
            ->assertSee('nuovo.it')->assertDontSee('perso.it');
    }

    public function test_il_controllo_in_blocco_e_quello_di_un_solo_nome_salvano_l_esito(): void
    {
        $this->fake(['uno.it' => ['86.107.37.50'], 'due.it' => ['203.0.113.9']], ['due.it' => ['ns.x.it']], ['due.it' => new RegistrarInfo('X')]);
        $uno = DomainName::create(['name' => 'uno.it']);
        $due = DomainName::create(['name' => 'due.it']);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.domain_names.ownership', $uno))
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'Kosmolab'));
        $this->assertSame('nostro', $uno->fresh()->ownership);

        $this->actingAs($admin)->patch(route('admin.domain_names.bulk'), [
            'action' => 'check_ownership', 'scope' => 'selected', 'ids' => [$due->id],
        ])->assertRedirect()->assertSessionHas('warning', fn ($m) => str_contains($m, '1 non più nostro'));
        $this->assertSame('altrove', $due->fresh()->ownership);
    }
}
