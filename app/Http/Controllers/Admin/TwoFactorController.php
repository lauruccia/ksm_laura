<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Security\Totp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Secondo fattore dell'amministrazione: attivazione, disattivazione e
 * richiesta del codice a ogni accesso.
 */
class TwoFactorController extends Controller
{
    private const SETUP_KEY = 'two_factor_setup_secret';

    /** Pagina "Sicurezza": attiva o disattiva il codice a tempo. */
    public function show(Request $request): View
    {
        $user = $request->user();
        $secret = null;
        $uri = null;

        if (! $user->hasTwoFactor()) {
            $secret = $request->session()->get(self::SETUP_KEY);

            if (! $secret) {
                $secret = Totp::generateSecret();
                $request->session()->put(self::SETUP_KEY, $secret);
            }

            $uri = Totp::uri($secret, $user->email, (string) config('app.name', 'KSM'));
        }

        return view('admin.security', [
            'user' => $user,
            'secret' => $secret,
            'uri' => $uri,
            'required' => (bool) config('ksm.admin.require_2fa'),
            'recoveryCodes' => $request->session()->get('recovery_codes'),
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        $secret = $request->session()->get(self::SETUP_KEY);

        if (! $secret || ! Totp::verify($secret, $data['code'])) {
            return back()->withErrors(['code' => __('Codice non valido. Controlla l\'ora del telefono e riprova.')]);
        }

        $codes = collect(range(1, 8))
            ->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))
            ->all();

        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map([self::class, 'hashCode'], $codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget(self::SETUP_KEY);
        $request->session()->put('two_factor_passed', true);

        // I codici di recupero si vedono una volta sola.
        return redirect()->route('admin.two-factor.show')
            ->with('recovery_codes', $codes)
            ->with('success', __('Codice a tempo attivato.'));
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (config('ksm.admin.require_2fa')) {
            return back()->with('error', __('Il codice a tempo e\' obbligatorio per chi amministra: non si puo\' disattivare.'));
        }

        $data = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string', 'max:32'],
        ]);

        if (! Hash::check($data['password'], $user->password)) {
            return back()->withErrors(['password' => __('Password non corretta.')]);
        }

        if (! $this->codeIsValid($user, $data['code'])) {
            return back()->withErrors(['code' => __('Codice non valido.')]);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $request->session()->forget('two_factor_passed');

        return redirect()->route('admin.two-factor.show')->with('success', __('Codice a tempo disattivato.'));
    }

    /** Subito dopo la password: chiede il codice. */
    public function challenge(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactor() || $request->session()->get('two_factor_passed')) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.two-factor-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $user = $request->user();

        if (! $user->hasTwoFactor() || ! $this->codeIsValid($user, $data['code'])) {
            return back()->withErrors(['code' => __('Codice non valido.')]);
        }

        $request->session()->put('two_factor_passed', true);

        return redirect()->intended(route('admin.dashboard'));
    }

    /** Codice dell'app oppure uno dei codici di recupero (che si consuma). */
    private function codeIsValid(User $user, string $input): bool
    {
        $input = trim($input);

        if (Totp::verify((string) $user->two_factor_secret, $input)) {
            return true;
        }

        $hash = self::hashCode(Str::lower($input));
        $codes = (array) $user->two_factor_recovery_codes;

        foreach ($codes as $i => $stored) {
            if (is_string($stored) && hash_equals($stored, $hash)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', $code);
    }
}
