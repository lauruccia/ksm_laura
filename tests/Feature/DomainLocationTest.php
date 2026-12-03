<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\DomainName;
use App\Models\Role;
use App\Models\User;
use App\Support\Domains\DnsResolver;
use App\Support\Domains\DomainLocation;
use App\Support\Domains\DomainLocator;
use App\Support\Domains\HostingServers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

/** Dove punta un dominio rispetto ai 4 server, prima di puntarlo a KSM. */
class DomainLocationTest extends TestCase
{
    use RefreshDatabase;

    private const KSM = '86.107.33.88';

    private const KOSMOPAY = '86.107.37.22';

    private function fakeDns(array $records): void
    {
        $this->app->instance(DnsResolver::class, new FakeDnsResolver($records));
    }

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

    public function test_i_quattro_server_sono_noti_e_uno_e_quello_di_ksm(): void
    {
        $this->assertSame(
            ['86.107.33.88', '86.107.37.22', '86.107.37.50', '5.9.104.78'],
            array_column(HostingServers::all(), 'ip')
        );
        $this->assertSame(self::KSM, HostingServers::ksm()['ip']);
    }

    public function test_se_l_ip_dell_app_e_impostato_decide_lui_quale_e_ksm(): void
    {
        config(['ksm.server.ips' => [self::KOSMOPAY]]);

        $this->assertSame(self::KOSMOPAY, HostingServers::ksm()['ip']);
    }

    public function test_riconosce_libero_ksm_altro_server_ed_esterno(): void
    {
        $this->fakeDns([
            'su-ksm.it' => [self::KSM],
            'su-kosmopay.it' => [self::KOSMOPAY],
            'su-supporthost.it' => ['5.9.104.78'],
            'altrove.it' => ['203.0.113.7'],
            'solo-www.it' => [],
            'www.solo-www.it' => [self::KOSMOPAY],
        ]);
        $locator = app(DomainLocator::class);

        $this->assertSame(DomainLocation::FREE, $locator->locate('libero.it')->state);
        $this->assertSame(DomainLocation::KSM, $locator->locate('su-ksm.it')->state);

        $mine = $locator->locate('su-kosmopay.it');
        $this->assertSame(DomainLocation::MINE, $mine->state);
        $this->assertSame('KosmoPay', $mine->server['name']);
        $this->assertTrue($mine->shouldHold());

        $this->assertSame('SupportHost (stella)', $locator->locate('su-supporthost.it')->server['name']);

        $outside = $locator->locate('altrove.it');
        $this->assertSame(DomainLocation::OUTSIDE, $outside->state);
        $this->assertFalse($outside->shouldHold());
        $this->assertStringContainsString('203.0.113.7', $outside->advice);

        // A volte punta solo il www: il sito sta li'.
        $this->assertSame(DomainLocation::MINE, $locator->locate('solo-www.it')->state);
    }

    public function test_il_consiglio_dice_dove_puntare_i_domini_liberi(): void
    {
        $this->fakeDns([]);

        $this->assertStringContainsString(self::KSM, app(DomainLocator::class)->locate('libero.it')->advice);
    }

    public function test_la_pagina_di_controllo_mostra_dove_sono_e_salta_quelli_su_un_altro_server(): void
    {
        $this->fakeDns(['occupato.it' => [self::KOSMOPAY], 'fuori.it' => ['203.0.113.7']]);
        $ids = collect(['libero.it', 'occupato.it', 'fuori.it'])
            ->map(fn ($name) => DomainName::create(['name' => $name])->id)->all();

        $check = $this->actingAs($this->admin())->patch(route('admin.domain_names.bulk'), [
            'action' => 'point', 'scope' => 'selected', 'ids' => $ids,
        ])->assertRedirect();

        // Nulla viene creato finche' non si conferma.
        $this->assertSame(0, Domain::count());

        $page = $this->actingAs($this->admin())->get($check->headers->get('Location'))->assertOk();
        $page->assertSee('Non punta a nessun server')
            ->assertSee('Su KosmoPay (86.107.37.22)')
            ->assertSee('Fuori dai tuoi server');
        $this->assertMatchesRegularExpression('/value="occupato\.it"[^>]*checked/', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/value="libero\.it"[^>]*checked/', $page->getContent());
    }

    public function test_conferma_punta_solo_i_non_saltati_e_dice_quanti_ne_ha_saltati(): void
    {
        $this->fakeDns(['occupato.it' => [self::KOSMOPAY]]);
        $ids = collect(['libero.it', 'occupato.it'])->map(fn ($name) => DomainName::create(['name' => $name])->id)->all();

        $check = $this->actingAs($this->admin())->patch(route('admin.domain_names.bulk'), [
            'action' => 'point', 'scope' => 'selected', 'ids' => $ids,
        ]);
        $token = Str::after($check->headers->get('Location'), 's=');

        $this->actingAs($this->admin())->post(route('admin.domain_names.point_confirm'), [
            'token' => $token, 'skip' => ['occupato.it', 'estraneo.it'],
        ])->assertRedirect(route('admin.domain_names.index'))
            ->assertSessionHas('success', fn ($message) => str_contains($message, '1 dominio creato') && str_contains($message, '1 saltato'));

        $this->assertSame(['libero.it'], Domain::pluck('domain')->all());
    }

    public function test_si_puo_forzare_un_dominio_gia_su_un_altro_server(): void
    {
        $this->fakeDns(['occupato.it' => [self::KOSMOPAY]]);
        $id = DomainName::create(['name' => 'occupato.it'])->id;

        $check = $this->actingAs($this->admin())->patch(route('admin.domain_names.bulk'), [
            'action' => 'point', 'scope' => 'selected', 'ids' => [$id],
        ]);

        $this->actingAs($this->admin())->post(route('admin.domain_names.point_confirm'), [
            'token' => Str::after($check->headers->get('Location'), 's='),
        ])->assertRedirect();

        $this->assertSame(['occupato.it'], Domain::pluck('domain')->all());
    }

    public function test_una_scelta_scaduta_riporta_all_elenco(): void
    {
        $this->actingAs($this->admin())->get(route('admin.domain_names.point_check', ['s' => 'inesistente']))
            ->assertRedirect(route('admin.domain_names.index'));
        $this->actingAs($this->admin())->post(route('admin.domain_names.point_confirm'), ['token' => 'inesistente'])
            ->assertRedirect(route('admin.domain_names.index'));
    }
}
