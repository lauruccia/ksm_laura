<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyCategory;
use App\Models\Order;
use App\Models\ProductBrand;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Azioni in blocco sugli elenchi di amministrazione: aziende, utenti,
 * ordini e anagrafiche. Le eliminazioni valgono solo sulle righe spuntate.
 */
class AdminBulkActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['slug' => Role::SUPER_ADMIN], ['name' => 'Super amministratore', 'is_system' => true]);
        $this->admin = User::create([
            'name' => 'Amministratore', 'email' => 'admin@example.test', 'password' => 'password',
            'user_type' => 'admin', 'role_id' => $role->id, 'is_active' => true,
        ]);
    }

    private function company(string $name, bool $active = true): Company
    {
        $owner = User::create(['name' => $name, 'email' => str($name)->slug().'@example.test', 'password' => 'password', 'user_type' => 'vendor']);

        return Company::create(['user_id' => $owner->id, 'name' => $name, 'slug' => str($name)->slug(), 'is_active' => $active]);
    }

    public function test_le_aziende_si_spengono_su_tutti_i_risultati_ma_si_eliminano_solo_a_mano(): void
    {
        $bar = $this->company('Bar Centrale');
        $bakery = $this->company('Bar Pasticceria');
        $shop = $this->company('Ferramenta');

        $this->actingAs($this->admin)
            ->patch(route('admin.companies.bulk'), ['action' => 'deactivate', 'scope' => 'all', 'cerca' => 'Bar'])
            ->assertSessionHas('success', '2 aziende spente.');

        $this->assertFalse($bar->fresh()->is_active);
        $this->assertFalse($bakery->fresh()->is_active);
        $this->assertTrue($shop->fresh()->is_active);

        $this->patch(route('admin.companies.bulk'), ['action' => 'delete', 'scope' => 'all', 'cerca' => 'Bar'])
            ->assertSessionHasErrors('scope');
        $this->assertModelExists($bar);

        $this->patch(route('admin.companies.bulk'), ['action' => 'delete', 'ids' => [$bar->id]])
            ->assertSessionHas('success', '1 azienda eliminata.');
        $this->assertModelMissing($bar);
    }

    public function test_assegnare_il_piano_in_blocco_apre_l_abbonamento_e_accende_le_aziende(): void
    {
        $plan = \App\Models\Plan::create([
            'name' => 'Base', 'slug' => 'base', 'price' => 0, 'priority' => 10, 'duration_days' => 365, 'is_active' => true,
        ]);

        $spenta = $this->company('Bar Spento', active: false);
        $altra = $this->company('Bar Altro', active: false);
        $esclusa = $this->company('Ferramenta', active: false);

        // Un'azienda con un abbonamento attivo: va chiuso, non duplicato.
        $vecchio = \App\Models\CompanySubscription::create([
            'company_id' => $altra->id, 'plan_id' => $plan->id, 'status' => \App\Models\CompanySubscription::ACTIVE,
            'payment_method' => 'admin', 'price' => 0, 'credit' => 0, 'currency' => 'EUR', 'starts_at' => now()->subDay(),
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.companies.bulk'), ['action' => 'assign_plan', 'plan_id' => $plan->id, 'scope' => 'all', 'cerca' => 'Bar'])
            ->assertSessionHas('success');

        foreach ([$spenta, $altra] as $company) {
            $company->refresh();
            $this->assertTrue($company->is_active);
            $this->assertSame($plan->id, $company->plan_id);
            $this->assertSame(1, \App\Models\CompanySubscription::where('company_id', $company->id)
                ->where('status', \App\Models\CompanySubscription::ACTIVE)->count());
        }

        // Fuori dal filtro non si tocca niente.
        $this->assertFalse($esclusa->fresh()->is_active);
        $this->assertNull($esclusa->fresh()->plan_id);
        $this->assertSame(0, \App\Models\CompanySubscription::where('company_id', $esclusa->id)->count());

        // Il vecchio periodo attivo e' stato chiuso.
        $this->assertSame(\App\Models\CompanySubscription::CANCELLED, $vecchio->fresh()->status);

        // Una seconda volta le aziende che hanno gia' quel piano si saltano.
        $this->patch(route('admin.companies.bulk'), ['action' => 'assign_plan', 'plan_id' => $plan->id, 'scope' => 'all', 'cerca' => 'Bar'])
            ->assertSessionHas('success');
        $this->assertSame(1, \App\Models\CompanySubscription::where('company_id', $spenta->id)->count());
    }

    public function test_senza_il_piano_l_assegnazione_in_blocco_non_parte(): void
    {
        $company = $this->company('Bar Centrale', active: false);

        $this->actingAs($this->admin)
            ->patch(route('admin.companies.bulk'), ['action' => 'assign_plan', 'ids' => [$company->id]])
            ->assertSessionHasErrors('plan_id');

        $this->assertFalse($company->fresh()->is_active);
    }

    public function test_gli_utenti_in_blocco_lasciano_fuori_se_stessi_e_chi_ha_un_azienda(): void
    {
        $company = $this->company('Caseificio');
        $buyer = User::create(['name' => 'Cliente', 'email' => 'cliente@example.test', 'password' => 'password', 'user_type' => 'buyer']);

        $this->actingAs($this->admin)
            ->patch(route('admin.users.bulk'), ['action' => 'deactivate', 'scope' => 'all'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertFalse($buyer->fresh()->is_active);

        $this->patch(route('admin.users.bulk'), ['action' => 'delete', 'ids' => [$this->admin->id, $company->user_id, $buyer->id]])
            ->assertSessionHas('success', "1 utente eliminato. 1 lasciato: ha un'azienda collegata.");

        $this->assertModelExists($this->admin);
        $this->assertModelExists($company->user);
        $this->assertModelMissing($buyer);
    }

    public function test_gli_ordini_cambiano_stato_insieme(): void
    {
        $company = $this->company('Caseificio');
        $orders = collect(range(1, 3))->map(fn () => Order::create([
            'company_id' => $company->id, 'user_id' => $this->admin->id, 'subtotal' => 10, 'total' => 10, 'status' => 'paid', 'billing_name' => 'Mario Rossi',
        ]));

        $this->actingAs($this->admin)
            ->patch(route('admin.orders.bulk'), ['action' => 'status', 'status' => 'shipped', 'ids' => $orders->take(2)->pluck('id')->all()])
            ->assertSessionHas('success', '2 ordini segnati come «Spedito».');

        $this->assertSame(['shipped', 'shipped', 'paid'], $orders->map(fn ($order) => $order->fresh()->status)->all());

        $this->get(route('admin.orders.index', ['stato' => 'shipped']))
            ->assertOk()
            ->assertSee('Spedito');
    }

    public function test_le_anagrafiche_si_eliminano_in_blocco_ma_le_categorie_no(): void
    {
        $brands = collect(['Alfa', 'Beta', 'Gamma'])->map(fn ($name) => ProductBrand::create(['name' => $name, 'slug' => strtolower($name)]));

        $this->actingAs($this->admin)
            ->get(route('admin.brands.index'))
            ->assertOk()
            ->assertSee('data-bulk-item', false);

        $this->patch(route('admin.brands.bulk'), ['action' => 'delete', 'ids' => $brands->take(2)->pluck('id')->all()])
            ->assertSessionHas('success', '2 elementi eliminati.');
        $this->assertSame(['Gamma'], ProductBrand::pluck('name')->all());

        // Le categorie non hanno la rotta: la loro eliminazione sposta prima il ramo.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.company_categories.bulk'));
        CompanyCategory::create(['name' => 'Edilizia', 'slug' => 'edilizia']);
        $this->get(route('admin.company_categories.index'))->assertOk()->assertDontSee('data-bulk-item', false);
    }
}
