<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { dashboard } from '@/routes';

const props = defineProps<{
    store: { id: number; name: string };
    subscription: {
        status: string;
        starts_at: string | null;
        ends_at: string | null;
        manual_payment_reference: string | null;
        is_usable: boolean;
        plan: {
            name: string;
            description: string | null;
            monthly_price: string | number;
            currency: string;
            product_limit: number | null;
            member_limit: number | null;
        };
    } | null;
    usage: {
        products: number;
        members: number;
    };
}>();

const statusLabels: Record<string, string> = {
    trial: 'Période d’essai',
    active: 'Actif',
    past_due: 'Paiement en retard',
    paused: 'Suspendu',
    cancelled: 'Résilié',
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Abonnement', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Abonnement — ${store.name}`" />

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
                    Abonnement Vendora
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Les abonnements sont gérés manuellement par Vendora. Aucun
                    paiement en ligne n’est effectué depuis cette page.
                </p>
            </div>
        </header>

        <section
            v-if="subscription"
            class="w-full max-w-2xl rounded-xl border bg-card p-5 md:p-7"
        >
            <div
                class="flex flex-wrap items-start justify-between gap-4 border-b pb-5"
            >
                <div>
                    <p class="text-sm text-muted-foreground">
                        Forfait attribué
                    </p>
                    <h2 class="mt-1 text-xl font-semibold">
                        {{ subscription.plan.name }}
                    </h2>
                    <p
                        v-if="subscription.plan.description"
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        {{ subscription.plan.description }}
                    </p>
                </div>
                <span
                    class="rounded-full px-3 py-1 text-xs font-medium"
                    :class="
                        subscription.is_usable
                            ? 'bg-emerald-500/10 text-emerald-700'
                            : 'bg-amber-500/10 text-amber-700'
                    "
                >
                    {{
                        statusLabels[subscription.status] ?? subscription.status
                    }}
                </span>
            </div>

            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">
                        Tarif mensuel indicatif
                    </dt>
                    <dd class="mt-1 font-medium">
                        {{ subscription.plan.monthly_price }}
                        {{ subscription.plan.currency }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Période</dt>
                    <dd class="mt-1 font-medium">
                        {{
                            subscription.starts_at ??
                            'À compter de l’activation'
                        }}
                        →
                        {{ subscription.ends_at ?? 'Sans date de fin' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Produits</dt>
                    <dd class="mt-1 font-medium">
                        {{ usage.products }}
                        /
                        {{ subscription.plan.product_limit ?? 'Illimité' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Membres</dt>
                    <dd class="mt-1 font-medium">
                        {{ usage.members }}
                        /
                        {{ subscription.plan.member_limit ?? 'Illimité' }}
                    </dd>
                </div>
                <div
                    v-if="subscription.manual_payment_reference"
                    class="sm:col-span-2"
                >
                    <dt class="text-muted-foreground">
                        Référence de paiement manuel
                    </dt>
                    <dd class="mt-1 font-medium">
                        {{ subscription.manual_payment_reference }}
                    </dd>
                </div>
            </dl>

            <p
                v-if="!subscription.is_usable"
                class="mt-5 rounded-lg bg-amber-500/10 p-3 text-sm text-amber-800"
            >
                Les nouvelles ventes et créations de produits ou de membres sont
                suspendues. Contactez Vendora pour mettre à jour votre
                abonnement.
            </p>
        </section>

        <section
            v-else
            class="w-full max-w-2xl rounded-xl border border-dashed bg-card p-6"
        >
            <h2 class="font-semibold">Aucun forfait attribué</h2>
            <p class="mt-2 text-sm leading-6 text-muted-foreground">
                Votre boutique reste accessible. Contactez l’équipe Vendora pour
                définir un forfait et ses modalités de paiement manuel.
            </p>
        </section>
    </main>
</template>
