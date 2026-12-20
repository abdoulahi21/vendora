<?php

namespace Tests\Feature\Auth;

use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered()
    {
        SubscriptionPlan::query()->create([
            'name' => 'Mensuel',
            'description' => 'Accès complet',
            'monthly_price' => 10000,
            'currency' => 'XOF',
            'period_unit' => 'month',
            'period_count' => 1,
            'product_limit' => 50,
            'member_limit' => 3,
            'is_active' => true,
        ]);

        $response = $this->get(route('register'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Register')
                ->where('plans.0.name', 'Mensuel')
                ->where('plans.0.product_limit', 50)
                ->where('plans.0.member_limit', 3)
                ->where('plans.0.period_count', 1),
            );
    }

    public function test_new_users_can_register()
    {
        $plan = $this->createFreePlan();
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'subscription_plan_id' => $plan->id,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_registration_does_not_send_an_email_verification_notification(): void
    {
        Notification::fake();
        $plan = $this->createFreePlan();

        $this->post(route('register.store'), [
            'name' => 'New User',
            'email' => 'new-user@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'subscription_plan_id' => $plan->id,
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'new-user@example.com',
            'email_verified_at' => null,
        ]);
        Notification::assertNothingSent();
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
