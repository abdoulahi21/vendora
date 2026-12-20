<?php

namespace Tests\Feature\Auth;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use SocialiteProviders\Apple\Provider as AppleSocialiteProvider;
use Tests\TestCase;

class SocialAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_social_user_can_finish_registration_with_a_selected_plan(): void
    {
        $this->mockGoogleUser(SocialiteUser::fake([
            'id' => 'google-user-001',
            'name' => 'Google User',
            'email' => 'google@example.com',
            'email_verified' => true,
        ]));

        $this->get(route('social.google.callback'))
            ->assertRedirect(route('register'));

        $this->get(route('register'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Register')
                ->where('socialProfile.provider', 'google')
                ->where('socialProfile.email', 'google@example.com'),
            );

        $plan = $this->createFreePlan();

        $this->post(route('register.social.store'), [
            'name' => 'Google User',
            'email' => 'google@example.com',
            'subscription_plan_id' => $plan->id,
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'google@example.com',
            'google_id' => 'google-user-001',
            'selected_subscription_plan_id' => $plan->id,
        ]);
        $this->assertNotNull(User::query()->where('email', 'google@example.com')->value('email_verified_at'));
    }

    public function test_a_linked_google_account_can_log_in_again(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['google_id' => 'google-user-002'])->save();

        $this->mockGoogleUser(SocialiteUser::fake([
            'id' => 'google-user-002',
            'email' => $user->email,
            'email_verified' => true,
        ]));

        $this->get(route('social.google.callback'))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_verified_provider_email_can_be_linked_to_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'existing@example.com']);

        $this->mockGoogleUser(SocialiteUser::fake([
            'id' => 'google-user-003',
            'email' => 'existing@example.com',
            'email_verified' => true,
        ]));

        $this->get(route('social.google.callback'))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'google_id' => 'google-user-003',
        ]);
    }

    public function test_an_unverified_provider_email_cannot_take_over_an_existing_account(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $this->mockGoogleUser(SocialiteUser::fake([
            'id' => 'google-user-004',
            'email' => 'existing@example.com',
            'email_verified' => false,
        ]));

        $this->get(route('social.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['google_id' => 'google-user-004']);
    }

    public function test_social_login_still_requires_two_factor_authentication(): void
    {
        $user = User::factory()->create(['email' => 'secure@example.com']);
        $user->forceFill([
            'google_id' => 'google-user-005',
            'two_factor_secret' => Crypt::encryptString('secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->mockGoogleUser(SocialiteUser::fake([
            'id' => 'google-user-005',
            'email' => 'secure@example.com',
            'email_verified' => true,
        ]));

        $this->get(route('social.google.callback'))
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHas('login.id', $user->id);

        $this->assertGuest();
    }

    public function test_apple_callback_uses_its_stateless_nonce_protection(): void
    {
        $provider = Mockery::mock(AppleSocialiteProvider::class);
        $provider->shouldReceive('stateless')->once()->andReturnSelf();
        $provider->shouldReceive('cookieNonce')->once()->andReturnSelf();
        $provider->shouldReceive('user')->once()->andReturn(SocialiteUser::fake([
            'id' => 'apple-user-001',
            'name' => 'Apple User',
            'email' => 'apple@example.com',
            'email_verified' => 'true',
        ]));

        Socialite::shouldReceive('driver')
            ->once()
            ->with('apple')
            ->andReturn($provider);

        $this->post(route('social.apple.callback'))
            ->assertRedirect(route('register'))
            ->assertSessionHas('social_auth.pending.provider', 'apple');
    }

    public function test_social_buttons_only_appear_when_provider_credentials_are_configured(): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
            'services.google.redirect' => 'https://vendora.test/auth/google/callback',
            'services.apple.client_id' => 'apple-client',
            'services.apple.private_key' => 'private-key',
            'services.apple.key_id' => 'key-id',
            'services.apple.team_id' => 'team-id',
            'services.apple.redirect' => 'https://vendora.test/auth/apple/callback',
        ]);

        $this->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('socialProviders.google', true)
                ->where('socialProviders.apple', true),
            );
    }

    private function mockGoogleUser(SocialiteUser $socialUser): void
    {
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialUser);

        Socialite::shouldReceive('driver')
            ->once()
            ->with('google')
            ->andReturn($provider);
    }

    private function createFreePlan(): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create([
            'name' => 'Gratuit',
            'monthly_price' => 0,
            'currency' => 'XOF',
            'period_unit' => 'day',
            'period_count' => 7,
            'is_active' => true,
        ]);
    }
}
