<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AuthReturn;
use App\Support\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /** Errori del modulo dentro l'acquisto: sacca sua, per non confonderli con quelli della registrazione. */
    public const BAG = 'accesso';

    /** Errori di password ammessi in un minuto, per la stessa email dallo stesso IP. */
    public const MAX_ATTEMPTS = 5;

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $ritorno = $request->string('ritorno')->toString();
        $inline = AuthReturn::known($ritorno);
        $bag = $inline ? self::BAG : 'default';

        $credentials = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ])->validateWithBag($bag);

        // Tentativi contati per email e IP: chi indovina password a raffica si ferma dopo 5 errori.
        $throttleKey = Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('Troppi tentativi di accesso. Riprova tra :secondi secondi.', [
                    'secondi' => RateLimiter::availableIn($throttleKey),
                ]),
            ])->errorBag($bag);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => __('Credenziali non valide.'),
            ])->errorBag($bag);
        }

        RateLimiter::clear($throttleKey);

        // Il carrello sta in sessione e sopravvive al cambio di identificativo:
        // chi entra dalla cassa ritrova l'ordine dov'era.
        $request->session()->regenerate();
        $request->session()->forget('two_factor_passed');

        return $inline
            ? redirect()->to(AuthReturn::url($ritorno, route('home')))
            : redirect()->intended($this->homeFor($request));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function homeFor(Request $request): string
    {
        $user = $request->user();

        return match (true) {
            // Le aree riservate stanno solo sul sito principale: sugli altri siti si resta sul sito.
            ! app(TenantContext::class)->isPlatformSite() => route('home'),
            $user->isAdmin() => route('admin.dashboard'),
            $user->isVendor() && $user->hasActiveCompany() => route('vendor.dashboard'),
            $user->isVendor() && ! $user->company => route('onboarding.create'),
            $user->isVendor() => route('subscription.index'),
            $user->isAdvertiser() => route('advertiser.dashboard'),
            default => route('home'),
        };
    }
}
