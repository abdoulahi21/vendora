<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { dashboard } from '@/routes';

type Customer = {
    id: number;
    name: string;
};

type Variant = {
    id: number;
    name: string;
    sku: string | null;
    price: string | number | null;
    stock_quantity: string | number;
    product: {
        name: string;
        unit: string;
        tax_rate: string | number | null;
    };
};

type OrderItem = {
    id: number;
    product_name: string;
    variant_name: string;
    quantity: string | number;
};

type Sale = {
    id: number;
    order_number: string;
    type: 'sale' | 'order';
    total: string | number;
    paid_amount: string | number | null;
    refunded_amount: string | number | null;
    returned_amount: string | number | null;
    fulfillment_status: string | null;
    fulfillment_method: string | null;
    currency: string;
    status: string;
    sold_at: string;
    customer: Customer | null;
    items?: OrderItem[];
};

const props = defineProps<{
    section: 'sales' | 'orders';
    store: {
        id: number;
        name: string;
        currency: string;
        prices_include_tax: boolean;
        default_tax_rate: string | number;
    };
    customers: Customer[];
    variants: Variant[];
    openOrders: Sale[];
    sales: Sale[];
}>();

const form = useForm({
    type: (props.section === 'orders' ? 'order' : 'sale') as 'sale' | 'order',
    customer_mode: (props.section === 'orders' ? 'existing' : 'walk_in') as
        | 'walk_in'
        | 'existing'
        | 'new',
    customer_id: null as number | null,
    new_customer: {
        name: '',
        email: '',
        phone: '',
    },
    payment_method: 'cash',
    initial_payment_amount: 0,
    fulfillment_method: 'pickup',
    fulfillment_details: '',
    notes: '',
    items: [{ product_variant_id: null as number | null, quantity: 1 }],
});

watch(
    () => form.customer_mode,
    (mode) => {
        if (mode !== 'existing') {
            form.customer_id = null;
        }

        if (mode !== 'new') {
            form.new_customer = { name: '', email: '', phone: '' };
        }
    },
);

const paymentForm = useForm({
    amount: 0,
    method: 'cash',
});

const selectedOrder = ref<Sale | null>(null);

const currencyFormatter = new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: props.store.currency,
});

const estimatedTotal = computed(
    () =>
        Math.round(
            form.items.reduce((total, item) => {
                const variant = props.variants.find(
                    (availableVariant) =>
                        availableVariant.id === item.product_variant_id,
                );

                if (!variant || variant.price === null || item.quantity <= 0) {
                    return total;
                }

                const gross =
                    Math.round(Number(variant.price) * item.quantity * 100) /
                    100;
                const taxRate = Number(
                    variant.product.tax_rate ?? props.store.default_tax_rate,
                );
                const tax = Math.round(gross * taxRate) / 100;

                return (
                    total +
                    (props.store.prices_include_tax ? gross : gross + tax)
                );
            }, 0) * 100,
        ) / 100,
);

const openOrders = computed(() => props.openOrders);

const history = computed(() => props.sales);

function netPaid(sale: Sale): number {
    return Math.max(
        0,
        Number(sale.paid_amount ?? 0) - Number(sale.refunded_amount ?? 0),
    );
}

function balance(sale: Sale): number {
    return Math.max(
        0,
        Number(sale.total) - Number(sale.returned_amount ?? 0) - netPaid(sale),
    );
}

function fulfillmentLabel(status: string | null): string {
    const labels: Record<string, string> = {
        pending: 'À préparer',
        processing: 'En préparation',
        ready_for_pickup: 'Prête au retrait',
        shipped: 'Expédiée',
        delivered: 'Livrée',
        picked_up: 'Retirée',
        returned: 'Retournée',
        cancelled: 'Annulée',
    };

    return status ? (labels[status] ?? status) : 'Non suivie';
}

const remainingBalance = computed(() =>
    selectedOrder.value ? balance(selectedOrder.value) : 0,
);

const estimatedBalance = computed(() =>
    Math.max(
        0,
        estimatedTotal.value - Number(form.initial_payment_amount || 0),
    ),
);

function variantDescription(variant: Variant): string {
    const price =
        variant.price === null
            ? 'Prix à définir'
            : currencyFormatter.format(Number(variant.price));

    return `${variant.product.name} · ${variant.name} · ${price} · stock ${variant.stock_quantity} ${variant.product.unit}`;
}

function addItem() {
    form.items.push({ product_variant_id: null, quantity: 1 });
}

function removeItem(index: number) {
    if (form.items.length > 1) {
        form.items.splice(index, 1);
    }
}

function submitSale() {
    form.post(`/stores/${props.store.id}/sales`, {
        onSuccess: () => form.reset(),
    });
}

function startPayment(order: Sale) {
    selectedOrder.value = order;
    paymentForm.reset();
    paymentForm.amount = Math.round(balance(order) * 100) / 100;
}

function submitPayment() {
    if (!selectedOrder.value) {
        return;
    }

    paymentForm.post(
        `/stores/${props.store.id}/orders/${selectedOrder.value.id}/payments`,
        {
            onSuccess: () => {
                selectedOrder.value = null;
                paymentForm.reset();
            },
        },
    );
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            {
                title: 'Ventes et commandes',
                href: '#',
            },
        ],
    },
});
</script>

<template>
    <Head
        :title="`${section === 'orders' ? 'Commandes' : 'Ventes'} — ${store.name}`"
    />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end"
        >
            <div>
                <Link
                    :href="`/stores/${store.id}`"
                    class="text-sm font-medium text-muted-foreground hover:text-foreground"
                    >{{ store.name }}</Link
                >
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    {{ section === 'orders' ? 'Commandes' : 'Ventes' }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        section === 'orders'
                            ? 'Créez des commandes avec acompte et suivez le solde restant.'
                            : 'Enregistrez les ventes immédiates et mettez à jour le stock.'
                    }}
                </p>
            </div>
            <Link
                :href="`/stores/${store.id}`"
                class="text-sm font-medium text-primary hover:underline"
                >Retour au tableau de bord</Link
            >
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_420px]">
            <div class="flex flex-col gap-6">
                <section
                    v-if="section === 'orders'"
                    id="orders"
                    class="rounded-xl border bg-card"
                >
                    <div
                        class="flex items-center justify-between border-b px-5 py-4"
                    >
                        <h2 class="font-semibold">Commandes à régler</h2>
                        <span class="text-sm text-muted-foreground"
                            >{{ openOrders.length }} en cours</span
                        >
                    </div>
                    <div v-if="openOrders.length" class="divide-y">
                        <article
                            v-for="order in openOrders"
                            :key="order.id"
                            class="flex flex-wrap items-center justify-between gap-4 px-5 py-4"
                        >
                            <div>
                                <p class="font-medium">
                                    {{ order.order_number }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ order.customer?.name }} · versé
                                    {{
                                        currencyFormatter.format(netPaid(order))
                                    }}
                                    sur
                                    {{
                                        currencyFormatter.format(
                                            Number(order.total),
                                        )
                                    }}
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{
                                        order.fulfillment_method === 'delivery'
                                            ? 'Livraison'
                                            : 'Retrait'
                                    }}
                                    ·
                                    {{
                                        fulfillmentLabel(
                                            order.fulfillment_status,
                                        )
                                    }}
                                </p>
                                <p
                                    v-for="item in order.items"
                                    :key="item.id"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{ item.product_name }} ·
                                    {{ item.variant_name }} ×
                                    {{ item.quantity }}
                                </p>
                                <p
                                    class="mt-1 text-sm font-medium text-amber-700"
                                >
                                    Solde :
                                    {{
                                        currencyFormatter.format(
                                            Math.max(0, balance(order)),
                                        )
                                    }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Link
                                    :href="`/stores/${store.id}/orders/${order.id}`"
                                    class="rounded-lg border px-3 py-2 text-sm font-medium transition hover:bg-muted"
                                >
                                    Détails
                                </Link>
                                <button
                                    type="button"
                                    class="rounded-lg bg-primary px-3 py-2 text-sm font-medium text-primary-foreground"
                                    @click="startPayment(order)"
                                >
                                    Ajouter un paiement
                                </button>
                            </div>
                        </article>
                    </div>
                    <p v-else class="px-5 py-8 text-sm text-muted-foreground">
                        Aucune commande en attente de règlement.
                    </p>
                </section>

                <section class="rounded-xl border bg-card">
                    <div
                        class="flex items-center justify-between border-b px-5 py-4"
                    >
                        <h2 class="font-semibold">
                            {{
                                section === 'orders'
                                    ? 'Historique des commandes'
                                    : 'Ventes récentes'
                            }}
                        </h2>
                        <span class="text-sm text-muted-foreground"
                            >{{ history.length }} élément(s)</span
                        >
                    </div>

                    <div v-if="history.length" class="divide-y">
                        <article
                            v-for="sale in history"
                            :key="sale.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
                        >
                            <div>
                                <p class="font-medium">
                                    {{ sale.order_number }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{
                                        sale.customer?.name || 'Client comptoir'
                                    }}
                                    ·
                                    {{
                                        new Date(sale.sold_at).toLocaleString(
                                            'fr-FR',
                                        )
                                    }}
                                </p>
                                <p
                                    v-if="section === 'orders'"
                                    class="mt-1 text-sm"
                                    :class="
                                        sale.status === 'cancelled'
                                            ? 'text-red-700'
                                            : 'text-emerald-700'
                                    "
                                >
                                    {{
                                        sale.status === 'cancelled'
                                            ? 'Commande annulée'
                                            : 'Commande réglée'
                                    }}
                                </p>
                                <p
                                    v-if="section === 'orders'"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{
                                        sale.fulfillment_method === 'delivery'
                                            ? 'Livraison'
                                            : 'Retrait'
                                    }}
                                    ·
                                    {{
                                        fulfillmentLabel(
                                            sale.fulfillment_status,
                                        )
                                    }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <p class="font-semibold">
                                    {{
                                        currencyFormatter.format(
                                            Number(sale.total),
                                        )
                                    }}
                                </p>
                                <Link
                                    :href="`/stores/${store.id}/${section === 'orders' ? 'orders' : 'sales'}/${sale.id}`"
                                    class="rounded-lg border px-3 py-2 text-sm font-medium transition hover:bg-muted"
                                >
                                    Détails
                                </Link>
                            </div>
                        </article>
                    </div>
                    <div v-else class="px-5 py-12 text-center">
                        <p class="font-medium">
                            {{
                                section === 'orders'
                                    ? 'Aucune commande terminée'
                                    : 'Aucune vente enregistrée'
                            }}
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                section === 'orders'
                                    ? 'Les commandes terminées et annulées apparaîtront ici.'
                                    : 'Les ventes confirmées apparaîtront ici.'
                            }}
                        </p>
                    </div>
                </section>
            </div>

            <section class="rounded-xl border bg-card p-5">
                <h2 class="font-semibold">
                    {{
                        section === 'orders'
                            ? 'Créer une commande'
                            : 'Enregistrer une vente'
                    }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        section === 'orders'
                            ? 'Le stock sera réservé dès la création. Le client pourra régler le solde plus tard.'
                            : store.prices_include_tax
                              ? 'Les prix affichés incluent les taxes.'
                              : 'Les taxes configurées seront ajoutées au prix.'
                    }}
                </p>

                <form class="mt-5 grid gap-4" @submit.prevent="submitSale">
                    <p
                        v-if="
                            form.errors[
                                'subscription' as keyof typeof form.errors
                            ]
                        "
                        class="rounded-lg bg-amber-500/10 p-3 text-sm text-amber-800"
                    >
                        {{
                            form.errors[
                                'subscription' as keyof typeof form.errors
                            ]
                        }}
                        <Link
                            :href="`/stores/${store.id}/subscription`"
                            class="ml-1 font-semibold underline"
                        >
                            Voir l’abonnement
                        </Link>
                    </p>
                    <div>
                        <label
                            for="sale-customer-mode"
                            class="mb-1.5 block text-sm font-medium"
                            >Client</label
                        >
                        <select
                            id="sale-customer-mode"
                            v-model="form.customer_mode"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        >
                            <option v-if="section === 'sales'" value="walk_in">
                                Client comptoir (sans fiche)
                            </option>
                            <option value="existing">
                                Client déjà enregistré
                            </option>
                            <option value="new">Créer un nouveau client</option>
                        </select>
                        <p
                            v-if="form.errors.customer_mode"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.customer_mode }}
                        </p>
                    </div>

                    <div v-if="form.customer_mode === 'existing'">
                        <label
                            for="sale-customer"
                            class="mb-1.5 block text-sm font-medium"
                            >Choisir le client</label
                        >
                        <select
                            id="sale-customer"
                            v-model="form.customer_id"
                            required
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        >
                            <option :value="null" disabled>
                                Sélectionner un client
                            </option>
                            <option
                                v-for="customer in customers"
                                :key="customer.id"
                                :value="customer.id"
                            >
                                {{ customer.name }}
                            </option>
                        </select>
                        <p
                            v-if="form.errors.customer_id"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.customer_id }}
                        </p>
                        <p
                            v-if="customers.length === 0"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            Aucun client enregistré. Choisissez « Créer un
                            nouveau client ».
                        </p>
                    </div>

                    <div
                        v-if="form.customer_mode === 'new'"
                        class="grid gap-3 rounded-lg border p-3"
                    >
                        <p class="text-sm font-medium">Nouveau client</p>
                        <div>
                            <label
                                for="new-customer-name"
                                class="mb-1.5 block text-sm font-medium"
                                >Nom</label
                            >
                            <input
                                id="new-customer-name"
                                v-model="form.new_customer.name"
                                required
                                maxlength="255"
                                autocomplete="name"
                                class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <p
                                v-if="form.errors['new_customer.name']"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors['new_customer.name'] }}
                            </p>
                        </div>
                        <div>
                            <label
                                for="new-customer-email"
                                class="mb-1.5 block text-sm font-medium"
                                >Courriel (facultatif)</label
                            >
                            <input
                                id="new-customer-email"
                                v-model="form.new_customer.email"
                                type="email"
                                maxlength="255"
                                autocomplete="email"
                                class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <p
                                v-if="form.errors['new_customer.email']"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors['new_customer.email'] }}
                            </p>
                        </div>
                        <div>
                            <label
                                for="new-customer-phone"
                                class="mb-1.5 block text-sm font-medium"
                                >Téléphone (facultatif)</label
                            >
                            <input
                                id="new-customer-phone"
                                v-model="form.new_customer.phone"
                                type="tel"
                                maxlength="40"
                                autocomplete="tel"
                                class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <p
                                v-if="form.errors['new_customer.phone']"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors['new_customer.phone'] }}
                            </p>
                        </div>
                    </div>

                    <div v-if="section === 'orders'" class="grid gap-3">
                        <div>
                            <label
                                for="order-fulfillment-method"
                                class="mb-1.5 block text-sm font-medium"
                            >
                                Mode d’exécution
                            </label>
                            <select
                                id="order-fulfillment-method"
                                v-model="form.fulfillment_method"
                                class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                            >
                                <option value="pickup">
                                    Retrait en boutique
                                </option>
                                <option value="delivery">Livraison</option>
                            </select>
                            <p
                                v-if="form.errors.fulfillment_method"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors.fulfillment_method }}
                            </p>
                        </div>
                        <div>
                            <label
                                for="order-fulfillment-details"
                                class="mb-1.5 block text-sm font-medium"
                            >
                                {{
                                    form.fulfillment_method === 'delivery'
                                        ? 'Adresse ou instructions de livraison'
                                        : 'Instructions de retrait'
                                }}
                                (facultatif)
                            </label>
                            <textarea
                                id="order-fulfillment-details"
                                v-model="form.fulfillment_details"
                                rows="2"
                                maxlength="1000"
                                class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                            ></textarea>
                            <p
                                v-if="form.errors.fulfillment_details"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors.fulfillment_details }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-for="(item, index) in form.items"
                        :key="index"
                        class="rounded-lg border p-3"
                    >
                        <div class="mb-3 flex items-center justify-between">
                            <p class="text-sm font-medium">
                                Article {{ index + 1 }}
                            </p>
                            <button
                                v-if="form.items.length > 1"
                                type="button"
                                class="text-xs text-muted-foreground hover:text-destructive"
                                @click="removeItem(index)"
                            >
                                Retirer
                            </button>
                        </div>
                        <div
                            class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_100px]"
                        >
                            <select
                                v-model.number="item.product_variant_id"
                                required
                                class="min-w-0 rounded-lg border bg-background px-3 py-2 text-xs"
                            >
                                <option :value="null" disabled>
                                    Choisir un produit
                                </option>
                                <option
                                    v-for="variant in variants"
                                    :key="variant.id"
                                    :value="variant.id"
                                    :disabled="
                                        Number(variant.stock_quantity) <= 0 ||
                                        variant.price === null
                                    "
                                >
                                    {{ variantDescription(variant) }}
                                </option>
                            </select>
                            <input
                                v-model.number="item.quantity"
                                type="number"
                                min="0.001"
                                step="0.001"
                                required
                                aria-label="Quantité"
                                class="rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                        </div>
                        <p
                            v-if="
                                form.errors[`items.${index}.product_variant_id`]
                            "
                            class="mt-1 text-xs text-destructive"
                        >
                            {{
                                form.errors[`items.${index}.product_variant_id`]
                            }}
                        </p>
                        <p
                            v-if="form.errors[`items.${index}.quantity`]"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors[`items.${index}.quantity`] }}
                        </p>
                    </div>
                    <p
                        v-if="form.errors.items"
                        class="text-sm text-destructive"
                    >
                        {{ form.errors.items }}
                    </p>

                    <button
                        type="button"
                        class="rounded-lg border px-3 py-2 text-sm font-medium transition hover:bg-muted"
                        @click="addItem"
                    >
                        Ajouter une ligne
                    </button>

                    <div>
                        <label
                            for="payment-method"
                            class="mb-1.5 block text-sm font-medium"
                            >{{
                                section === 'orders'
                                    ? 'Mode de paiement de l’acompte'
                                    : 'Mode de paiement'
                            }}</label
                        >
                        <select
                            id="payment-method"
                            v-model="form.payment_method"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        >
                            <option value="cash">Espèces</option>
                            <option value="card">Carte</option>
                            <option value="bank_transfer">
                                Virement bancaire
                            </option>
                            <option value="mobile_money">
                                Paiement mobile
                            </option>
                            <option value="other">Autre</option>
                        </select>
                    </div>
                    <div v-if="section === 'orders'">
                        <label
                            for="initial-payment-amount"
                            class="mb-1.5 block text-sm font-medium"
                            >Acompte versé ({{ store.currency }})</label
                        >
                        <input
                            id="initial-payment-amount"
                            v-model.number="form.initial_payment_amount"
                            type="number"
                            min="0"
                            :max="estimatedTotal"
                            step="0.01"
                            required
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="form.errors.initial_payment_amount"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.initial_payment_amount }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Solde estimé à régler plus tard :
                            {{ currencyFormatter.format(estimatedBalance) }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="sale-notes"
                            class="mb-1.5 block text-sm font-medium"
                            >Note (facultative)</label
                        >
                        <textarea
                            id="sale-notes"
                            v-model="form.notes"
                            rows="2"
                            maxlength="5000"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        ></textarea>
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg bg-muted/50 px-3 py-3"
                    >
                        <span class="text-sm font-medium">Total estimé</span>
                        <span class="text-lg font-semibold">{{
                            currencyFormatter.format(estimatedTotal)
                        }}</span>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing || variants.length === 0"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {{
                            form.processing
                                ? 'Enregistrement…'
                                : section === 'orders'
                                  ? 'Créer la commande'
                                  : 'Confirmer la vente'
                        }}
                    </button>
                    <p
                        v-if="!variants.length"
                        class="text-xs text-muted-foreground"
                    >
                        Ajoutez des produits avec prix et stock avant
                        d’enregistrer une vente.
                    </p>
                </form>
            </section>
        </div>

        <div
            v-if="selectedOrder"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            @click.self="selectedOrder = null"
        >
            <section
                class="w-full max-w-md rounded-xl border bg-background p-6 shadow-xl"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold">
                            Ajouter un paiement
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Commande {{ selectedOrder.order_number }} · reste à
                            payer
                            {{ currencyFormatter.format(remainingBalance) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="text-sm text-muted-foreground hover:text-foreground"
                        aria-label="Fermer"
                        @click="selectedOrder = null"
                    >
                        ✕
                    </button>
                </div>
                <form class="mt-5 grid gap-4" @submit.prevent="submitPayment">
                    <div>
                        <label
                            for="order-payment-amount"
                            class="mb-1.5 block text-sm font-medium"
                            >Montant reçu ({{ store.currency }})</label
                        >
                        <input
                            id="order-payment-amount"
                            v-model.number="paymentForm.amount"
                            type="number"
                            min="0.01"
                            :max="remainingBalance"
                            step="0.01"
                            required
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="paymentForm.errors.amount"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ paymentForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="order-payment-method"
                            class="mb-1.5 block text-sm font-medium"
                            >Mode de paiement</label
                        >
                        <select
                            id="order-payment-method"
                            v-model="paymentForm.method"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        >
                            <option value="cash">Espèces</option>
                            <option value="card">Carte</option>
                            <option value="bank_transfer">
                                Virement bancaire
                            </option>
                            <option value="mobile_money">
                                Paiement mobile
                            </option>
                            <option value="other">Autre</option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        :disabled="paymentForm.processing"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                    >
                        {{
                            paymentForm.processing
                                ? 'Enregistrement…'
                                : 'Enregistrer le paiement'
                        }}
                    </button>
                </form>
            </section>
        </div>
    </div>
</template>
