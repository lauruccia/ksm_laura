<?php

namespace Tests\Feature;

use App\Models\AdminSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La mappa dei contatti: il modulo delle impostazioni non la tocca se non c'e' il campo.
 */
class AdminSettingsMapTest extends TestCase
{
    use RefreshDatabase;

    private const MAP = 'https://www.google.com/maps/embed/v1/place?key=abc&q=Roma';

    private function admin(): User
    {
        $role = Role::firstOrCreate(['slug' => Role::SUPER_ADMIN], ['name' => 'Super amministratore', 'is_system' => true]);

        return User::create([
            'name' => 'Amministratore', 'email' => 'admin@example.test', 'password' => 'password',
            'user_type' => 'admin', 'role_id' => $role->id, 'is_active' => true,
        ]);
    }

    public function test_salvare_le_impostazioni_senza_il_campo_non_cancella_la_mappa(): void
    {
        $settings = AdminSetting::firstOrCreate([], ['website_name' => 'KSM']);
        $settings->update(['location_map_embed' => self::MAP]);

        $this->actingAs($this->admin())
            ->put(route('admin.settings.update'), ['website_name' => 'KSM'])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::MAP, $settings->fresh()->location_map_embed);
    }

    public function test_se_il_campo_c_e_si_tiene_solo_la_mappa_di_google(): void
    {
        $settings = AdminSetting::firstOrCreate([], ['website_name' => 'KSM']);
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'website_name' => 'KSM',
            'location_map_embed' => '<iframe src="https://www.google.com/maps/embed?pb=1" onload="x()"></iframe>',
        ]);
        $this->assertStringNotContainsString('onload', (string) $settings->fresh()->location_map_embed);
        $this->assertStringContainsString('google.com/maps/embed', (string) $settings->fresh()->location_map_embed);

        $this->put(route('admin.settings.update'), ['website_name' => 'KSM', 'location_map_embed' => '<script>alert(1)</script>']);
        $this->assertNull($settings->fresh()->location_map_embed);
    }
}
