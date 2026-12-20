<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StripeSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_requires_an_active_plan_and_redirects_paid_users_to_checkout(): void
    {
        $plan = $this->createPlan();

        $this->post(route('register.store'), [
            'name' => 'Nouveau compte',
            'email' => 'paid@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'subscription_plan_id' => $plan->id,
        ])->assertRedirect(route('subscription.checkout.show'));

        $this->assertDatabaseHas('users', [
            'email' => 'paid@example.test',
            'selected_subscription_plan_id' => $plan->id,
        ]);

        $this->actingAs(User::query()->where('email', 'paid@example.test')->firstOrFail())
            ->get(route('subscription.checkout.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subscription/Checkout')
                ->where('plan.name', 'Mensuel')
                ->where('plan.price', '10000.00')
                ->where('test_mode', true),
            );
    }

    public function test_registration_rejects_missing_or_inactive_plan(): void
    {
        $inactivePlan = $this->createPlan(['is_active' => false]);

        $this->post(route('register.store'), [
            'name' => 'Compte invalide',
            'email' => 'invalid@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'subscription_plan_id' => $inactivePlan->id,
        ])->assertSessionHasErrors('subscription_plan_id');

        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.test']);
    }

    public function test_checkout_creates_a_test_mode_stripe_session_and_stores_a_pending_payment(): void
    {
        $this->configureStripeTestMode();
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_vendora_001',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_vendora_001',
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('subscription.checkout.start'), ['recurring_consent' => true])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_vendora_001');

        $this->assertDatabaseHas('subscription_payments', [
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'stripe_checkout_session_id' => 'cs_test_vendora_001',
            'amount' => 10000,
            'currency' => 'XOF',
            'status' => 'pending',
            'checkout_mode' => 'subscription',
        ]);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/v1/checkout/sessions')
            && $request->method() === 'POST'
            && $request['mode'] === 'subscription'
            && $request['line_items'][0]['price_data']['unit_amount'] === 10000
            && $request['line_items'][0]['price_data']['recurring']['interval'] === 'month'
            && $request['line_items'][0]['price_data']['recurring']['interval_count'] === 1
            && $request['subscription_data']['metadata']['subscription_payment_id'] !== null);
    }

    public function test_checkout_requires_explicit_recurring_consent(): void
    {
        $this->configureStripeTestMode();
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);

        $this->actingAs($user)
            ->post(route('subscription.checkout.start'))
            ->assertSessionHasErrors('recurring_consent');

        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_stripe_connection_failure_marks_the_pending_payment_failed(): void
    {
        $this->configureStripeTestMode();
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::failedConnection(),
        ]);

        $this->actingAs($user)
            ->from(route('subscription.checkout.show'))
            ->post(route('subscription.checkout.start'), ['recurring_consent' => true])
            ->assertRedirect(route('subscription.checkout.show'))
            ->assertSessionHasErrors('stripe');

        $this->assertDatabaseHas('subscription_payments', [
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'failed',
        ]);
    }

    public function test_live_mode_rejects_a_test_secret_key_before_sending_a_request(): void
    {
        $this->configureStripeTestMode();
        config()->set('services.stripe.test_mode', false);
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        Http::fake();

        $this->actingAs($user)
            ->from(route('subscription.checkout.show'))
            ->post(route('subscription.checkout.start'), ['recurring_consent' => true])
            ->assertRedirect(route('subscription.checkout.show'))
            ->assertSessionHasErrors('stripe');

        Http::assertNothingSent();
        $this->assertDatabaseHas('subscription_payments', [
            'user_id' => $user->id,
            'checkout_mode' => 'subscription',
            'status' => 'failed',
        ]);
    }

    public function test_paid_checkout_retries_subscription_sync_instead_of_creating_a_second_payment(): void
    {
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        $payment = $this->createPayment($user, $plan, [
            'checkout_mode' => 'subscription',
            'status' => 'paid',
        ]);

        $this->actingAs($user)
            ->post(route('subscription.checkout.start'), ['recurring_consent' => true])
            ->assertRedirect(route('subscription.checkout.return', [
                'payment' => $payment->id,
                'session_id' => $payment->stripe_checkout_session_id,
            ]));

        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_success_return_retrieves_and_verifies_the_checkout_before_marking_paid(): void
    {
        $this->configureStripeTestMode();
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        $payment = $this->createPayment($user, $plan);
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_test_vendora_001' => Http::response(
                $this->paidSession($payment),
                200,
            ),
        ]);

        $this->actingAs($user)
            ->get(route('subscription.checkout.return', [
                'payment' => $payment,
                'session_id' => 'cs_test_vendora_001',
            ]))
            ->assertRedirect(route('dashboard'));

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);
    }

    public function test_signed_stripe_webhook_confirms_a_paid_checkout_idempotently(): void
    {
        $this->configureStripeTestMode();
        config()->set('services.stripe.webhook_secret', 'whsec_test_secret');
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        $payment = $this->createPayment($user, $plan);
        $timestamp = time();
        $payload = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => $this->paidSession($payment)],
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test_secret');

        $sendWebhook = fn () => $this->call(
            'POST',
            route('stripe.webhook'),
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            content: $payload,
        );

        $sendWebhook()->assertOk();
        $sendWebhook()->assertOk();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);
    }

    public function test_unpaid_users_cannot_create_a_store_and_paid_plan_is_applied_to_the_first_store(): void
    {
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        $storeData = [
            'name' => 'Ma boutique',
            'currency' => 'XOF',
            'timezone' => 'Africa/Dakar',
            'default_tax_rate' => 0,
            'prices_include_tax' => false,
        ];

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('stores.store'), $storeData)
            ->assertRedirect(route('subscription.checkout.show'))
            ->assertSessionHasErrors('stripe');

        $payment = $this->createPayment($user, $plan, ['status' => 'paid']);

        $this->post(route('stores.store'), $storeData)->assertRedirect();

        $store = Store::query()->where('name', 'Ma boutique')->firstOrFail();
        $subscription = $store->subscription()->firstOrFail();

        $this->assertSame('active', $subscription->status);
        $this->assertSame($plan->id, $subscription->subscription_plan_id);
        $this->assertSame(
            now('Africa/Dakar')->startOfDay()->addMonthNoOverflow()->subDay()->toDateString(),
            $subscription->ends_at?->toDateString(),
        );
        $this->assertSame($user->id, $store->users()->firstOrFail()->id);
        $this->assertSame('paid', $payment->fresh()->status);
    }

    public function test_free_plan_starts_a_seven_day_trial_on_first_store_creation(): void
    {
        $plan = $this->createPlan([
            'name' => 'Gratuit',
            'monthly_price' => 0,
            'period_unit' => 'day',
            'period_count' => 7,
        ]);
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);

        $this->actingAs($user)->post(route('stores.store'), [
            'name' => 'Boutique gratuite',
            'currency' => 'XOF',
            'timezone' => 'Africa/Dakar',
            'default_tax_rate' => 0,
            'prices_include_tax' => false,
        ])->assertRedirect();

        $subscription = Store::query()->where('name', 'Boutique gratuite')
            ->firstOrFail()
            ->subscription()
            ->firstOrFail();

        $this->assertSame('trial', $subscription->status);
        $this->assertSame(
            now('Africa/Dakar')->startOfDay()->addDays(6)->toDateString(),
            $subscription->ends_at?->toDateString(),
        );
    }

    public function test_subscription_webhooks_sync_store_access_and_recover_after_a_failed_invoice(): void
    {
        $this->configureStripeTestMode();
        config()->set('services.stripe.webhook_secret', 'whsec_test_secret');
        $plan = $this->createPlan();
        $user = User::factory()->create(['selected_subscription_plan_id' => $plan->id]);
        $payment = $this->createPayment($user, $plan, [
            'checkout_mode' => 'subscription',
            'status' => 'paid',
        ]);
        $periodStart = now()->utc()->startOfDay();
        $periodEnd = $periodStart->copy()->addMonthNoOverflow();
        $renewedPeriodEnd = $periodEnd->copy()->addMonthNoOverflow();
        $subscription = [
            'id' => 'sub_vendora_001',
            'customer' => 'cus_vendora_001',
            'status' => 'active',
            'current_period_start' => $periodStart->timestamp,
            'current_period_end' => $periodEnd->timestamp,
            'cancel_at_period_end' => false,
            'metadata' => [
                'subscription_payment_id' => (string) $payment->id,
                'user_id' => (string) $user->id,
                'subscription_plan_id' => (string) $plan->id,
            ],
        ];

        Http::fake([
            'https://api.stripe.com/v1/subscriptions/sub_vendora_001' => Http::sequence()
                ->push($subscription)
                ->push([...$subscription, 'cancel_at_period_end' => true])
                ->push([...$subscription, 'status' => 'past_due'])
                ->push([...$subscription, 'status' => 'past_due'])
                ->push([
                    ...$subscription,
                    'current_period_end' => $renewedPeriodEnd->timestamp,
                ]),
        ]);
        $this->sendSignedWebhook('customer.subscription.created', $subscription)->assertOk();

        $storeData = [
            'name' => 'Boutique récurrente',
            'currency' => 'XOF',
            'timezone' => 'Africa/Dakar',
            'default_tax_rate' => 0,
            'prices_include_tax' => false,
        ];
        $this->actingAs($user)->post(route('stores.store'), $storeData)->assertRedirect();
        $store = Store::query()->where('name', 'Boutique récurrente')->firstOrFail();
        $storeSubscription = $store->subscription()->firstOrFail();

        $this->assertSame('sub_vendora_001', $storeSubscription->stripe_subscription_id);
        $this->assertSame(
            CarbonImmutable::instance($periodEnd)->setTimezone('Africa/Dakar')->subSecond()->toDateString(),
            $storeSubscription->ends_at?->toDateString(),
        );

        $this->sendSignedWebhook('customer.subscription.updated', [
            ...$subscription,
            'cancel_at_period_end' => true,
        ])->assertOk();
        $this->assertSame('active', $storeSubscription->fresh()->status);
        $this->assertDatabaseHas('stripe_subscriptions', [
            'stripe_subscription_id' => 'sub_vendora_001',
            'cancel_at_period_end' => true,
        ]);

        $failedInvoice = [
            'id' => 'in_vendora_failed',
            'subscription' => 'sub_vendora_001',
        ];
        $this->sendSignedWebhook('invoice.payment_failed', $failedInvoice)->assertOk();

        $this->assertSame('past_due', $storeSubscription->fresh()->status);
        $this->assertTrue($storeSubscription->fresh()->grace_period_ends_at->isFuture());
        $this->assertTrue($storeSubscription->fresh()->isUsableFor($store));
        $gracePeriodEndsAt = $storeSubscription->fresh()->grace_period_ends_at;

        $this->travel(8)->days();
        $this->sendSignedWebhook('invoice.payment_failed', $failedInvoice)->assertOk();

        $this->assertTrue($gracePeriodEndsAt->equalTo($storeSubscription->fresh()->grace_period_ends_at));
        $this->assertFalse($storeSubscription->fresh()->isUsableFor($store));

        $this->sendSignedWebhook('invoice.paid', [
            'id' => 'in_vendora_paid',
            'subscription' => 'sub_vendora_001',
        ])->assertOk();

        $this->assertSame('active', $storeSubscription->fresh()->status);
        $this->assertNull($storeSubscription->fresh()->grace_period_ends_at);
        $this->assertSame(
            CarbonImmutable::instance($renewedPeriodEnd)->setTimezone('Africa/Dakar')->subSecond()->toDateString(),
            $storeSubscription->fresh()->ends_at?->toDateString(),
        );

        Http::fake([
            'https://api.stripe.com/v1/billing_portal/sessions' => Http::response([
                'url' => 'https://billing.stripe.com/p/session/test_portal',
            ]),
        ]);
        $this->actingAs($user)
            ->post(route('stores.subscription.portal', $store))
            ->assertRedirect('https://billing.stripe.com/p/session/test_portal');
    }

    private function configureStripeTestMode(): void
    {
        config()->set('services.stripe.secret', 'sk_test_vendora');
        config()->set('services.stripe.test_mode', true);
    }

    private function createPlan(array $overrides = []): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create([
            'name' => 'Mensuel',
            'monthly_price' => 10000,
            'currency' => 'XOF',
            'period_unit' => 'month',
            'period_count' => 1,
            'is_active' => true,
            ...$overrides,
        ]);
    }

    private function createPayment(
        User $user,
        SubscriptionPlan $plan,
        array $overrides = [],
    ): SubscriptionPayment {
        return $user->subscriptionPayments()->create([
            'subscription_plan_id' => $plan->id,
            'stripe_checkout_session_id' => 'cs_test_vendora_001',
            'amount' => 10000,
            'currency' => 'XOF',
            'status' => 'pending',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function sendSignedWebhook(string $type, array $object)
    {
        $timestamp = time();
        $payload = json_encode([
            'type' => $type,
            'data' => ['object' => $object],
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test_secret');

        return $this->call(
            'POST',
            route('stripe.webhook'),
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            content: $payload,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function paidSession(SubscriptionPayment $payment): array
    {
        return [
            'id' => 'cs_test_vendora_001',
            'mode' => 'payment',
            'status' => 'complete',
            'payment_status' => 'paid',
            'amount_total' => $payment->amount,
            'currency' => 'xof',
            'client_reference_id' => (string) $payment->id,
            'payment_intent' => 'pi_test_vendora_001',
            'metadata' => [
                'subscription_payment_id' => (string) $payment->id,
                'user_id' => (string) $payment->user_id,
                'subscription_plan_id' => (string) $payment->subscription_plan_id,
            ],
        ];
    }
}
