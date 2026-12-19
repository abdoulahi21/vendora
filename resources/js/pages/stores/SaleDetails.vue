<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import { dashboard } from '@/routes';

type TransactionItem = {
    id: number;
    product_name: string;
    variant_name: string;
    sku: string | null;
    quantity: string | number;
    unit_price: string | number;
    tax_rate: string | number;
    discount: string | number;
    line_total: string | number;
    returned_quantity: string | number | null;
};

type Payment = {
    id: number;
    method: string;
    amount: string | number;
    reference: string | null;
    paid_at: string;
};

type ReturnItem = {
    id: number;
    product_name: string;
    variant_name: string | null;
    quantity: string | number;
    unit_price: string | number;
    tax_rate: string | number;
    line_total: string | number;
};

type SaleReturn = {
    id: number;
    return_number: string;
    reason: string | null;
    restocked: boolean;
    total: string | number;
    created_at: string;
    items: ReturnItem[];
    refunds: Refund[];
};

type Refund = {
    id: number;
    method: string;
    amount: string | number;
    reference: string | null;
    refunded_at: string;
};

const props = defineProps<{
    section: 'sales' | 'orders';
    store: {
        id: number;
        name: string;
        currency: string;
        logo_url: string | null;
        country_code: string;
        business_name: string | null;
        ninea: string | null;
        rccm: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
    };
    transaction: {
        id: number;
        order_number: string;
        type: 'sale' | 'order';
        status: string;
        fulfillment_status: string | null;
        fulfillment_method: string | null;
        fulfillment_details: string | null;
        fulfillment_reference: string | null;
        fulfilled_at: string | null;
        currency: string;
        subtotal: string | number;
        tax_total: string | number;
        discount_total: string | number;
        total: string | number;
        paid_amount: string | number | null;
        refunded_amount: string | number | null;
        returned_amount: string | number | null;
        sold_at: string;
        notes: string | null;
        customer: {
            id: number;
            name: string;
            email: string | null;
            phone: string | null;
        } | null;
        creator: { id: number; name: string } | null;
        items: TransactionItem[];
        payments: Payment[];
        returns: SaleReturn[];
        refunds: Refund[];
    };
}>();

const returnForm = useForm({
    items: props.transaction.items.map((item) => ({
        sale_item_id: item.id,
        quantity: 0,
    })),
    reason: '',
    restocked: true,
    refund_amount: 0,
    refund_method: 'cash',
    refund_reference: '',
});

const fulfillmentForm = useForm({
    fulfillment_status: '',
    fulfillment_method: props.transaction.fulfillment_method ?? 'pickup',
    fulfillment_reference: props.transaction.fulfillment_reference ?? '',
});
const refundForm = useForm({
    amount: 0,
    method: 'cash',
    reference: '',
});
const refundTargetId = ref<number | null>(null);

const currencyFormatter = new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: props.transaction.currency || props.store.currency,
});
const taxLabel = computed(() =>
    props.store.country_code === 'SN' ? 'TVA' : 'Taxe',
);
const printReturnId = ref<number | null>(null);

const grossPaidAmount = computed(() =>
    Number(props.transaction.paid_amount ?? 0),
);
const refundedAmount = computed(() =>
    Number(props.transaction.refunded_amount ?? 0),
);
const returnedAmount = computed(() =>
    Number(props.transaction.returned_amount ?? 0),
);
const paidAmount = computed(() =>
    Math.max(0, grossPaidAmount.value - refundedAmount.value),
);
const remainingBalance = computed(() =>
    Math.max(
        0,
        Number(props.transaction.total) -
            returnedAmount.value -
            paidAmount.value,
    ),
);
const refundDue = computed(() =>
    Math.max(
        0,
        paidAmount.value -
            (Number(props.transaction.total) - returnedAmount.value),
    ),
);
const selectedReturnTotal = computed(() =>
    returnForm.items.reduce((total, formItem) => {
        const saleItem = props.transaction.items.find(
            (item) => item.id === formItem.sale_item_id,
        );

        return saleItem
            ? total +
                  Math.round(
                      (Number(saleItem.line_total) *
                          Number(formItem.quantity) *
                          100) /
                          Number(saleItem.quantity),
                  ) /
                      100
            : total;
    }, 0),
);
const maximumRefund = computed(() =>
    Math.max(
        0,
        Math.min(
            selectedReturnTotal.value,
            grossPaidAmount.value - refundedAmount.value,
        ),
    ),
);
const canRecordReturn = computed(
    () =>
        props.transaction.status !== 'cancelled' &&
        props.transaction.items.some((item) => availableQuantity(item) > 0),
);
const isOrder = computed(() => props.transaction.type === 'order');
const nextFulfillmentStatus = computed(() => {
    if (props.transaction.status === 'cancelled') {
        return null;
    }

    return (
        {
            pending: 'processing',
            processing:
                props.transaction.fulfillment_method === 'delivery'
                    ? 'shipped'
                    : 'ready_for_pickup',
            ready_for_pickup: 'picked_up',
            shipped: 'delivered',
        }[props.transaction.fulfillment_status ?? ''] ?? null
    );
});
const fulfillmentLabels: Record<string, string> = {
    pending: 'À préparer',
    processing: 'En préparation',
    ready_for_pickup: 'Prête au retrait',
    shipped: 'Expédiée',
    delivered: 'Livrée',
    picked_up: 'Retirée par le client',
    returned: 'Articles retournés',
    cancelled: 'Annulée',
};
const nextFulfillmentLabel = computed(() =>
    nextFulfillmentStatus.value
        ? fulfillmentLabels[nextFulfillmentStatus.value]
        : null,
);
const backHref = computed(() =>
    props.section === 'orders'
        ? `/stores/${props.store.id}/orders`
        : `/stores/${props.store.id}/sales`,
);

const paymentMethods: Record<string, string> = {
    cash: 'Espèces',
    card: 'Carte',
    bank_transfer: 'Virement bancaire',
    mobile_money: 'Paiement mobile',
    other: 'Autre',
};

function availableQuantity(item: TransactionItem): number {
    return Math.max(
        0,
        Number(item.quantity) - Number(item.returned_quantity ?? 0),
    );
}

function formatCurrency(value: string | number): string {
    return currencyFormatter.format(Number(value));
}

function formatDate(value: string): string {
    return new Date(value).toLocaleString('fr-FR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function printInvoice() {
    printReturnId.value = null;
    window.print();
}

async function printCreditNote(returnId: number) {
    printReturnId.value = returnId;
    await nextTick();
    window.print();
    printReturnId.value = null;
}

function submitReturn() {
    const url = `/stores/${props.store.id}/${isOrder.value ? 'orders' : 'sales'}/${props.transaction.id}/returns`;

    returnForm
        .transform((data) => ({
            ...data,
            items: data.items.filter((item) => Number(item.quantity) > 0),
        }))
        .post(url, {
            onSuccess: () => returnForm.reset(),
        });
}

function returnRefundableAmount(saleReturn: SaleReturn): number {
    const alreadyRefunded = saleReturn.refunds.reduce(
        (sum, refund) => sum + Number(refund.amount),
        0,
    );

    return Math.max(
        0,
        Math.min(Number(saleReturn.total) - alreadyRefunded, paidAmount.value),
    );
}

function prepareRefund(saleReturn: SaleReturn) {
    refundTargetId.value = saleReturn.id;
    refundForm.reset();
    refundForm.amount = returnRefundableAmount(saleReturn);
}

function submitAdditionalRefund(saleReturn: SaleReturn) {
    const url = `/stores/${props.store.id}/${isOrder.value ? 'orders' : 'sales'}/${props.transaction.id}/returns/${saleReturn.id}/refunds`;

    refundForm.post(url, {
        onSuccess: () => {
            refundTargetId.value = null;
            refundForm.reset();
        },
    });
}

function advanceFulfillment() {
    if (!nextFulfillmentStatus.value) {
        return;
    }

    fulfillmentForm.fulfillment_status = nextFulfillmentStatus.value;
    fulfillmentForm.patch(
        `/stores/${props.store.id}/orders/${props.transaction.id}/fulfillment`,
    );
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Ventes et commandes', href: '#' },
            { title: 'Détail', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`${transaction.order_number} — ${store.name}`" />

    <main class="print-hidden flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"
        >
            <div>
                <Link
                    :href="`/stores/${store.id}`"
                    class="text-sm font-medium text-muted-foreground hover:text-foreground"
                >
                    {{ store.name }}
                </Link>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ transaction.order_number }}
                    </h1>
                    <span
                        class="rounded-full px-3 py-1 text-xs font-medium"
                        :class="
                            transaction.status === 'pending'
                                ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300'
                                : transaction.status === 'cancelled'
                                  ? 'bg-red-500/10 text-red-700 dark:text-red-300'
                                  : 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                        "
                    >
                        {{
                            transaction.status === 'cancelled'
                                ? 'Annulée'
                                : transaction.status === 'pending'
                                  ? 'En attente de règlement'
                                  : isOrder
                                    ? 'Commande réglée'
                                    : 'Vente terminée'
                        }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    Détail
                    {{ isOrder ? 'de la commande' : 'de la vente' }} enregistrée
                    le {{ formatDate(transaction.sold_at) }}.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="inline-flex w-fit items-center rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white transition hover:bg-emerald-800"
                    @click="printInvoice"
                >
                    Imprimer la facture
                </button>
                <Link
                    :href="backHref"
                    class="inline-flex w-fit items-center rounded-lg border px-4 py-2 text-sm font-medium transition hover:bg-muted"
                >
                    Retour aux
                    {{ section === 'orders' ? 'commandes' : 'ventes' }}
                </Link>
            </div>
        </header>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div class="flex flex-col gap-6">
                <section class="overflow-hidden rounded-xl border bg-card">
                    <div class="border-b px-5 py-4">
                        <h2 class="font-semibold">Articles</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ transaction.items.length }} ligne(s)
                        </p>
                    </div>
                    <div class="divide-y">
                        <article
                            v-for="item in transaction.items"
                            :key="item.id"
                            class="grid gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                        >
                            <div class="min-w-0">
                                <h3 class="truncate font-medium">
                                    {{ item.product_name }}
                                </h3>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ item.variant_name }}
                                    <span v-if="item.sku">
                                        · SKU {{ item.sku }}</span
                                    >
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ item.quantity }} ×
                                    {{ formatCurrency(item.unit_price) }}
                                    · {{ taxLabel }}
                                    {{ Number(item.tax_rate) }} %
                                    <span v-if="Number(item.discount) > 0">
                                        · Remise
                                        {{ formatCurrency(item.discount) }}
                                    </span>
                                </p>
                            </div>
                            <p class="font-semibold sm:text-right">
                                {{ formatCurrency(item.line_total) }}
                            </p>
                        </article>
                    </div>
                </section>

                <section
                    v-if="
                        transaction.returns.length || transaction.refunds.length
                    "
                    class="overflow-hidden rounded-xl border bg-card"
                >
                    <div class="border-b px-5 py-4">
                        <h2 class="font-semibold">Retours et remboursements</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Historique des articles retournés et des sommes
                            remboursées.
                        </p>
                    </div>
                    <div v-if="transaction.returns.length" class="divide-y">
                        <article
                            v-for="saleReturn in transaction.returns"
                            :key="saleReturn.id"
                            class="px-5 py-4"
                        >
                            <div
                                class="flex flex-wrap items-start justify-between gap-3"
                            >
                                <div>
                                    <p class="font-medium">
                                        {{ saleReturn.return_number }}
                                    </p>
                                    <p
                                        class="mt-1 text-sm text-muted-foreground"
                                    >
                                        {{ formatDate(saleReturn.created_at) }}
                                        ·
                                        {{
                                            saleReturn.restocked
                                                ? 'Stock réintégré'
                                                : 'Stock non réintégré'
                                        }}
                                    </p>
                                    <p
                                        v-if="saleReturn.reason"
                                        class="mt-1 text-sm text-muted-foreground"
                                    >
                                        Motif : {{ saleReturn.reason }}
                                    </p>
                                </div>
                                <p class="font-semibold">
                                    {{ formatCurrency(saleReturn.total) }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="mt-3 text-sm font-medium text-primary hover:underline"
                                @click="printCreditNote(saleReturn.id)"
                            >
                                Imprimer l’avoir
                            </button>
                            <ul
                                class="mt-3 grid gap-1 text-sm text-muted-foreground"
                            >
                                <li
                                    v-for="item in saleReturn.items"
                                    :key="item.id"
                                >
                                    {{ item.product_name }} ·
                                    {{ item.quantity }} ×
                                    {{ formatCurrency(item.unit_price) }}
                                </li>
                            </ul>
                            <p class="mt-3 text-xs text-muted-foreground">
                                Remboursé :
                                {{
                                    formatCurrency(
                                        saleReturn.refunds.reduce(
                                            (sum, refund) =>
                                                sum + Number(refund.amount),
                                            0,
                                        ),
                                    )
                                }}
                                sur {{ formatCurrency(saleReturn.total) }}
                            </p>
                            <button
                                v-if="returnRefundableAmount(saleReturn) > 0"
                                type="button"
                                class="mt-3 text-sm font-medium text-primary hover:underline"
                                @click="prepareRefund(saleReturn)"
                            >
                                Enregistrer un remboursement complémentaire
                            </button>
                            <form
                                v-if="refundTargetId === saleReturn.id"
                                class="mt-3 grid gap-3 rounded-lg bg-muted/40 p-3 sm:grid-cols-2"
                                @submit.prevent="
                                    submitAdditionalRefund(saleReturn)
                                "
                            >
                                <label class="text-sm font-medium">
                                    Montant
                                    <input
                                        v-model.number="refundForm.amount"
                                        type="number"
                                        min="0.01"
                                        :max="
                                            returnRefundableAmount(saleReturn)
                                        "
                                        step="0.01"
                                        required
                                        class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                                    />
                                </label>
                                <label class="text-sm font-medium">
                                    Mode
                                    <select
                                        v-model="refundForm.method"
                                        class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                                    >
                                        <option
                                            v-for="(
                                                label, method
                                            ) in paymentMethods"
                                            :key="method"
                                            :value="method"
                                        >
                                            {{ label }}
                                        </option>
                                    </select>
                                </label>
                                <label
                                    class="text-sm font-medium sm:col-span-2"
                                >
                                    Référence (facultatif)
                                    <input
                                        v-model="refundForm.reference"
                                        maxlength="255"
                                        class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                                    />
                                </label>
                                <p
                                    v-if="refundForm.errors.amount"
                                    class="text-sm text-destructive sm:col-span-2"
                                >
                                    {{ refundForm.errors.amount }}
                                </p>
                                <button
                                    type="submit"
                                    :disabled="
                                        refundForm.processing ||
                                        refundForm.amount >
                                            returnRefundableAmount(saleReturn)
                                    "
                                    class="inline-flex w-fit items-center rounded-lg bg-primary px-3 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                >
                                    {{
                                        refundForm.processing
                                            ? 'Enregistrement…'
                                            : 'Confirmer le remboursement'
                                    }}
                                </button>
                            </form>
                        </article>
                    </div>
                    <div
                        v-if="transaction.refunds.length"
                        class="divide-y border-t"
                    >
                        <article
                            v-for="refund in transaction.refunds"
                            :key="refund.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
                        >
                            <div>
                                <p class="font-medium">
                                    Remboursement ·
                                    {{
                                        paymentMethods[refund.method] ??
                                        refund.method
                                    }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ formatDate(refund.refunded_at) }}
                                    <span v-if="refund.reference">
                                        · Réf. {{ refund.reference }}
                                    </span>
                                </p>
                            </div>
                            <p class="font-semibold">
                                {{ formatCurrency(refund.amount) }}
                            </p>
                        </article>
                    </div>
                </section>

                <section v-if="isOrder" class="rounded-xl border bg-card p-5">
                    <h2 class="font-semibold">Préparation et livraison</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            fulfillmentLabels[
                                transaction.fulfillment_status ?? ''
                            ] ?? 'Suivi non renseigné'
                        }}
                        ·
                        {{
                            transaction.fulfillment_method === 'delivery'
                                ? 'Livraison'
                                : transaction.fulfillment_method === 'pickup'
                                  ? 'Retrait en boutique'
                                  : 'Mode à choisir'
                        }}
                    </p>
                    <p
                        v-if="transaction.fulfillment_details"
                        class="mt-3 text-sm whitespace-pre-wrap"
                    >
                        {{ transaction.fulfillment_details }}
                    </p>
                    <p
                        v-if="transaction.fulfillment_reference"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        Référence : {{ transaction.fulfillment_reference }}
                    </p>
                    <p
                        v-if="transaction.fulfilled_at"
                        class="mt-2 text-xs text-muted-foreground"
                    >
                        Terminé le {{ formatDate(transaction.fulfilled_at) }}
                    </p>
                    <form
                        v-if="nextFulfillmentStatus"
                        class="mt-4 grid gap-3 sm:grid-cols-2"
                        @submit.prevent="advanceFulfillment"
                    >
                        <label
                            v-if="transaction.fulfillment_status === 'pending'"
                            class="text-sm font-medium"
                        >
                            Mode d’exécution
                            <select
                                v-model="fulfillmentForm.fulfillment_method"
                                class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                            >
                                <option value="pickup">
                                    Retrait en boutique
                                </option>
                                <option value="delivery">Livraison</option>
                            </select>
                        </label>
                        <label
                            v-if="
                                fulfillmentForm.fulfillment_method ===
                                    'delivery' &&
                                ['processing', 'shipped'].includes(
                                    transaction.fulfillment_status ?? '',
                                )
                            "
                            class="text-sm font-medium"
                        >
                            Référence de livraison (facultatif)
                            <input
                                v-model="fulfillmentForm.fulfillment_reference"
                                maxlength="255"
                                class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <p
                            v-if="fulfillmentForm.errors.fulfillment_method"
                            class="text-sm text-destructive sm:col-span-2"
                        >
                            {{ fulfillmentForm.errors.fulfillment_method }}
                        </p>
                        <p
                            v-if="fulfillmentForm.errors.fulfillment_status"
                            class="text-sm text-destructive sm:col-span-2"
                        >
                            {{ fulfillmentForm.errors.fulfillment_status }}
                        </p>
                        <button
                            type="submit"
                            :disabled="fulfillmentForm.processing"
                            class="inline-flex w-fit items-center rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                        >
                            {{
                                fulfillmentForm.processing
                                    ? 'Mise à jour…'
                                    : nextFulfillmentStatus === 'processing'
                                      ? 'Démarrer la préparation'
                                      : `Marquer comme « ${nextFulfillmentLabel} »`
                            }}
                        </button>
                    </form>
                </section>

                <section
                    v-if="canRecordReturn"
                    class="rounded-xl border bg-card p-5"
                >
                    <h2 class="font-semibold">Enregistrer un retour</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Indiquez les quantités reçues. Le remboursement est
                        manuel et ne peut pas dépasser les encaissements nets.
                    </p>
                    <form
                        class="mt-5 grid gap-4"
                        @submit.prevent="submitReturn"
                    >
                        <div class="grid gap-3">
                            <div
                                v-for="item in transaction.items"
                                v-show="availableQuantity(item) > 0"
                                :key="item.id"
                                class="grid gap-2 rounded-lg border p-3 sm:grid-cols-[minmax(0,1fr)_120px]"
                            >
                                <div>
                                    <p class="text-sm font-medium">
                                        {{ item.product_name }}
                                    </p>
                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ item.variant_name }} · disponible au
                                        retour :
                                        {{ availableQuantity(item) }}
                                    </p>
                                </div>
                                <label class="text-xs font-medium">
                                    Quantité retournée
                                    <input
                                        v-model.number="
                                            returnForm.items.find(
                                                (formItem) =>
                                                    formItem.sale_item_id ===
                                                    item.id,
                                            )!.quantity
                                        "
                                        type="number"
                                        min="0"
                                        :max="availableQuantity(item)"
                                        step="0.001"
                                        class="mt-1 w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                    />
                                </label>
                            </div>
                        </div>
                        <p
                            v-if="returnForm.errors.items"
                            class="text-sm text-destructive"
                        >
                            {{ returnForm.errors.items }}
                        </p>
                        <div>
                            <label
                                for="return-reason"
                                class="mb-1.5 block text-sm font-medium"
                            >
                                Motif (facultatif)
                            </label>
                            <input
                                id="return-reason"
                                v-model="returnForm.reason"
                                maxlength="255"
                                class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <p
                                v-if="returnForm.errors.reason"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ returnForm.errors.reason }}
                            </p>
                        </div>
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                v-model="returnForm.restocked"
                                type="checkbox"
                                class="size-4 rounded border"
                            />
                            Réintégrer les quantités retournées au stock
                        </label>
                        <div
                            class="grid gap-3 rounded-lg border p-3 sm:grid-cols-2"
                        >
                            <div class="sm:col-span-2">
                                <p class="text-sm font-medium">
                                    Valeur des articles sélectionnés :
                                    {{ formatCurrency(selectedReturnTotal) }}
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Remboursement maximal :
                                    {{ formatCurrency(maximumRefund) }}
                                </p>
                            </div>
                            <label class="text-sm font-medium">
                                Montant remboursé
                                <input
                                    v-model.number="returnForm.refund_amount"
                                    type="number"
                                    min="0"
                                    :max="maximumRefund"
                                    step="0.01"
                                    class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                                />
                                <span
                                    v-if="returnForm.errors.refund_amount"
                                    class="mt-1 block text-xs text-destructive"
                                >
                                    {{ returnForm.errors.refund_amount }}
                                </span>
                            </label>
                            <label class="text-sm font-medium">
                                Mode de remboursement
                                <select
                                    v-model="returnForm.refund_method"
                                    class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                                >
                                    <option
                                        v-for="(
                                            label, method
                                        ) in paymentMethods"
                                        :key="method"
                                        :value="method"
                                    >
                                        {{ label }}
                                    </option>
                                </select>
                            </label>
                            <label class="text-sm font-medium sm:col-span-2">
                                Référence (facultatif)
                                <input
                                    v-model="returnForm.refund_reference"
                                    maxlength="255"
                                    class="mt-1 w-full rounded-lg border bg-background px-3 py-2"
                                />
                            </label>
                        </div>
                        <button
                            type="submit"
                            :disabled="
                                returnForm.processing ||
                                selectedReturnTotal <= 0 ||
                                Number(returnForm.refund_amount) > maximumRefund
                            "
                            class="inline-flex w-fit items-center rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{
                                returnForm.processing
                                    ? 'Enregistrement…'
                                    : 'Enregistrer le retour'
                            }}
                        </button>
                    </form>
                </section>

                <section class="rounded-xl border bg-card">
                    <div class="border-b px-5 py-4">
                        <h2 class="font-semibold">Paiements reçus</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Historique des règlements associés.
                        </p>
                    </div>
                    <div v-if="transaction.payments.length" class="divide-y">
                        <article
                            v-for="payment in transaction.payments"
                            :key="payment.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
                        >
                            <div>
                                <p class="font-medium">
                                    {{
                                        paymentMethods[payment.method] ??
                                        payment.method
                                    }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ formatDate(payment.paid_at) }}
                                    <span v-if="payment.reference">
                                        · Réf. {{ payment.reference }}
                                    </span>
                                </p>
                            </div>
                            <p class="font-semibold">
                                {{ formatCurrency(payment.amount) }}
                            </p>
                        </article>
                    </div>
                    <p v-else class="px-5 py-8 text-sm text-muted-foreground">
                        Aucun paiement n’a encore été enregistré.
                    </p>
                </section>
            </div>

            <aside class="flex flex-col gap-6">
                <section class="rounded-xl border bg-card p-5">
                    <h2 class="font-semibold">Récapitulatif</h2>
                    <dl class="mt-4 grid gap-3 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">Sous-total</dt>
                            <dd>{{ formatCurrency(transaction.subtotal) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">
                                {{ taxLabel }}
                            </dt>
                            <dd>{{ formatCurrency(transaction.tax_total) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">Remises</dt>
                            <dd>
                                −{{
                                    formatCurrency(transaction.discount_total)
                                }}
                            </dd>
                        </div>
                        <div
                            class="flex justify-between gap-4 border-t pt-3 text-base font-semibold"
                        >
                            <dt>Total</dt>
                            <dd>{{ formatCurrency(transaction.total) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">Déjà payé</dt>
                            <dd>{{ formatCurrency(paidAmount) }}</dd>
                        </div>
                        <div
                            v-if="returnedAmount > 0"
                            class="flex justify-between gap-4"
                        >
                            <dt class="text-muted-foreground">
                                Articles retournés
                            </dt>
                            <dd>−{{ formatCurrency(returnedAmount) }}</dd>
                        </div>
                        <div
                            v-if="refundedAmount > 0"
                            class="flex justify-between gap-4"
                        >
                            <dt class="text-muted-foreground">Remboursé</dt>
                            <dd>{{ formatCurrency(refundedAmount) }}</dd>
                        </div>
                        <div
                            v-if="refundDue > 0"
                            class="flex justify-between gap-4 font-medium text-amber-700"
                        >
                            <dt>À rembourser</dt>
                            <dd>{{ formatCurrency(refundDue) }}</dd>
                        </div>
                        <div
                            class="flex justify-between gap-4 font-medium"
                            :class="
                                remainingBalance > 0
                                    ? 'text-amber-700 dark:text-amber-300'
                                    : 'text-emerald-700 dark:text-emerald-300'
                            "
                        >
                            <dt>Solde restant</dt>
                            <dd>{{ formatCurrency(remainingBalance) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-xl border bg-card p-5">
                    <h2 class="font-semibold">Informations</h2>
                    <dl class="mt-4 grid gap-4 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Client</dt>
                            <dd class="mt-1 font-medium">
                                {{
                                    transaction.customer?.name ??
                                    'Client comptoir'
                                }}
                            </dd>
                            <dd
                                v-if="transaction.customer?.email"
                                class="mt-1 text-muted-foreground"
                            >
                                {{ transaction.customer.email }}
                            </dd>
                            <dd
                                v-if="transaction.customer?.phone"
                                class="mt-1 text-muted-foreground"
                            >
                                {{ transaction.customer.phone }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                Enregistré par
                            </dt>
                            <dd class="mt-1 font-medium">
                                {{ transaction.creator?.name ?? '—' }}
                            </dd>
                        </div>
                        <div v-if="transaction.notes">
                            <dt class="text-muted-foreground">Notes</dt>
                            <dd class="mt-1 whitespace-pre-wrap">
                                {{ transaction.notes }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </aside>
        </div>
    </main>

    <article
        v-if="printReturnId === null"
        class="invoice-print hidden bg-white p-8 text-slate-950"
        aria-label="Facture à imprimer"
    >
        <header
            class="flex items-start justify-between gap-8 border-b-2 border-emerald-800 pb-6"
        >
            <div class="flex items-center gap-4">
                <img
                    v-if="store.logo_url"
                    :src="store.logo_url"
                    :alt="`Logo de ${store.name}`"
                    class="size-20 rounded-lg object-contain"
                />
                <div>
                    <h1 class="text-xl font-bold">
                        {{ store.business_name || store.name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{
                            isOrder ? 'Facture de commande' : 'Facture de vente'
                        }}
                    </p>
                    <p
                        v-if="store.address"
                        class="mt-1 max-w-xs text-xs whitespace-pre-wrap text-slate-600"
                    >
                        {{ store.address }}
                    </p>
                    <p
                        v-if="store.phone || store.email"
                        class="mt-1 text-xs text-slate-600"
                    >
                        {{ store.phone }}
                        <span v-if="store.phone && store.email"> · </span>
                        {{ store.email }}
                    </p>
                    <p
                        v-if="store.ninea || store.rccm"
                        class="mt-1 text-xs text-slate-600"
                    >
                        <span v-if="store.ninea"
                            >NINEA : {{ store.ninea }}</span
                        >
                        <span v-if="store.ninea && store.rccm"> · </span>
                        <span v-if="store.rccm">RCCM : {{ store.rccm }}</span>
                    </p>
                </div>
            </div>
            <div class="text-right">
                <p
                    class="text-xs font-bold tracking-[0.2em] text-emerald-800 uppercase"
                >
                    Facture
                </p>
                <p class="mt-1 text-lg font-bold">
                    {{ transaction.order_number }}
                </p>
                <p class="mt-1 text-sm text-slate-600">
                    Émise le {{ formatDate(transaction.sold_at) }}
                </p>
                <p class="mt-1 text-sm font-medium">
                    {{
                        transaction.status === 'cancelled'
                            ? 'Annulée'
                            : transaction.status === 'pending'
                              ? 'Paiement en attente'
                              : 'Terminée'
                    }}
                </p>
            </div>
        </header>

        <section class="mt-6 grid grid-cols-2 gap-8">
            <div>
                <h2
                    class="text-xs font-bold tracking-wider text-slate-500 uppercase"
                >
                    Facturé à
                </h2>
                <p class="mt-2 font-semibold">
                    {{ transaction.customer?.name ?? 'Client comptoir' }}
                </p>
                <p
                    v-if="transaction.customer?.email"
                    class="mt-1 text-sm text-slate-600"
                >
                    {{ transaction.customer.email }}
                </p>
                <p
                    v-if="transaction.customer?.phone"
                    class="mt-1 text-sm text-slate-600"
                >
                    {{ transaction.customer.phone }}
                </p>
            </div>
            <div class="text-right">
                <h2
                    class="text-xs font-bold tracking-wider text-slate-500 uppercase"
                >
                    Référence
                </h2>
                <p class="mt-2 font-semibold">{{ transaction.order_number }}</p>
                <p class="mt-1 text-sm text-slate-600">
                    {{ isOrder ? 'Commande' : 'Vente' }} du
                    {{ formatDate(transaction.sold_at) }}
                </p>
            </div>
        </section>

        <table class="mt-8 w-full border-collapse text-sm">
            <thead class="table-header-group">
                <tr class="border-b border-slate-300 text-left">
                    <th class="py-3 pr-3 font-semibold">Article</th>
                    <th class="px-3 py-3 text-right font-semibold">Qté</th>
                    <th class="px-3 py-3 text-right font-semibold">
                        Prix unitaire
                    </th>
                    <th class="px-3 py-3 text-right font-semibold">
                        {{ taxLabel }}
                    </th>
                    <th class="py-3 pl-3 text-right font-semibold">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="item in transaction.items"
                    :key="item.id"
                    class="border-b border-slate-200"
                >
                    <td class="py-3 pr-3">
                        <p class="font-medium">{{ item.product_name }}</p>
                        <p class="mt-0.5 text-xs text-slate-600">
                            {{ item.variant_name }}
                            <span v-if="item.sku"> · {{ item.sku }}</span>
                        </p>
                    </td>
                    <td class="px-3 py-3 text-right">{{ item.quantity }}</td>
                    <td class="px-3 py-3 text-right">
                        {{ formatCurrency(item.unit_price) }}
                    </td>
                    <td class="px-3 py-3 text-right">
                        {{ taxLabel }} {{ Number(item.tax_rate) }} %
                    </td>
                    <td class="py-3 pl-3 text-right font-medium">
                        {{ formatCurrency(item.line_total) }}
                    </td>
                </tr>
            </tbody>
        </table>

        <section class="mt-8 flex justify-end">
            <dl class="w-full max-w-xs space-y-2 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-600">Sous-total</dt>
                    <dd>{{ formatCurrency(transaction.subtotal) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-600">{{ taxLabel }}</dt>
                    <dd>{{ formatCurrency(transaction.tax_total) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-600">Remises</dt>
                    <dd>−{{ formatCurrency(transaction.discount_total) }}</dd>
                </div>
                <div
                    class="flex justify-between gap-4 border-t border-slate-300 pt-3 text-base font-bold"
                >
                    <dt>Total à payer</dt>
                    <dd>{{ formatCurrency(transaction.total) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-600">Avoirs / retours</dt>
                    <dd>−{{ formatCurrency(returnedAmount) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-600">Montant payé</dt>
                    <dd>{{ formatCurrency(paidAmount) }}</dd>
                </div>
                <div
                    v-if="refundDue > 0"
                    class="flex justify-between gap-4 font-medium text-orange-700"
                >
                    <dt>À rembourser</dt>
                    <dd>{{ formatCurrency(refundDue) }}</dd>
                </div>
                <div
                    class="flex justify-between gap-4 font-semibold"
                    :class="
                        remainingBalance > 0
                            ? 'text-orange-700'
                            : 'text-emerald-800'
                    "
                >
                    <dt>Solde restant</dt>
                    <dd>{{ formatCurrency(remainingBalance) }}</dd>
                </div>
            </dl>
        </section>

        <section v-if="transaction.payments.length" class="mt-8">
            <h2 class="border-b border-slate-300 pb-2 text-sm font-bold">
                Paiements reçus
            </h2>
            <div
                v-for="payment in transaction.payments"
                :key="payment.id"
                class="flex justify-between gap-4 border-b border-slate-200 py-2 text-sm"
            >
                <span>
                    {{ paymentMethods[payment.method] ?? payment.method }}
                    · {{ formatDate(payment.paid_at) }}
                    <span v-if="payment.reference">
                        · Réf. {{ payment.reference }}
                    </span>
                </span>
                <span class="font-medium">
                    {{ formatCurrency(payment.amount) }}
                </span>
            </div>
        </section>

        <p
            v-if="transaction.notes"
            class="mt-8 border-t border-slate-200 pt-4 text-sm whitespace-pre-wrap text-slate-600"
        >
            <span class="font-semibold text-slate-900">Note :</span>
            {{ transaction.notes }}
        </p>
    </article>

    <template v-for="saleReturn in transaction.returns" :key="saleReturn.id">
        <article
            v-if="printReturnId === saleReturn.id"
            class="invoice-print hidden bg-white p-8 text-slate-950"
            aria-label="Avoir à imprimer"
        >
            <header
                class="flex items-start justify-between gap-8 border-b-2 border-emerald-800 pb-6"
            >
                <div class="flex items-center gap-4">
                    <img
                        v-if="store.logo_url"
                        :src="store.logo_url"
                        :alt="`Logo de ${store.name}`"
                        class="size-20 rounded-lg object-contain"
                    />
                    <div>
                        <h1 class="text-xl font-bold">
                            {{ store.business_name || store.name }}
                        </h1>
                        <p
                            v-if="store.address"
                            class="mt-1 max-w-xs text-xs whitespace-pre-wrap text-slate-600"
                        >
                            {{ store.address }}
                        </p>
                        <p
                            v-if="store.phone || store.email"
                            class="mt-1 text-xs text-slate-600"
                        >
                            {{ store.phone }}
                            <span v-if="store.phone && store.email"> · </span>
                            {{ store.email }}
                        </p>
                        <p
                            v-if="store.ninea || store.rccm"
                            class="mt-1 text-xs text-slate-600"
                        >
                            <span v-if="store.ninea">
                                NINEA : {{ store.ninea }}
                            </span>
                            <span v-if="store.ninea && store.rccm"> · </span>
                            <span v-if="store.rccm">
                                RCCM : {{ store.rccm }}
                            </span>
                        </p>
                    </div>
                </div>
                <div class="text-right">
                    <p
                        class="text-xs font-bold tracking-[0.2em] text-emerald-800 uppercase"
                    >
                        Avoir
                    </p>
                    <p class="mt-1 text-lg font-bold">
                        {{ saleReturn.return_number }}
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        Émis le {{ formatDate(saleReturn.created_at) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-600">
                        Facture d’origine : {{ transaction.order_number }}
                    </p>
                </div>
            </header>

            <section class="mt-6 grid grid-cols-2 gap-8">
                <div>
                    <h2
                        class="text-xs font-bold tracking-wider text-slate-500 uppercase"
                    >
                        Client
                    </h2>
                    <p class="mt-2 font-semibold">
                        {{ transaction.customer?.name ?? 'Client comptoir' }}
                    </p>
                    <p
                        v-if="transaction.customer?.email"
                        class="mt-1 text-sm text-slate-600"
                    >
                        {{ transaction.customer.email }}
                    </p>
                </div>
                <div class="text-right">
                    <h2
                        class="text-xs font-bold tracking-wider text-slate-500 uppercase"
                    >
                        Motif du retour
                    </h2>
                    <p class="mt-2 text-sm">
                        {{ saleReturn.reason || 'Retour d’articles' }}
                    </p>
                </div>
            </section>

            <table class="mt-8 w-full border-collapse text-sm">
                <thead class="table-header-group">
                    <tr class="border-b border-slate-300 text-left">
                        <th class="py-3 pr-3 font-semibold">
                            Article retourné
                        </th>
                        <th class="px-3 py-3 text-right font-semibold">Qté</th>
                        <th class="px-3 py-3 text-right font-semibold">
                            Prix unitaire
                        </th>
                        <th class="px-3 py-3 text-right font-semibold">
                            {{ taxLabel }}
                        </th>
                        <th class="py-3 pl-3 text-right font-semibold">
                            Montant de l’avoir
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in saleReturn.items"
                        :key="item.id"
                        class="border-b border-slate-200"
                    >
                        <td class="py-3 pr-3">
                            <p class="font-medium">{{ item.product_name }}</p>
                            <p
                                v-if="item.variant_name"
                                class="mt-0.5 text-xs text-slate-600"
                            >
                                {{ item.variant_name }}
                            </p>
                        </td>
                        <td class="px-3 py-3 text-right">
                            {{ item.quantity }}
                        </td>
                        <td class="px-3 py-3 text-right">
                            {{ formatCurrency(item.unit_price) }}
                        </td>
                        <td class="px-3 py-3 text-right">
                            {{ taxLabel }} {{ Number(item.tax_rate) }} %
                        </td>
                        <td class="py-3 pl-3 text-right font-medium">
                            {{ formatCurrency(item.line_total) }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <section class="mt-8 flex justify-end">
                <dl class="w-full max-w-xs space-y-2 text-sm">
                    <div
                        class="flex justify-between gap-4 border-t border-slate-300 pt-3 text-base font-bold"
                    >
                        <dt>Total de l’avoir</dt>
                        <dd>{{ formatCurrency(saleReturn.total) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-600">Déjà remboursé</dt>
                        <dd>
                            {{
                                formatCurrency(
                                    saleReturn.refunds.reduce(
                                        (sum, refund) =>
                                            sum + Number(refund.amount),
                                        0,
                                    ),
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 font-semibold">
                        <dt>Reste à rembourser</dt>
                        <dd>
                            {{
                                formatCurrency(
                                    Math.max(
                                        0,
                                        Number(saleReturn.total) -
                                            saleReturn.refunds.reduce(
                                                (sum, refund) =>
                                                    sum + Number(refund.amount),
                                                0,
                                            ),
                                    ),
                                )
                            }}
                        </dd>
                    </div>
                </dl>
            </section>
        </article>
    </template>
</template>

<style>
@media print {
    @page {
        size: A4;
        margin: 14mm;
    }

    body * {
        visibility: hidden !important;
    }

    .print-hidden {
        display: none !important;
    }

    .invoice-print,
    .invoice-print * {
        visibility: visible !important;
    }

    .invoice-print {
        position: absolute;
        top: 0;
        left: 0;
        display: block !important;
        width: 100%;
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        color: #0f172a !important;
        box-shadow: none !important;
    }
}
</style>
