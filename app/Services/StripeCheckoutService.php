<?php

namespace App\Services;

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
        $secret = $this->testSecret();

        $response = Http::asForm()
            ->withBasicAuth($secret, '')
            ->withHeaders(['Idempotency-Key' => 'vendora-subscription-'.$payment->id])
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => route('subscription.checkout.return', [
                    'payment' => $payment->id,
                ], absolute: true).'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('subscription.checkout.show', [
                    'cancelled' => 1,
                ], absolute: true),
                'client_reference_id' => (string) $payment->id,
                'customer_email' => $user->email,
                'line_items' => [[
                    'price_data' => [
                        'currency' => strtolower($plan->currency),
                        'unit_amount' => $payment->amount,
                        'product_data' => ['name' => $plan->name],
                    ],
                    'quantity' => 1,
                ]],
                'metadata' => [
                    'subscription_payment_id' => (string) $payment->id,
                    'user_id' => (string) $user->id,
                    'subscription_plan_id' => (string) $plan->id,
                ],
            ]);

        $this->throwIfStripeFailed($response);
        $session = $response->json();
        $sessionId = $session['id'] ?? null;
        $checkoutUrl = $session['url'] ?? null;

        if (! is_string($sessionId) || ! str_starts_with($sessionId, 'cs_test_') || ! is_string($checkoutUrl)) {
            throw new RuntimeException('Stripe n’a pas retourné une session Checkout de test valide.');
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
        $response = Http::withBasicAuth($this->testSecret(), '')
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

    private function testSecret(): string
    {
        $secret = config('services.stripe.secret');

        if (app()->isProduction()
            || ! config('services.stripe.test_mode')
            || ! is_string($secret)
            || ! str_starts_with($secret, 'sk_test_')) {
            throw new RuntimeException(
                'Stripe est limité au mode test. Configurez STRIPE_SECRET avec une clé sk_test_ dans un environnement non productif.',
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
                ? 'Stripe Checkout a refusé la requête : '.$message
                : 'Stripe Checkout a échoué avec le statut HTTP '.$response->status().'.',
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
            || ($session['mode'] ?? null) !== 'payment'
            || (int) ($session['amount_total'] ?? -1) !== $payment->amount
            || strtolower((string) ($session['currency'] ?? '')) !== strtolower($payment->currency)) {
            throw new RuntimeException('La session Stripe ne correspond pas au paiement attendu.');
        }
    }
}
