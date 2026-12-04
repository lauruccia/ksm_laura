<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyCategory;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use App\Support\PlanCapabilities;
use App\Support\SiteTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Il modello del sito: lo decide l'azienda, poi la categoria, poi la categoria superiore.
 * Senza nessuno vale l'Essenziale, cioe' la scheda di sempre.
 */
class SiteTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function company(array $attributes = []): Company
    {
        $plan = Plan::create([
            'name' => 'Piano '.uniqid(), 'slug' => 'piano-'.uniqid(), 'price' => 1200, 'priority' => 10,
            'duration_days' => null, 'is_active' => true,
            'capabilities' => [
                PlanCapabilities::DIRECTORY, PlanCapabilities::SHOWCASE, PlanCapabilities::DESCRIPTION,
                PlanCapabilities::CONTACT_CARD,
            ],
        ]);

        $owner = User::create([
            'name' => 'Titolare', 'email' => 'titolare'.uniqid().'@example.test',
            'password' => 'password', 'user_type' => 'vendor',
        ]);

        return Company::create($attributes + [
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'name' => 'Mangiasti',
            'slug' => 'mangiasti-'.uniqid(),
            'email' => 'info@mangiasti.test',
            'city' => 'Motta San Giovanni',
            'is_active' => true,
            'company_description' => '<p>Prodotti <strong>calabresi</strong> artigianali.</p>',
        ]);
    }

    public function test_senza_modello_resta_la_scheda_di_sempre(): void
    {
        $company = $this->company();

        $this->assertSame(SiteTemplate::ESSENTIAL, SiteTemplate::for($company));

        $this->get(route('companies.show', $company->slug))
            ->assertOk()
            ->assertSee('ksm-mini', false)
            ->assertDontSee('class="tv"', false);
    }

    public function test_il_modello_della_categoria_si_vede_sul_sito(): void
    {
        $category = CompanyCategory::create(['name' => 'Mangiare e Bere', 'slug' => 'mangiare-e-bere', 'site_template' => 'vetrina']);
        $company = $this->company(['category_id' => $category->id]);

        $this->get(route('companies.show', $company->slug))
            ->assertOk()
            ->assertSee('class="tv"', false)
            ->assertSee('--tv-accent: #9E2A1B', false)
            ->assertSee('<strong>calabresi</strong>', false)
            ->assertSee('Mangiasti');
    }

    public function test_la_sottocategoria_prende_il_modello_della_madre(): void
    {
        $parent = CompanyCategory::create(['name' => 'Mangiare e Bere', 'slug' => 'mangiare-e-bere', 'site_template' => 'vetrina']);
        $child = CompanyCategory::create(['name' => 'Prodotti tipici', 'slug' => 'prodotti-tipici', 'parent_id' => $parent->id]);
        $company = $this->company(['category_id' => $child->id]);

        $this->assertSame('vetrina', SiteTemplate::for($company->load('category.parent')));
    }

    public function test_il_modello_dell_azienda_vince_su_quello_della_categoria(): void
    {
        $category = CompanyCategory::create(['name' => 'Mangiare e Bere', 'slug' => 'mangiare-e-bere', 'site_template' => 'vetrina']);
        $company = $this->company(['category_id' => $category->id, 'site_template' => 'essenziale']);

        $this->assertSame(SiteTemplate::ESSENTIAL, SiteTemplate::for($company->load('category')));
    }

    public function test_un_modello_sconosciuto_non_rompe_il_sito(): void
    {
        $company = $this->company(['site_template' => 'inesistente']);

        $this->assertSame(SiteTemplate::ESSENTIAL, SiteTemplate::for($company));
        $this->get(route('companies.show', $company->slug))->assertOk();
    }

    public function test_il_colore_dell_azienda_si_applica_e_uno_non_valido_no(): void
    {
        $company = $this->company(['site_template' => 'vetrina', 'site_color' => '#1f4e6b']);

        $this->get(route('companies.show', $company->slug))
            ->assertOk()
            ->assertSee('--tv-accent: #1F4E6B', false);

        $company->update(['site_color' => 'red;}</style>']);

        $this->get(route('companies.show', $company->slug))
            ->assertOk()
            ->assertSee('--tv-accent: #9E2A1B', false)
            ->assertDontSee('red;}', false);
    }

    public function test_il_testo_sul_colore_e_scuro_sui_colori_chiari(): void
    {
        $this->assertSame('#FFFFFF', SiteTemplate::onColor('#9E2A1B'));
        $this->assertSame('#1B120D', SiteTemplate::onColor('#F2D14B'));
        $this->assertSame('#FFFFFF', SiteTemplate::onColor('non-un-colore'));
    }

    public function test_l_amministratore_sceglie_modello_e_colore(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([], 200)]);
        $role = Role::firstOrCreate(
            ['slug' => Role::SUPER_ADMIN],
            ['name' => 'Super amministratore', 'is_system' => true]
        );
        $admin = User::create([
            'name' => 'Amministratore', 'email' => 'admin'.uniqid().'@example.test', 'password' => 'password',
            'user_type' => 'admin', 'role_id' => $role->id, 'is_active' => true,
        ]);
        $company = $this->company();

        $payload = [
            'name' => $company->name,
            'login_email' => $company->user->email,
            'plan_id' => $company->plan_id,
            'email' => $company->email,
            'is_active' => '1',
        ];

        $this->actingAs($admin)
            ->put(route('admin.companies.update', $company), $payload + ['site_template' => 'vetrina', 'site_color' => '#2f5d3a'])
            ->assertRedirect()->assertSessionHas('success')->assertSessionHasNoErrors();

        $company->refresh();
        $this->assertSame('vetrina', $company->site_template);
        $this->assertSame('#2f5d3a', $company->site_color);

        // "Usa il colore del modello" toglie quello scelto.
        $this->actingAs($admin)
            ->put(route('admin.companies.update', $company), $payload + ['site_template' => '', 'site_color' => '#2f5d3a', 'site_color_default' => '1'])
            ->assertSessionHasNoErrors();

        $company->refresh();
        $this->assertNull($company->site_template);
        $this->assertNull($company->site_color);

        $this->actingAs($admin)
            ->put(route('admin.companies.update', $company), $payload + ['site_template' => 'sconosciuto'])
            ->assertSessionHasErrors('site_template');
    }
}
