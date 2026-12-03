<?php

namespace Tests\Feature;

use App\Models\CompanyCategory;
use App\Models\Domain;
use App\Models\DomainName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Filtro e colori puntati / non puntati in Nomi a dominio, e accensione dei domini pronti. */
class DomainPointedFilterTest extends TestCase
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

    private function seedNames(): void
    {
        foreach (['libero.it', 'spento.it', 'acceso.it'] as $name) {
            DomainName::create(['name' => $name]);
        }

        Domain::create(['name' => 'spento', 'domain' => 'spento.it', 'is_active' => false]);
        Domain::create(['name' => 'acceso', 'domain' => 'acceso.it', 'is_active' => true]);
    }

    public function test_il_filtro_separa_puntati_e_non_puntati(): void
    {
        $this->seedNames();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.domain_names.index', ['puntamento' => 'non_puntati']))
            ->assertOk()->assertSee('libero.it')->assertDontSee('spento.it')->assertDontSee('acceso.it');

        $this->actingAs($admin)->get(route('admin.domain_names.index', ['puntamento' => 'puntati']))
            ->assertOk()->assertDontSee('libero.it')->assertSee('spento.it')->assertSee('acceso.it');

        $this->actingAs($admin)->get(route('admin.domain_names.index', ['puntamento' => 'da_accendere']))
            ->assertOk()->assertSee('spento.it')->assertDontSee('acceso.it')->assertDontSee('libero.it');
    }

    public function test_le_schede_mostrano_quanti_sono_e_le_righe_si_colorano(): void
    {
        $this->seedNames();

        $page = $this->actingAs($this->admin())->get(route('admin.domain_names.index'))->assertOk();

        $page->assertSee('Non puntati')->assertSee('Puntati e spenti');
        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, 'is-unpointed'));
        $this->assertSame(1, substr_count($html, 'is-pointed-off'));
    }

    public function test_punta_su_tutti_i_risultati_rispetta_il_filtro(): void
    {
        $this->seedNames();
        DomainName::create(['name' => 'altro.it']);

        $check = $this->actingAs($this->admin())->patch(route('admin.domain_names.bulk'), [
            'action' => 'point', 'scope' => 'all', 'puntamento' => 'non_puntati',
        ])->assertRedirect();

        $page = $this->actingAs($this->admin())->get($check->headers->get('Location'))->assertOk();
        $page->assertSee('libero.it')->assertSee('altro.it')->assertDontSee('acceso.it');
    }

    public function test_attiva_in_blocco_accende_solo_chi_ha_categoria_o_luogo(): void
    {
        $category = CompanyCategory::create(['name' => 'Ristoranti', 'slug' => 'ristoranti']);
        $pronto = Domain::create(['name' => 'a', 'domain' => 'a.it', 'is_active' => false, 'company_category_ids' => [$category->id]]);
        $vuoto = Domain::create(['name' => 'b', 'domain' => 'b.it', 'is_active' => false]);

        $this->actingAs($this->admin())->patch(route('admin.domains.bulk'), [
            'action' => 'activate', 'scope' => 'selected', 'ids' => [$pronto->id, $vuoto->id],
        ])->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '1 dominio aggiornato') && str_contains($m, 'senza categoria'));

        $this->assertTrue($pronto->fresh()->is_active);
        $this->assertFalse($vuoto->fresh()->is_active);
    }

    public function test_accendi_i_pronti_accende_in_un_colpo_solo_quelli_con_categoria_o_luogo(): void
    {
        $category = CompanyCategory::create(['name' => 'Ristoranti', 'slug' => 'ristoranti']);
        $conCategoria = Domain::create(['name' => 'a', 'domain' => 'a.it', 'is_active' => false, 'company_category_ids' => [$category->id]]);
        $conLuogo = Domain::create(['name' => 'c', 'domain' => 'c.it', 'is_active' => false, 'filter_place' => 'Puglia']);
        $vuoto = Domain::create(['name' => 'b', 'domain' => 'b.it', 'is_active' => false]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.domains.index'))->assertOk()->assertSee('Accendi i 2 pronti');

        $this->actingAs($admin)->post(route('admin.domains.activate_ready'))
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '2 domini accesi'));

        $this->assertTrue($conCategoria->fresh()->is_active);
        $this->assertTrue($conLuogo->fresh()->is_active);
        $this->assertFalse($vuoto->fresh()->is_active);

        $this->actingAs($admin)->get(route('admin.domains.index'))->assertDontSee('Accendi i ');
    }

    public function test_l_anteprima_delle_categorie_ha_acceso_di_serie(): void
    {
        $this->assertStringContainsString(
            'name="activate" value="1" checked',
            file_get_contents(resource_path('views/admin/domains/categories-preview.blade.php'))
        );
    }
}
