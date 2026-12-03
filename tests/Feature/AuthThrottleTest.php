<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chi indovina le password a raffica si ferma, e le intestazioni di sicurezza ci sono.
 */
class AuthThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dopo_cinque_errori_anche_la_password_giusta_viene_rifiutata(): void
    {
        $user = User::factory()->create(['email' => 'prova@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'sbagliata'])
                ->assertSessionHasErrors('email');
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_un_altro_account_non_e_toccato(): void
    {
        $bloccato = User::factory()->create();
        $libero = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $bloccato->email, 'password' => 'sbagliata']);
        }

        $this->post(route('login.store'), ['email' => $libero->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($libero);
    }

    public function test_la_verifica_del_codice_ha_un_limite(): void
    {
        $user = User::factory()->unverified()->create([
            'verification_code' => '123456',
            'verification_code_expires_at' => now()->addMinutes(10),
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('verification.verify'), ['code' => '000000']);
        }

        $this->actingAs($user)->post(route('verification.verify'), ['code' => '123456'])->assertStatus(429);
    }

    public function test_le_intestazioni_di_sicurezza_sono_su_ogni_pagina(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
