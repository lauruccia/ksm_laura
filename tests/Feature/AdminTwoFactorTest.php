<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\TwoFactorController;
use App\Models\Role;
use App\Models\User;
use App\Support\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Secondo fattore e restrizione per IP dell'amministrazione.
 */
class AdminTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_senza_il_codice_attivo_si_entra_come_prima(): void
    {
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();
    }

    public function test_con_il_codice_attivo_la_dashboard_chiede_prima_il_codice(): void
    {
        $this->actingAs($this->admin(withTwoFactor: true))
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.two-factor.challenge'));
    }

    public function test_il_codice_giusto_apre_il_pannello(): void
    {
        $admin = $this->admin(withTwoFactor: true);

        $this->actingAs($admin)
            ->post(route('admin.two-factor.verify'), ['code' => Totp::code(self::SECRET)])
            ->assertRedirect();

        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_un_codice_sbagliato_non_apre(): void
    {
        $this->actingAs($this->admin(withTwoFactor: true))
            ->post(route('admin.two-factor.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.two-factor.challenge'));
    }

    public function test_un_codice_di_recupero_vale_una_volta(): void
    {
        $admin = $this->admin(withTwoFactor: true);

        $this->actingAs($admin)
            ->post(route('admin.two-factor.verify'), ['code' => 'abcde-fghij'])
            ->assertSessionHasNoErrors();

        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertSame([], $admin->fresh()->two_factor_recovery_codes);
    }

    public function test_l_attivazione_salva_la_chiave_e_mostra_i_codici_di_recupero(): void
    {
        $admin = $this->admin();

        $this->withSession(['two_factor_setup_secret' => self::SECRET])
            ->actingAs($admin)
            ->post(route('admin.two-factor.enable'), ['code' => Totp::code(self::SECRET)])
            ->assertRedirect(route('admin.two-factor.show'))
            ->assertSessionHas('recovery_codes');

        $this->assertTrue($admin->fresh()->hasTwoFactor());
        $this->assertCount(8, $admin->fresh()->two_factor_recovery_codes);
    }

    public function test_se_obbligatorio_chi_non_lo_ha_va_ad_attivarlo(): void
    {
        config(['ksm.admin.require_2fa' => true]);

        $this->actingAs($this->admin())
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.two-factor.show'));
    }

    public function test_se_obbligatorio_non_si_disattiva(): void
    {
        config(['ksm.admin.require_2fa' => true]);
        $admin = $this->admin(withTwoFactor: true);

        $this->actingAs($admin)
            ->post(route('admin.two-factor.disable'), ['password' => 'password', 'code' => Totp::code(self::SECRET)])
            ->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->hasTwoFactor());
    }

    public function test_da_un_ip_non_ammesso_il_pannello_non_esiste(): void
    {
        config(['ksm.admin.allowed_ips' => ['203.0.113.0/24']]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertNotFound();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    private function admin(bool $withTwoFactor = false): User
    {
        $admin = User::factory()->create([
            'user_type' => 'admin',
            'role_id' => Role::where('slug', Role::SUPER_ADMIN)->firstOrFail()->id,
            'is_active' => true,
        ]);

        if ($withTwoFactor) {
            $admin->forceFill([
                'two_factor_secret' => self::SECRET,
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => [TwoFactorController::hashCode('abcde-fghij')],
            ])->save();
        }

        return $admin;
    }
}
