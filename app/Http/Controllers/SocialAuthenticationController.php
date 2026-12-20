<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider as SocialiteProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use LogicException;
use SocialiteProviders\Apple\Provider as AppleSocialiteProvider;
use Symfony\Component\HttpFoundation\RedirectResponse;

class SocialAuthenticationController extends Controller
{
    public function redirect(string $provider, Request $request): RedirectResponse
    {
        $request->session()->forget('social_auth.pending');

        if (! $this->providerIsConfigured($provider)) {
            return to_route('login')
                ->withErrors(['email' => 'Cette méthode de connexion n’est pas encore configurée.']);
        }

        if ($provider === 'apple') {
            return $this->appleDriver()->redirect();
        }

        return $this->googleDriver()->redirect();
    }

    public function callback(string $provider, Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            $request->session()->forget('social_auth.pending');

            return to_route('login')
                ->withErrors(['email' => 'La connexion a été annulée ou refusée.']);
        }

        try {
            $socialUser = $this->driver($provider)->user();
        } catch (InvalidStateException) {
            $request->session()->forget('social_auth.pending');

            return to_route('login')
                ->withErrors(['email' => 'La connexion a été annulée ou a expiré. Veuillez réessayer.']);
        }

        if (! $socialUser instanceof SocialiteUser) {
            abort(500, 'Le fournisseur a retourné un format de compte inattendu.');
        }

        $providerId = $socialUser->getId();

        if ($providerId === '') {
            return to_route('login')
                ->withErrors(['email' => 'Le fournisseur n’a pas retourné une identité valide.']);
        }

        $column = $this->providerIdColumn($provider);
        $email = $socialUser->getEmail();
        $email = is_string($email) && trim($email) !== '' ? Str::lower(trim($email)) : null;
        $emailVerified = $email !== null && $this->hasVerifiedEmail($socialUser);

        $user = User::query()->where($column, $providerId)->first();

        if ($user) {
            return $this->authenticate($request, $user);
        }

        if ($email !== null) {
            $userWithEmail = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($userWithEmail) {
                if (! $emailVerified) {
                    return to_route('login')
                        ->withErrors(['email' => 'Cette adresse possède déjà un compte. Connectez-vous avec votre méthode habituelle.']);
                }

                if ($userWithEmail->getAttribute($column) !== null) {
                    return to_route('login')
                        ->withErrors(['email' => 'Cette adresse est déjà liée à une autre identité pour ce fournisseur.']);
                }

                $userWithEmail->forceFill([
                    $column => $providerId,
                    'email_verified_at' => $userWithEmail->email_verified_at ?? now(),
                ])->save();

                return $this->authenticate($request, $userWithEmail);
            }
        }

        $request->session()->put('social_auth.pending', [
            'provider' => $provider,
            'provider_id' => $providerId,
            'name' => $socialUser->getName(),
            'email' => $email,
            'email_verified' => $emailVerified,
        ]);

        return to_route('register');
    }

    public function store(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('social_auth.pending');

        if (! is_array($pending)
            || ! in_array($pending['provider'] ?? null, ['google', 'apple'], true)
            || ! is_string($pending['provider_id'] ?? null)
            || $pending['provider_id'] === '') {
            return to_route('register')
                ->withErrors(['email' => 'Votre session de connexion a expiré. Veuillez recommencer.']);
        }

        $provider = $pending['provider'];
        $providerId = $pending['provider_id'];

        $column = $this->providerIdColumn($provider);
        $linkedUser = User::query()->where($column, $providerId)->first();

        if ($linkedUser) {
            return $this->authenticate($request, $linkedUser);
        }

        $input = $request->all();
        $input['email'] = Str::lower(trim((string) $request->input('email')));

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'subscription_plan_id' => [
                'required',
                'integer',
                Rule::exists('subscription_plans', 'id')->where('is_active', true),
            ],
        ])->validate();

        $providerEmail = $pending['email'] ?? null;
        $verifiedEmail = ($pending['email_verified'] ?? false) === true
            && is_string($providerEmail)
            && Str::lower($providerEmail) === $validated['email'];

        $user = new User;
        $user->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Str::random(64),
            'selected_subscription_plan_id' => (int) $validated['subscription_plan_id'],
            $column => $providerId,
            'email_verified_at' => $verifiedEmail ? now() : null,
        ])->save();

        return $this->authenticate($request, $user);
    }

    private function driver(string $provider): SocialiteProvider
    {
        return match ($provider) {
            'google' => $this->googleDriver(),
            'apple' => $this->appleDriver(),
            default => abort(404),
        };
    }

    private function googleDriver(): SocialiteProvider
    {
        $driver = Socialite::driver('google');

        if (! $driver instanceof SocialiteProvider) {
            throw new LogicException('The Google Socialite driver has an unexpected type.');
        }

        return $driver;
    }

    private function appleDriver(): AppleSocialiteProvider
    {
        $driver = Socialite::driver('apple');

        if (! $driver instanceof AppleSocialiteProvider) {
            throw new LogicException('The Apple Socialite driver has an unexpected type.');
        }

        $driver->stateless();
        $driver->cookieNonce();

        return $driver;
    }

    private function providerIdColumn(string $provider): string
    {
        return match ($provider) {
            'google' => 'google_id',
            'apple' => 'apple_id',
            default => abort(404),
        };
    }

    private function providerIsConfigured(string $provider): bool
    {
        return match ($provider) {
            'google' => filled(config('services.google.client_id'))
                && filled(config('services.google.client_secret'))
                && filled(config('services.google.redirect')),
            'apple' => filled(config('services.apple.client_id'))
                && filled(config('services.apple.redirect'))
                && (filled(config('services.apple.client_secret'))
                    || (filled(config('services.apple.private_key'))
                        && filled(config('services.apple.key_id'))
                        && filled(config('services.apple.team_id')))),
            default => false,
        };
    }

    private function hasVerifiedEmail(SocialiteUser $socialUser): bool
    {
        $claim = $socialUser->user['email_verified']
            ?? $socialUser->user['verified_email']
            ?? false;

        return in_array($claim, [true, 1, '1', 'true'], true);
    }

    private function authenticate(Request $request, User $user): RedirectResponse
    {
        $request->session()->forget(['social_auth.pending', 'login.id', 'login.remember']);
        $request->session()->regenerate();

        if ($user->two_factor_secret !== null && $user->two_factor_confirmed_at !== null) {
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => false,
            ]);

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        $plan = $user->selectedSubscriptionPlan;

        return $plan && ! $plan->isFree()
            ? to_route('subscription.checkout.show')
            : to_route('dashboard');
    }
}
