<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\StripeCheckoutService;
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
    public function show(Request $request): Response|RedirectResponse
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
            'test_mode' => true,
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

        if ($user->stores()->exists()) {
            return to_route('dashboard');
        }

        $existingPaidPayment = $user->subscriptionPayments()
            ->where('subscription_plan_id', $plan->id)
            ->where('status', 'paid')
            ->exists();

        if ($existingPaidPayment) {
            return to_route('dashboard');
        }

        try {
            $payment = DB::transaction(function () use ($user, $plan, $stripe): SubscriptionPayment {
                return $user->subscriptionPayments()->create([
                    'subscription_plan_id' => $plan->id,
                    'amount' => $stripe->amountFor($plan),
                    'currency' => $plan->currency,
                    'status' => 'pending',
                ]);
            });

            return redirect()->away($stripe->createCheckoutSession($payment, $user, $plan));
        } catch (RuntimeException $exception) {
            if (isset($payment)) {
                $payment->update(['status' => 'failed']);
            }

            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => $exception->getMessage()]);
        } catch (ConnectionException) {
            if (isset($payment)) {
                $payment->update(['status' => 'failed']);
            }

            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => 'Stripe ne répond pas pour le moment. Réessayez dans quelques instants.']);
        }
    }

    public function complete(
        Request $request,
        SubscriptionPayment $payment,
        StripeCheckoutService $stripe,
    ): RedirectResponse {
        abort_unless($payment->user_id === $request->user()?->id, 404);

        $sessionId = $request->query('session_id');

        if (! is_string($sessionId) || $sessionId !== $payment->stripe_checkout_session_id) {
            abort(400, 'La session de paiement Stripe ne correspond pas.');
        }

        try {
            $session = $stripe->retrieveCheckoutSession($sessionId);
        } catch (ConnectionException) {
            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => 'Impossible de vérifier le paiement auprès de Stripe pour le moment.']);
        } catch (RuntimeException $exception) {
            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => $exception->getMessage()]);
        }

        if (! $stripe->confirmCheckout($payment, $session)) {
            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => 'Le paiement n’est pas encore confirmé par Stripe.']);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Paiement de test confirmé. Créez votre première boutique pour activer le forfait.',
        ]);

        return to_route('dashboard');
    }

    public function webhook(Request $request, StripeCheckoutService $stripe): JsonResponse
    {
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

        if (! in_array($event['type'] ?? null, [
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded',
        ], true)) {
            return response()->json(['received' => true]);
        }

        $session = $event['data']['object'] ?? null;
        $paymentId = is_array($session)
            ? ($session['metadata']['subscription_payment_id'] ?? null)
            : null;

        if (! is_array($session) || ! is_string($paymentId) || ! ctype_digit($paymentId)) {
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
            $stripe->confirmCheckout($payment, $session);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 400);
        }

        return response()->json(['received' => true]);
    }
}
