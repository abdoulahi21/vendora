<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\StripeSubscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\StripeCheckoutService;
use App\Services\StripeSubscriptionSyncService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;
use RuntimeException;

class StripeSubscriptionController extends Controller
{
    public function show(Request $request, StripeCheckoutService $stripe): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $plan = $user->selectedSubscriptionPlan;

        if (! $plan) {
            return to_route('dashboard');
        }

        return Inertia::render('subscription/Checkout', [
            'plan' => [
                'name' => $plan->name,
                'description' => $plan->description,
                'price' => $plan->monthly_price,
                'currency' => $plan->currency,
                'period_unit' => $plan->period_unit,
                'period_count' => $plan->period_count,
            ],
            'cancelled' => $request->boolean('cancelled'),
            'test_mode' => $stripe->isTestMode(),
        ]);
    }

    public function start(Request $request, StripeCheckoutService $stripe): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $plan = $user->selectedSubscriptionPlan;

        if (! $plan || ! $plan->is_active || $plan->isFree()) {
            return to_route('dashboard');
        }

        $request->validate(['recurring_consent' => ['accepted']]);

        if ($user->stores()->exists()) {
            return to_route('dashboard');
        }

        $paidCheckout = $user->subscriptionPayments()
            ->where('subscription_plan_id', $plan->id)
            ->where('checkout_mode', 'subscription')
            ->where('status', 'paid')
            ->whereNotNull('stripe_checkout_session_id')
            ->latest()
            ->first();

        if ($paidCheckout
            && ! StripeSubscription::query()
                ->where('subscription_payment_id', $paidCheckout->id)
                ->exists()) {
            return to_route('subscription.checkout.return', [
                'payment' => $paidCheckout,
                'session_id' => $paidCheckout->stripe_checkout_session_id,
            ]);
        }

        if ($user->hasPaidPlanAccess($plan) || $user->hasBlockingStripeSubscription()) {
            return to_route('dashboard');
        }

        $payment = DB::transaction(function () use ($user, $plan, $stripe): SubscriptionPayment {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $pendingPayment = $lockedUser->subscriptionPayments()
                ->where('checkout_mode', 'subscription')
                ->where('status', 'pending')
                ->latest()
                ->lockForUpdate()
                ->first();

            if ($pendingPayment) {
                return $pendingPayment;
            }

            return $lockedUser->subscriptionPayments()->create([
                'subscription_plan_id' => $plan->id,
                'amount' => $stripe->amountFor($plan),
                'currency' => $plan->currency,
                'status' => 'pending',
                'checkout_mode' => 'subscription',
                'recurring_consent_at' => now(),
            ]);
        });

        try {
            $checkoutUrl = $stripe->createCheckoutSession($payment, $user, $plan);
        } catch (RuntimeException $exception) {
            $payment->update(['status' => 'failed']);

            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => $exception->getMessage()]);
        } catch (ConnectionException) {
            $payment->update(['status' => 'failed']);

            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => 'Stripe ne répond pas pour le moment. Réessayez dans quelques instants.']);
        }

        return redirect()->away($checkoutUrl);
    }

    public function complete(
        Request $request,
        SubscriptionPayment $payment,
        StripeCheckoutService $stripe,
        StripeSubscriptionSyncService $subscriptions,
    ): RedirectResponse {
        abort_unless($payment->user_id === $request->user()?->id, 404);

        $sessionId = $request->query('session_id');

        if (! is_string($sessionId) || $sessionId !== $payment->stripe_checkout_session_id) {
            abort(400, 'La session de paiement Stripe ne correspond pas.');
        }

        try {
            $session = $stripe->retrieveCheckoutSession($sessionId);
            $confirmed = $stripe->confirmCheckout($payment, $session);

            if ($confirmed && $payment->checkout_mode === 'subscription') {
                $this->synchronizeCheckoutSubscription($session, $stripe, $subscriptions);
            }
        } catch (ConnectionException) {
            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => 'Impossible de vérifier le paiement auprès de Stripe pour le moment.']);
        } catch (RuntimeException $exception) {
            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => $exception->getMessage()]);
        }

        if (! $confirmed) {
            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => 'Le paiement n’est pas encore confirmé par Stripe.']);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Abonnement confirmé. Créez votre première boutique pour activer le forfait.',
        ]);

        return to_route('dashboard');
    }

    public function webhook(
        Request $request,
        StripeCheckoutService $stripe,
        StripeSubscriptionSyncService $subscriptions,
    ): JsonResponse {
        $payload = $request->getContent();

        if (! $stripe->verifyWebhookSignature($payload, $request->header('Stripe-Signature'))) {
            return response()->json(['message' => 'Signature Stripe invalide.'], 400);
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->json(['message' => 'Payload JSON invalide.'], 400);
        }

        if (! is_array($event)) {
            return response()->json(['message' => 'Payload Stripe invalide.'], 400);
        }

        $type = $event['type'] ?? null;
        $object = $event['data']['object'] ?? null;

        if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $paymentId = is_array($object)
                ? ($object['metadata']['subscription_payment_id'] ?? null)
                : null;

            if (! is_array($object) || ! is_string($paymentId) || ! ctype_digit($paymentId)) {
                return response()->json(['message' => 'Session de paiement absente des métadonnées.'], 400);
            }

            $payment = SubscriptionPayment::query()->find((int) $paymentId);

            if (! $payment) {
                Log::warning('Stripe webhook references an unknown subscription payment.', [
                    'subscription_payment_id' => $paymentId,
                ]);

                return response()->json(['received' => true]);
            }

            try {
                $confirmed = $stripe->confirmCheckout($payment, $object);

                if ($confirmed && $payment->checkout_mode === 'subscription') {
                    $this->synchronizeCheckoutSubscription($object, $stripe, $subscriptions);
                }
            } catch (ConnectionException|RuntimeException $exception) {
                Log::error('Stripe checkout webhook could not be processed.', [
                    'subscription_payment_id' => $payment->id,
                    'exception' => $exception->getMessage(),
                ]);

                return response()->json(['message' => 'Le webhook Stripe n’a pas pu être traité.'], 500);
            }

            return response()->json(['received' => true]);
        }

        if (! is_array($object)) {
            return response()->json(['received' => true]);
        }

        try {
            if (in_array($type, [
                'customer.subscription.created',
                'customer.subscription.updated',
                'customer.subscription.deleted',
            ], true)) {
                $subscriptionId = $object['id'] ?? null;

                if (! is_string($subscriptionId) || ! str_starts_with($subscriptionId, 'sub_')) {
                    return response()->json(['message' => 'Identifiant d’abonnement Stripe invalide.'], 400);
                }

                $subscriptions->synchronize($stripe->retrieveSubscription($subscriptionId));
            } elseif ($type === 'invoice.payment_failed') {
                $subscriptions->markInvoicePaymentFailed($object, $stripe);
            } elseif ($type === 'invoice.paid') {
                $subscriptions->synchronizePaidInvoice($object, $stripe);
            }
        } catch (ConnectionException|RuntimeException $exception) {
            Log::error('Stripe subscription webhook could not be processed.', [
                'event_type' => $type,
                'exception' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Le webhook Stripe n’a pas pu être traité.'], 500);
        }

        return response()->json(['received' => true]);
    }

    public function portal(
        Request $request,
        Store $store,
        StripeCheckoutService $stripe,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $storeSubscription = $store->subscription()->first();
        abort_unless(is_string($storeSubscription?->stripe_subscription_id), 404);

        $billing = StripeSubscription::query()
            ->where('stripe_subscription_id', $storeSubscription->stripe_subscription_id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        try {
            return redirect()->away($stripe->createCustomerPortalSession($billing));
        } catch (ConnectionException) {
            return back()->withErrors([
                'stripe' => 'Stripe ne répond pas pour le moment. Réessayez dans quelques instants.',
            ]);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['stripe' => $exception->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function synchronizeCheckoutSubscription(
        array $session,
        StripeCheckoutService $stripe,
        StripeSubscriptionSyncService $subscriptions,
    ): void {
        $subscriptionId = $session['subscription'] ?? null;

        if (is_array($subscriptionId)) {
            $subscriptionId = $subscriptionId['id'] ?? null;
        }

        if (! is_string($subscriptionId) || ! str_starts_with($subscriptionId, 'sub_')) {
            throw new RuntimeException('La session Checkout ne contient pas d’abonnement Stripe.');
        }

        $subscriptions->synchronize($stripe->retrieveSubscription($subscriptionId));
    }
}
