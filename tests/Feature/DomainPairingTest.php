<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\DomainName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Eliminare un dominio da una pagina lo segnala sull'altra (Nomi a dominio e Domini). */
class DomainPairingTest extends TestCase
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

    public function test_eliminare_un_nome_gia_puntato_avvisa_che_resta_in_domini(): void
    {
        $name = DomainName::create(['name' => 'pub.it']);
        Domain::create(['name' => 'Pub', 'domain' => 'pub.it', 'is_active' => false]);

        $this->actingAs($this->admin())->delete(route('admin.domain_names.destroy', $name))
            ->assertRedirect(route('admin.domain_names.index'))
            ->assertSessionHas('success')
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'ancora in Domini') && str_contains($m, 'pub.it'));

        $this->assertSame(0, DomainName::count());
        $this->assertSame(1, Domain::count());
    }

    public function test_eliminare_un_nome_non_puntato_non_da_avvisi(): void
    {
        $name = DomainName::create(['name' => 'libero.it']);

        $this->actingAs($this->admin())->delete(route('admin.domain_names.destroy', $name))
            ->assertRedirect()->assertSessionHas('success')->assertSessionMissing('warning');
    }

    public function test_eliminare_un_dominio_avvisa_che_resta_nella_vetrina(): void
    {
        DomainName::create(['name' => 'pub.it']);
        $domain = Domain::create(['name' => 'Pub', 'domain' => 'pub.it', 'is_active' => false]);

        $this->actingAs($this->admin())->delete(route('admin.domains.destroy', $domain))
            ->assertRedirect(route('admin.domains.index'))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'ancora in Nomi a dominio') && str_contains($m, 'pub.it'));

        $this->assertSame(0, Domain::count());
        $this->assertSame(1, DomainName::count());
    }

    public function test_l_eliminazione_in_blocco_avvisa_su_quelli_che_restano(): void
    {
        $a = DomainName::create(['name' => 'a.it']);
        $b = DomainName::create(['name' => 'b.it']);
        DomainName::create(['name' => 'c.it']);
        Domain::create(['name' => 'A', 'domain' => 'a.it', 'is_active' => false]);
        $dominioC = Domain::create(['name' => 'C', 'domain' => 'c.it', 'is_active' => false]);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.domain_names.bulk'), [
            'action' => 'delete', 'scope' => 'selected', 'ids' => [$a->id, $b->id],
        ])->assertRedirect()->assertSessionHas('warning', fn ($m) => str_contains($m, 'a.it') && ! str_contains($m, 'b.it'));

        $this->actingAs($admin)->patch(route('admin.domains.bulk'), [
            'action' => 'delete', 'scope' => 'selected', 'ids' => [$dominioC->id],
        ])->assertRedirect()->assertSessionHas('warning', fn ($m) => str_contains($m, 'c.it'));
    }

    public function test_la_conferma_prima_di_eliminare_dice_dove_resta(): void
    {
        DomainName::create(['name' => 'pub.it']);
        DomainName::create(['name' => 'libero.it']);
        Domain::create(['name' => 'Pub', 'domain' => 'pub.it', 'is_active' => false]);
        $admin = $this->admin();

        $html = $this->actingAs($admin)->get(route('admin.domain_names.index'))->assertOk()->getContent();
        $this->assertStringContainsString('anche in Domini', $html);
        $this->assertSame(1, substr_count($html, 'anche in Domini'));

        $this->actingAs($admin)->get(route('admin.domains.index'))->assertOk()->assertSee('Nomi a dominio, nella vetrina pubblica', false);
    }

    public function test_l_avviso_si_vede_nella_pagina(): void
    {
        $this->actingAs($this->admin())->withSession(['warning' => 'Attenzione: prova'])
            ->get(route('admin.domain_names.index'))->assertSee('Attenzione: prova')->assertSee('ksm-alert--warning', false);
    }
}
