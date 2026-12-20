<?php

namespace App\Services;

use App\Models\StripeSubscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class StripeCheckoutService
{
    public function amountFor(SubscriptionPlan $plan): int
    {
        if ($plan->currency !== 'XOF') {
            throw new RuntimeException('Les forfaits Stripe de Vendora doivent être libellés en XOF.');
        }

        $price = (string) $plan->getRawOriginal('monthly_price');

        if (! preg_match('/^\d+(?:\.0+)?$/', $price)) {
            throw new RuntimeException('Le prix XOF du forfait doit être un nombre entier.');
        }

        return (int) explode('.', $price)[0];
    }

    public function createCheckoutSession(
        SubscriptionPayment $payment,
        User $user,
        SubscriptionPlan $plan,
    ): string {
        $secret = $this->stripeSecret();
        $mode = $payment->checkout_mode;

        if (! in_array($mode, ['payment', 'subscription'], true)) {
            throw new RuntimeException('Le mode de paiement du forfait est invalide.');
        }

        $metadata = [
            'subscription_payment_id' => (string) $payment->id,
            'user_id' => (string) $user->id,
            'subscription_plan_id' => (string) $plan->id,
        ];
        $priceData = [
            'currency' => strtolower($plan->currency),
            'unit_amount' => $payment->amount,
            'product_data' => ['name' => $plan->name],
        ];

        if ($mode === 'subscription') {
            $priceData['recurring'] = [
                'interval' => $plan->period_unit,
                'interval_count' => $plan->period_count,
            ];
        }

        $payload = [
            'mode' => $mode,
            'success_url' => route('subscription.checkout.return', [
                'payment' => $payment->id,
            ], absolute: true).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('subscription.checkout.show', [
                'cancelled' => 1,
            ], absolute: true),
            'client_reference_id' => (string) $payment->id,
            'customer_email' => $user->email,
            'line_items' => [[
                'price_data' => $priceData,
                'quantity' => 1,
            ]],
            'metadata' => $metadata,
        ];

        if ($mode === 'subscription') {
            $payload['subscription_data'] = ['metadata' => $metadata];
        }

        $response = Http::asForm()
            ->withBasicAuth($secret, '')
            ->withHeaders(['Idempotency-Key' => 'vendora-subscription-'.$payment->id])
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', $payload);

        $this->throwIfStripeFailed($response);
        $session = $response->json();
        $sessionId = $session['id'] ?? null;
        $checkoutUrl = $session['url'] ?? null;

        $expectedSessionPrefix = $this->isTestMode() ? 'cs_test_' : 'cs_live_';

        if (! is_string($sessionId)
            || ! str_starts_with($sessionId, $expectedSessionPrefix)
            || ! is_string($checkoutUrl)) {
            throw new RuntimeException('Stripe n’a pas retourné une session Checkout valide pour le mode configuré.');
        }

        $url = parse_url($checkoutUrl);

        if (($url['scheme'] ?? null) !== 'https'
            || ! in_array($url['host'] ?? null, ['checkout.stripe.com', 'checkout.stripe.dev'], true)) {
            throw new RuntimeException('Stripe a retourné une URL Checkout inattendue.');
        }

        $payment->update(['stripe_checkout_session_id' => $sessionId]);

        return $checkoutUrl;
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveCheckoutSession(string $sessionId): array
    {
        $response = Http::withBasicAuth($this->stripeSecret(), '')
            ->timeout(15)
            ->get('https://api.stripe.com/v1/checkout/sessions/'.rawurlencode($sessionId));

        $this->throwIfStripeFailed($response);

        $session = $response->json();

        if (! is_array($session)) {
            throw new RuntimeException('La réponse de Stripe ne contient pas une session Checkout valide.');
        }

        return $session;
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveSubscription(string $subscriptionId): array
    {
        $response = Http::withBasicAuth($this->stripeSecret(), '')
            ->timeout(15)
            ->get('https://api.stripe.com/v1/subscriptions/'.rawurlencode($subscriptionId));

        $this->throwIfStripeFailed($response);

        $subscription = $response->json();

        if (! is_array($subscription)) {
            throw new RuntimeException('La réponse de Stripe ne contient pas un abonnement valide.');
        }

        return $subscription;
    }

    public function createCustomerPortalSession(StripeSubscription $subscription): string
    {
        $response = Http::asForm()
            ->withBasicAuth($this->stripeSecret(), '')
            ->timeout(15)
            ->post('https://api.stripe.com/v1/billing_portal/sessions', [
                'customer' => $subscription->stripe_customer_id,
                'return_url' => route('dashboard', absolute: true),
            ]);

        $this->throwIfStripeFailed($response);
        $url = $response->json('url');
        $parsedUrl = is_string($url) ? parse_url($url) : false;

        if (! is_string($url)
            || ($parsedUrl['scheme'] ?? null) !== 'https'
            || ($parsedUrl['host'] ?? null) !== 'billing.stripe.com') {
            throw new RuntimeException('Stripe n’a pas retourné une URL de portail client valide.');
        }

        return $url;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public function confirmCheckout(SubscriptionPayment $payment, array $session): bool
    {
        $this->assertSessionMatchesPayment($payment, $session);

        if (($session['status'] ?? null) !== 'complete' || ($session['payment_status'] ?? null) !== 'paid') {
            return false;
        }

        DB::transaction(function () use ($payment, $session): void {
            $lockedPayment = SubscriptionPayment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if ($lockedPayment->status === 'paid') {
                return;
            }

            $paymentIntent = $session['payment_intent'] ?? null;

            $lockedPayment->update([
                'status' => 'paid',
                'stripe_payment_intent_id' => is_string($paymentIntent) ? $paymentIntent : null,
                'paid_at' => now(),
            ]);
        });

        return true;
    }

    public function verifyWebhookSignature(string $payload, ?string $signatureHeader): bool
    {
        $secret = config('services.stripe.webhook_secret');

        if (! is_string($secret) || $secret === '' || ! is_string($signatureHeader)) {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);

            if ($key === 't' && is_string($value) && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && is_string($value)) {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || abs(time() - $timestamp) > 300 || $signatures === []) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public function isTestMode(): bool
    {
        $testMode = config('services.stripe.test_mode');

        if (! is_bool($testMode)) {
            throw new RuntimeException('STRIPE_TEST_MODE doit être true ou false.');
        }

        return $testMode;
    }

    private function stripeSecret(): string
    {
        $secret = config('services.stripe.secret');
        $expectedPrefix = $this->isTestMode() ? 'sk_test_' : 'sk_live_';

        if (! is_string($secret) || ! str_starts_with($secret, $expectedPrefix)) {
            throw new RuntimeException(
                'La clé STRIPE_SECRET ne correspond pas au mode Stripe configuré. Utilisez sk_test_ en test et sk_live_ en production réelle.',
            );
        }

        return $secret;
    }

    private function throwIfStripeFailed(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $response->json('error.message');

        throw new RuntimeException(
            is_string($message) && $message !== ''
                ? 'Stripe a refusé la requête : '.$message
                : 'Stripe a échoué avec le statut HTTP '.$response->status().'.',
        );
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function assertSessionMatchesPayment(SubscriptionPayment $payment, array $session): void
    {
        $sessionId = $session['id'] ?? null;
        $metadata = $session['metadata'] ?? [];

        if (! is_array($metadata)
            || ! is_string($sessionId)
            || $sessionId !== $payment->stripe_checkout_session_id
            || (string) ($metadata['subscription_payment_id'] ?? '') !== (string) $payment->id
            || (string) ($metadata['user_id'] ?? '') !== (string) $payment->user_id
            || (string) ($metadata['subscription_plan_id'] ?? '') !== (string) $payment->subscription_plan_id
            || (string) ($session['client_reference_id'] ?? '') !== (string) $payment->id
            || ($session['mode'] ?? null) !== $payment->checkout_mode
            || (isset($session['livemode']) && $session['livemode'] === $this->isTestMode())
            || (int) ($session['amount_total'] ?? -1) !== $payment->amount
            || strtolower((string) ($session['currency'] ?? '')) !== strtolower($payment->currency)) {
            throw new RuntimeException('La session Stripe ne correspond pas au paiement attendu.');
        }
    }
}
