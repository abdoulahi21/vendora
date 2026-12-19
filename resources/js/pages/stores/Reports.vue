<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { dashboard } from '@/routes';

type Transaction = {
    id: number;
    order_number: string;
    type: 'sale' | 'order';
    status: string;
    total: string | number;
    paid_amount: string | number | null;
    refunded_amount: string | number | null;
    returned_amount: string | number | null;
    sold_at: string;
    customer: { name: string } | null;
};

type InventoryItem = {
    id: number;
    name: string;
    sku: string | null;
    stock_quantity: string | number;
    reorder_level: string | number;
    price: string | number | null;
    product: { name: string };
};

const props = defineProps<{
    store: {
        id: number;
        name: string;
        currency: string;
    };
    filters: {
        from: string;
        to: string;
    };
    summary: {
        transactions: number;
        net_sales: string | number;
        net_collected: string | number;
        outstanding: string | number;
        refund_due: string | number;
        inventory_value: string | number;
        low_stock: number;
    };
    transactions: Transaction[];
    inventory: InventoryItem[];
    transaction_export_url: string;
    inventory_export_url: string;
}>();

const filterForm = useForm({
    from: props.filters.from,
    to: props.filters.to,
});

const currencyFormatter = new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: props.store.currency,
});

const metrics = computed(() => [
    {
        title: 'Ventes nettes',
        value: props.summary.net_sales,
        description: `${props.summary.transactions} vente(s) et commande(s) sur la période`,
    },
    {
        title: 'Encaissé net',
        value: props.summary.net_collected,
        description: 'Paiements moins remboursements',
    },
    {
        title: 'Soldes à recevoir',
        value: props.summary.outstanding,
        description: 'Après prise en compte des retours',
    },
    {
        title: 'À rembourser',
        value: props.summary.refund_due,
        description: 'Crédit dû aux clients après retours',
    },
    {
        title: 'Valeur du stock',
        value: props.summary.inventory_value,
        description: `${props.summary.low_stock} référence(s) sous le seuil`,
    },
]);

function formatCurrency(value: string | number): string {
    return currencyFormatter.format(Number(value));
}

function formatDate(value: string): string {
    return new Date(value).toLocaleDateString('fr-FR');
}

function balance(transaction: Transaction): number {
    return Math.max(
        0,
        Number(transaction.total) -
            Number(transaction.returned_amount ?? 0) -
            Number(transaction.paid_amount ?? 0) +
            Number(transaction.refunded_amount ?? 0),
    );
}

function refundDue(transaction: Transaction): number {
    return Math.max(
        0,
        Number(transaction.paid_amount ?? 0) -
            Number(transaction.refunded_amount ?? 0) -
            Number(transaction.total) +
            Number(transaction.returned_amount ?? 0),
    );
}

function submitFilters() {
    filterForm.get(`/stores/${props.store.id}/reports`, {
        preserveScroll: true,
    });
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Rapports', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Rapports — ${store.name}`" />

    <main class="flex flex-1 flex-col gap-6 p-4 md:p-6">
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
                <h1 class="mt-2 text-2xl font-semibold tracking-tight">
                    Rapports d’activité
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Consultez les ventes, paiements, soldes et niveaux de stock.
                </p>
            </div>
            <Link
                :href="`/stores/${store.id}`"
                class="text-sm font-medium text-primary hover:underline"
            >
                Retour au tableau de bord
            </Link>
        </header>

        <section class="rounded-xl border bg-card p-5">
            <form
                class="flex flex-col gap-3 sm:flex-row sm:items-end"
                @submit.prevent="submitFilters"
            >
                <label class="grid gap-1 text-sm font-medium">
                    Du
                    <input
                        v-model="filterForm.from"
                        type="date"
                        required
                        class="rounded-lg border bg-background px-3 py-2"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Au
                    <input
                        v-model="filterForm.to"
                        type="date"
                        required
                        class="rounded-lg border bg-background px-3 py-2"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="filterForm.processing"
                    class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                >
                    Appliquer
                </button>
                <p
                    v-if="filterForm.errors.to"
                    class="text-sm text-destructive sm:self-center"
                >
                    {{ filterForm.errors.to }}
                </p>
            </form>
        </section>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <article
                v-for="metric in metrics"
                :key="metric.title"
                class="rounded-xl border bg-card p-5"
            >
                <p class="text-sm font-medium text-muted-foreground">
                    {{ metric.title }}
                </p>
                <p class="mt-2 text-2xl font-semibold">
                    {{ formatCurrency(metric.value) }}
                </p>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{ metric.description }}
                </p>
            </article>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div
                class="flex flex-col justify-between gap-3 border-b px-5 py-4 sm:flex-row sm:items-center"
            >
                <div>
                    <h2 class="font-semibold">Ventes et commandes</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Les 100 opérations les plus récentes de la période.
                    </p>
                </div>
                <a
                    :href="transaction_export_url"
                    class="inline-flex w-fit items-center rounded-lg border px-3 py-2 text-sm font-medium transition hover:bg-muted"
                >
                    Exporter les transactions CSV
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 font-medium">Référence</th>
                            <th class="px-5 py-3 font-medium">Client</th>
                            <th class="px-5 py-3 font-medium">Date</th>
                            <th class="px-5 py-3 font-medium">Type / état</th>
                            <th class="px-5 py-3 text-right font-medium">
                                Total
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                Solde
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                À rembourser
                            </th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="transaction in transactions"
                            :key="transaction.id"
                        >
                            <td class="px-5 py-3 font-medium">
                                {{ transaction.order_number }}
                            </td>
                            <td class="px-5 py-3">
                                {{
                                    transaction.customer?.name ??
                                    'Client comptoir'
                                }}
                            </td>
                            <td class="px-5 py-3">
                                {{ formatDate(transaction.sold_at) }}
                            </td>
                            <td class="px-5 py-3">
                                {{
                                    transaction.type === 'order'
                                        ? 'Commande'
                                        : 'Vente'
                                }}
                                ·
                                {{
                                    transaction.status === 'cancelled'
                                        ? 'Annulée'
                                        : transaction.status === 'pending'
                                          ? 'En attente'
                                          : 'Terminée'
                                }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                {{ formatCurrency(transaction.total) }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                {{ formatCurrency(balance(transaction)) }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                {{ formatCurrency(refundDue(transaction)) }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                <Link
                                    :href="`/stores/${store.id}/${transaction.type === 'order' ? 'orders' : 'sales'}/${transaction.id}`"
                                    class="font-medium text-primary hover:underline"
                                >
                                    Détail
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="transactions.length === 0">
                            <td
                                colspan="8"
                                class="px-5 py-10 text-center text-muted-foreground"
                            >
                                Aucune opération pour cette période.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div
                class="flex flex-col justify-between gap-3 border-b px-5 py-4 sm:flex-row sm:items-center"
            >
                <div>
                    <h2 class="font-semibold">État du stock</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Valorisation calculée au prix de vente connu.
                    </p>
                </div>
                <a
                    :href="inventory_export_url"
                    class="inline-flex w-fit items-center rounded-lg border px-3 py-2 text-sm font-medium transition hover:bg-muted"
                >
                    Exporter le stock CSV
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[620px] text-left text-sm">
                    <thead class="bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 font-medium">Produit</th>
                            <th class="px-5 py-3 font-medium">
                                Variante / SKU
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                Stock
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                Seuil
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                Prix
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="item in inventory" :key="item.id">
                            <td class="px-5 py-3 font-medium">
                                {{ item.product.name }}
                            </td>
                            <td class="px-5 py-3 text-muted-foreground">
                                {{ item.name }}
                                <span v-if="item.sku"> · {{ item.sku }}</span>
                            </td>
                            <td
                                class="px-5 py-3 text-right"
                                :class="
                                    Number(item.reorder_level) > 0 &&
                                    Number(item.stock_quantity) <=
                                        Number(item.reorder_level)
                                        ? 'font-semibold text-amber-700'
                                        : ''
                                "
                            >
                                {{ item.stock_quantity }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                {{ item.reorder_level }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                {{
                                    item.price === null
                                        ? '—'
                                        : formatCurrency(item.price)
                                }}
                            </td>
                        </tr>
                        <tr v-if="inventory.length === 0">
                            <td
                                colspan="5"
                                class="px-5 py-10 text-center text-muted-foreground"
                            >
                                Aucun produit dans le stock.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="border-t px-5 py-3 text-xs text-muted-foreground">
                L’export CSV contient toutes les références; cette page affiche
                les 100 premières.
            </p>
        </section>
    </main>
</template>
