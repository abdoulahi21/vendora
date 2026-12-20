<?php

namespace App\Services;

use App\Models\StoreSubscription;
use App\Models\StripeSubscription;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class StripeSubscriptionSyncService
{
    /**
     * @param  array<string, mixed>  $stripeSubscription
     */
    public function synchronize(array $stripeSubscription): ?StripeSubscription
    {
        $subscriptionId = $stripeSubscription['id'] ?? null;
        $customerId = $stripeSubscription['customer'] ?? null;
        if (is_array($customerId)) {
            $customerId = $customerId['id'] ?? null;
        }
        $metadata = $stripeSubscription['metadata'] ?? null;

        if (! is_string($subscriptionId)
            || ! str_starts_with($subscriptionId, 'sub_')
            || ! is_string($customerId)
            || ! str_starts_with($customerId, 'cus_')
            || ! is_array($metadata)) {
            throw new RuntimeException('Les données d’abonnement Stripe sont invalides.');
        }

        $paymentId = $metadata['subscription_payment_id'] ?? null;

        if (! is_string($paymentId) || ! ctype_digit($paymentId)) {
            throw new RuntimeException('L’abonnement Stripe ne contient pas la référence de paiement Vendora.');
        }

        $payment = SubscriptionPayment::query()->find((int) $paymentId);

        if (! $payment) {
            Log::warning('Stripe subscription references an unknown subscription payment.', [
                'stripe_subscription_id' => $subscriptionId,
                'subscription_payment_id' => $paymentId,
            ]);

            return null;
        }

        if ($payment->checkout_mode !== 'subscription'
            || (string) $payment->user_id !== (string) ($metadata['user_id'] ?? '')
            || (string) $payment->subscription_plan_id !== (string) ($metadata['subscription_plan_id'] ?? '')) {
            throw new RuntimeException('Les métadonnées de l’abonnement Stripe ne correspondent pas au paiement.');
        }

        $status = $stripeSubscription['status'] ?? null;
        $periodStart = $this->timestamp(
            $stripeSubscription['current_period_start']
                ?? data_get($stripeSubscription, 'items.data.0.current_period_start'),
        );
        $periodEnd = $this->timestamp(
            $stripeSubscription['current_period_end']
                ?? data_get($stripeSubscription, 'items.data.0.current_period_end'),
        );

        if (! is_string($status)
            || ! in_array($status, [
                'active',
                'canceled',
                'incomplete',
                'incomplete_expired',
                'past_due',
                'paused',
                'trialing',
                'unpaid',
            ], true)
            || $periodStart === null
            || $periodEnd === null
            || $periodEnd <= $periodStart) {
            throw new RuntimeException('La période de facturation Stripe est invalide.');
        }

        $existing = StripeSubscription::query()
            ->where('stripe_subscription_id', $subscriptionId)
            ->orWhere('subscription_payment_id', $payment->id)
            ->first();

        if ($existing && ($existing->stripe_subscription_id !== $subscriptionId
            || $existing->subscription_payment_id !== $payment->id
            || $existing->user_id !== $payment->user_id
            || $existing->subscription_plan_id !== $payment->subscription_plan_id)) {
            throw new RuntimeException('Cet abonnement Stripe est déjà associé à un autre compte.');
        }

        $gracePeriodEndsAt = match ($status) {
            'past_due', 'unpaid' => $existing
                ? ($existing->grace_period_ends_at ?? now()->addDays(7))
                : now()->addDays(7),
            'canceled' => $existing?->grace_period_ends_at,
            default => null,
        };

        $stripeBilling = DB::transaction(function () use (
            $customerId,
            $existing,
            $gracePeriodEndsAt,
            $payment,
            $periodEnd,
            $periodStart,
            $status,
            $stripeSubscription,
            $subscriptionId,
        ): StripeSubscription {
            $record = $existing ?? new StripeSubscription;
            $record->forceFill([
                'user_id' => $payment->user_id,
                'subscription_plan_id' => $payment->subscription_plan_id,
                'subscription_payment_id' => $payment->id,
                'stripe_customer_id' => $customerId,
                'stripe_subscription_id' => $subscriptionId,
                'status' => $status,
                'current_period_start' => $periodStart,
                'current_period_end' => $periodEnd,
                'grace_period_ends_at' => $gracePeriodEndsAt,
                'cancel_at_period_end' => (bool) ($stripeSubscription['cancel_at_period_end'] ?? false),
                'cancelled_at' => $status === 'canceled'
                    ? $this->timestamp($stripeSubscription['canceled_at'] ?? null) ?? now()
                    : null,
            ])->save();

            return $record->refresh();
        });

        $this->synchronizeStoreSubscriptions($stripeBilling);

        return $stripeBilling;
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    public function markInvoicePaymentFailed(
        array $invoice,
        StripeCheckoutService $stripe,
    ): void {
        $subscriptionId = $this->subscriptionIdFromInvoice($invoice);

        if ($subscriptionId === null) {
            Log::warning('Stripe invoice payment failure has no subscription identifier.', [
                'stripe_invoice_id' => $invoice['id'] ?? null,
            ]);

            return;
        }

        $remoteSubscription = $stripe->retrieveSubscription($subscriptionId);
        $billing = $this->synchronize($remoteSubscription);

        if (! $billing) {
            return;
        }

        if (in_array($remoteSubscription['status'] ?? null, ['active', 'trialing'], true)) {
            return;
        }

        if (! in_array($billing->status, ['past_due', 'unpaid'], true)) {
            $billing->update([
                'status' => 'past_due',
                'grace_period_ends_at' => now()->addDays(7),
            ]);
        } elseif ($billing->grace_period_ends_at === null) {
            $billing->update(['grace_period_ends_at' => now()->addDays(7)]);
        }

        $this->synchronizeStoreSubscriptions($billing->fresh());
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    public function synchronizePaidInvoice(
        array $invoice,
        StripeCheckoutService $stripe,
    ): void {
        $subscriptionId = $this->subscriptionIdFromInvoice($invoice);

        if ($subscriptionId === null) {
            return;
        }

        $this->synchronize($stripe->retrieveSubscription($subscriptionId));
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function subscriptionIdFromInvoice(array $invoice): ?string
    {
        $subscriptionId = $invoice['subscription']
            ?? data_get($invoice, 'parent.subscription_details.subscription');

        if (is_array($subscriptionId)) {
            $subscriptionId = $subscriptionId['id'] ?? null;
        }

        return is_string($subscriptionId) && str_starts_with($subscriptionId, 'sub_')
            ? $subscriptionId
            : null;
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
            return null;
        }

        return CarbonImmutable::createFromTimestampUTC((int) $value);
    }

    private function synchronizeStoreSubscriptions(StripeSubscription $billing): void
    {
        $storeSubscriptions = StoreSubscription::query()
            ->where('stripe_subscription_id', $billing->stripe_subscription_id)
            ->with('store')
            ->get();

        foreach ($storeSubscriptions as $storeSubscription) {
            $storeSubscription->update([
                'subscription_plan_id' => $billing->subscription_plan_id,
                'status' => $billing->storeStatus(),
                'starts_at' => $billing->startsAtForTimezone($storeSubscription->store->timezone),
                'ends_at' => $billing->endsAtForTimezone($storeSubscription->store->timezone),
                'grace_period_ends_at' => $billing->grace_period_ends_at,
            ]);
        }
    }
}
