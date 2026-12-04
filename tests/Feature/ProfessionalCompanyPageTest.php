<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyCategory;
use App\Models\Plan;
use App\Models\User;
use App\Support\PlanCapabilities;
use App\Support\SiteTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfessionalCompanyPageTest extends TestCase
{
    use RefreshDatabase;

    private function company(array $attributes = [], ?array $capabilities = null): Company
    {
        $plan = Plan::create(['name' => 'Vetrina', 'slug' => 'vetrina-'.uniqid(), 'price' => 100, 'priority' => 20, 'duration_days' => null, 'is_active' => true, 'capabilities' => $capabilities ?? PlanCapabilities::keys()]);
        $user = User::create(['name' => 'Titolare', 'email' => uniqid().'@example.test', 'password' => 'password', 'user_type' => 'vendor', 'is_active' => true]);
        return Company::create($attributes + ['user_id' => $user->id, 'plan_id' => $plan->id, 'name' => 'Azienda di prova', 'slug' => 'azienda-'.uniqid(), 'is_active' => true, 'email' => 'contatti@example.test', 'phone' => '01234567', 'company_description' => '<p>Una storia <strong>da conoscere</strong>.</p>', 'site_sections' => [['title' => 'Consulenza', 'content' => '<p>Un confronto personale.</p>'], ['title' => 'Realizzazioni', 'content' => '<p>Il nostro lavoro.</p>']]]);
    }

    public function test_tutti_i_modelli_rendono_dati_reali_e_ancore_esistenti(): void
    {
        $company = $this->company();
        foreach (array_keys(config('company-templates')) as $template) {
            $company->update(['site_template' => $template]);
            $page = $this->get(route('companies.show', $company->slug))->assertOk()
                ->assertSee('cp--'.$template, false)->assertSee('Azienda di prova')->assertSee('Consulenza')
                ->assertSee('Un confronto personale.')->assertSee(route('companies.contact', $company->slug), false);
            $html = $page->getContent();
            preg_match_all('/href="#([^" ]+)"/', $html, $matches);
            foreach ($matches[1] as $anchor) {
                $this->assertMatchesRegularExpression('/id="'.preg_quote($anchor, '/').'"/', $html, "$template: $anchor");
            }
            $this->assertStringNotContainsString('Mangiasti', $html);
            $this->assertStringContainsString('name="subject"', $html);
        }
    }

    public function test_senza_una_scelta_dell_amministratore_nessun_sito_cambia(): void
    {
        foreach (config('company-templates') as $key => $definition) {
            $root = CompanyCategory::create(['name' => $definition['category'], 'slug' => 'categoria-'.$key]);
            $child = CompanyCategory::create(['name' => 'Settore', 'slug' => 'settore-'.$key, 'parent_id' => $root->id]);
            $company = $this->company(['category_id' => $child->id]);
            $this->assertSame(SiteTemplate::ESSENTIAL, SiteTemplate::for($company));
            $root->update(['site_template' => $key]);
            $this->assertSame($key, SiteTemplate::for($company->fresh()));
            $company->update(['site_template' => 'metodo']);
            $this->assertSame('metodo', SiteTemplate::for($company->fresh()));
        }
    }

    public function test_le_foto_e_i_contatti_non_superano_i_permessi_del_piano(): void
    {
        $company = $this->company(['site_template' => 'progetto', 'banner' => 'segreto-banner.jpg', 'logo' => 'segreto-logo.png', 'offer_gallery' => ['segreto-gallery.jpg'], 'address' => 'Indirizzo riservato'], [PlanCapabilities::SHOWCASE, PlanCapabilities::DIRECTORY]);
        $this->get(route('companies.show', $company->slug))->assertOk()
            ->assertDontSee('segreto-')->assertDontSee('Indirizzo riservato')->assertDontSee('contatti@example.test')
            ->assertDontSee('id="contatti"', false)->assertDontSee('id="recensioni"', false)->assertDontSee('id="galleria"', false);
    }

    public function test_il_sito_aziendale_ha_la_sua_testata_senza_la_cornice_del_portale(): void
    {
        $company = $this->company(['custom_domain' => 'azienda.test', 'site_template' => 'dispensa']);
        $this->get('http://azienda.test/')->assertOk()->assertSee('cp-brand', false)
            ->assertDontSee('brand-header', false)->assertDontSee('Altre aziende del territorio');
    }

    public function test_il_logo_aziendale_non_sostituisce_quello_del_portale(): void
    {
        $company = $this->company(['site_template' => 'metodo', 'logo' => 'logo-specifico-azienda.png']);
        $html = $this->get(route('companies.show', $company->slug))->assertOk()->getContent();
        preg_match('/<header class="brand-header.*?<\/header>/s', $html, $header);
        $this->assertArrayHasKey(0, $header);
        $this->assertStringNotContainsString('logo-specifico-azienda.png', $header[0]);
        $this->assertStringContainsString('logo-specifico-azienda.png', $html);
    }

    public function test_il_titolare_salva_testi_e_sezioni_ripulite_e_puo_svuotarle(): void
    {
        $company = $this->company();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([], 200)]);
        $payload = ['name' => $company->name, 'site_template' => 'metodo', 'site_color' => '#112233', 'site_headline' => 'Il nostro metodo', 'site_intro' => 'Un contatto diretto.', 'site_sections' => [['title' => 'Consulenza', 'content' => '<h2 onclick="x()">Il primo incontro</h2><script>x()</script>']]];
        $this->actingAs($company->user)->put(route('vendor.profile.update'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $fresh = $company->fresh();
        $this->assertNull($fresh->site_template);
        $this->assertNull($fresh->site_color);
        $this->assertSame('Il nostro metodo', $fresh->site_headline);
        $this->assertSame('<h2>Il primo incontro</h2>', $fresh->site_sections[0]['content']);
        $payload['site_sections'] = [['title' => '', 'content' => '<p><br></p>']];
        $this->put(route('vendor.profile.update'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([], $company->fresh()->site_sections);
    }

    public function test_l_anteprima_usa_le_modifiche_senza_scriverle_sul_database(): void
    {
        $company = $this->company(['site_template' => 'dispensa']);
        $this->actingAs($company->user)->post(route('vendor.profile.preview'), ['name' => 'Nome in anteprima', 'site_template' => 'progetto', 'site_headline' => 'Un nuovo titolo', 'site_sections' => [['title' => 'Progetto non salvato', 'content' => '<p>Testo nuovo</p>']]])
            ->assertOk()->assertSee('cp--dispensa', false)->assertDontSee('cp--progetto', false)->assertSee('Un nuovo titolo')->assertSee('Progetto non salvato')->assertSee('noindex,follow', false)->assertSee('data-preview', false)->assertSee('fieldset disabled', false);
        $this->assertSame('dispensa', $company->fresh()->site_template);
        $this->assertSame('Azienda di prova', $company->fresh()->name);
        $this->assertSame('Consulenza', $company->fresh()->site_sections[0]['title']);
    }

    public function test_l_anteprima_non_e_pubblica_e_non_prende_l_id_di_un_altra_azienda(): void
    {
        $company = $this->company();
        $this->post(route('vendor.profile.preview'), ['name' => 'Prova'])->assertRedirect(route('login'));
        $this->actingAs($company->user)->post(route('admin.companies.preview', $company), ['name' => 'Prova'])->assertForbidden();
    }

    public function test_la_validazione_rifiuta_sezioni_senza_titolo(): void
    {
        $company = $this->company();
        $this->actingAs($company->user)->put(route('vendor.profile.update'), ['name' => $company->name, 'site_sections' => [['title' => '', 'content' => '<p>Testo presente</p>']]])
            ->assertSessionHasErrors(['site_sections.0.title']);
    }

    public function test_gli_orari_seguono_la_vetrina_del_piano(): void
    {
        $hours = ['Monday' => ['start' => '09:00', 'end' => '18:00']];
        $with = $this->company(['site_template' => 'metodo', 'working_hours' => $hours]);
        $this->get(route('companies.show', $with->slug))->assertOk()->assertSee('Orari di apertura')->assertSee('09:00');

        $without = $this->company(['site_template' => 'metodo', 'working_hours' => $hours], [PlanCapabilities::DIRECTORY, PlanCapabilities::DESCRIPTION]);
        $this->get(route('companies.show', $without->slug))->assertOk()
            ->assertDontSee('Orari di apertura')->assertDontSee('id="orari"', false)->assertDontSee('09:00');
    }

    public function test_chi_vende_ha_il_carrello_nella_testata_dell_azienda(): void
    {
        $shop = $this->company(['custom_domain' => 'negozio.test', 'site_template' => 'dispensa']);
        $this->get('http://negozio.test/')->assertOk()->assertSee(route('cart.index'), false);

        $plain = $this->company(['site_template' => 'dispensa'], [PlanCapabilities::SHOWCASE, PlanCapabilities::DIRECTORY, PlanCapabilities::CONTACT_CARD]);
        $this->get(route('companies.show', $plain->slug))->assertOk()->assertDontSee('class="cp-button" href="'.route('cart.index').'"', false);
    }
}
