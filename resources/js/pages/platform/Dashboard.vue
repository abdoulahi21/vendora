<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    ClipboardList,
    Package,
    Store,
    UsersRound,
} from '@lucide/vue';
import { computed, type Component } from 'vue';

type StoreSummary = {
    id: number;
    name: string;
    currency: string;
    users_count: number;
    products_count: number;
    plan_name: string | null;
    subscription_status: string | null;
    created_at: string | null;
};

type UserSummary = {
    id: number;
    name: string;
    email: string;
    stores_count: number;
    is_verified: boolean;
    created_at: string | null;
};

const props = defineProps<{
    stats: {
        stores: number;
        users: number;
        active_subscriptions: number;
        unassigned_stores: number;
        completed_sales: number;
        pending_orders: number;
    };
    stores: StoreSummary[];
    users: UserSummary[];
}>();

const statCards = computed<
    Array<{
        label: string;
        value: number;
        note: string;
        icon: Component;
        style: string;
    }>
>(() => [
    {
        label: 'Boutiques',
        value: props.stats.stores,
        note: 'Espaces enregistrés sur Vendora',
        icon: Store,
        style: 'bg-emerald-500/10 text-emerald-700',
    },
    {
        label: 'Comptes utilisateurs',
        value: props.stats.users,
        note: 'Comptes inscrits',
        icon: UsersRound,
        style: 'bg-sky-500/10 text-sky-700',
    },
    {
        label: 'Abonnements actifs',
        value: props.stats.active_subscriptions,
        note: 'Forfaits actifs ou en essai non expirés',
        icon: ClipboardList,
        style: 'bg-violet-500/10 text-violet-700',
    },
    {
        label: 'Sans forfait',
        value: props.stats.unassigned_stores,
        note: 'Boutiques à prendre en charge',
        icon: Package,
        style: 'bg-amber-500/10 text-amber-700',
    },
]);

const statusLabels: Record<string, string> = {
    trial: 'Essai',
    active: 'Actif',
    past_due: 'En retard',
    paused: 'Suspendu',
    cancelled: 'Résilié',
};

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Administration plateforme', href: '#' }],
    },
});
</script>

<template>
    <Head title="Administration plateforme — Vendora" />

    <main class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="relative isolate overflow-hidden rounded-2xl bg-gradient-to-br from-slate-950 via-emerald-950 to-teal-900 p-6 text-white shadow-lg sm:p-8"
        >
            <div
                aria-hidden="true"
                class="absolute -top-32 -right-20 size-80 rounded-full bg-emerald-400/10 blur-3xl"
            ></div>
            <div
                class="relative flex flex-col justify-between gap-5 sm:flex-row sm:items-end"
            >
                <div>
                    <p
                        class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-medium tracking-wide text-emerald-100"
                    >
                        ADMINISTRATION VENDORA
                    </p>
                    <h1 class="mt-3 text-3xl font-semibold tracking-tight">
                        Vue d’ensemble de la plateforme
                    </h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-white/70">
                        Suivez les boutiques et les comptes, puis gérez les
                        forfaits et abonnements manuels.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link
                        href="/platform/subscriptions"
                        class="inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-emerald-950 transition hover:bg-emerald-50"
                    >
                        Gérer les abonnements
                        <ArrowUpRight class="size-4" />
                    </Link>
                    <Link
                        href="/platform/users"
                        class="inline-flex items-center gap-2 rounded-lg border border-white/20 bg-white/10 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/15"
                    >
                        Utilisateurs
                        <UsersRound class="size-4" />
                    </Link>
                </div>
            </div>
        </header>

        <section
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
            aria-label="Indicateurs de la plateforme"
        >
            <article
                v-for="card in statCards"
                :key="card.label"
                class="rounded-xl border bg-card p-5"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-muted-foreground">
                            {{ card.label }}
                        </p>
                        <p class="mt-2 text-3xl font-semibold tracking-tight">
                            {{ card.value }}
                        </p>
                    </div>
                    <span
                        class="grid size-10 place-items-center rounded-xl"
                        :class="card.style"
                    >
                        <component :is="card.icon" class="size-5" />
                    </span>
                </div>
                <p class="mt-3 text-xs text-muted-foreground">
                    {{ card.note }}
                </p>
            </article>
        </section>

        <section class="grid items-start gap-6 xl:grid-cols-2">
            <div class="overflow-hidden rounded-xl border bg-card">
                <div
                    class="flex items-center justify-between gap-3 border-b px-5 py-4"
                >
                    <div>
                        <h2 class="font-semibold">Dernières boutiques</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Ventes finalisées :
                            {{ stats.completed_sales }} · Commandes en cours :
                            {{ stats.pending_orders }}
                        </p>
                    </div>
                    <Link
                        href="/platform/subscriptions"
                        class="shrink-0 text-sm font-medium text-primary hover:underline"
                    >
                        Toutes
                    </Link>
                </div>
                <div v-if="stores.length" class="divide-y">
                    <Link
                        v-for="shop in stores"
                        :key="shop.id"
                        :href="`/platform/subscriptions#store-${shop.id}`"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 transition hover:bg-muted/40"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium">
                                {{ shop.name }}
                            </span>
                            <span
                                class="mt-1 block text-xs text-muted-foreground"
                            >
                                {{ shop.users_count }} membre(s) ·
                                {{ shop.products_count }} produit(s) ·
                                {{ shop.currency }}
                            </span>
                        </span>
                        <span class="text-right">
                            <span class="block text-sm font-medium">
                                {{ shop.plan_name ?? 'Sans forfait' }}
                            </span>
                            <span
                                class="mt-1 block text-xs text-muted-foreground"
                            >
                                {{
                                    shop.subscription_status
                                        ? (statusLabels[
                                              shop.subscription_status
                                          ] ?? shop.subscription_status)
                                        : 'À attribuer'
                                }}
                            </span>
                        </span>
                    </Link>
                </div>
                <p v-else class="px-5 py-8 text-sm text-muted-foreground">
                    Aucune boutique n’a encore été créée.
                </p>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card">
                <div
                    class="flex items-center justify-between gap-3 border-b px-5 py-4"
                >
                    <div>
                        <h2 class="font-semibold">Derniers comptes</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Nouveaux utilisateurs de Vendora.
                        </p>
                    </div>
                    <Link
                        href="/platform/users"
                        class="shrink-0 text-sm font-medium text-primary hover:underline"
                    >
                        Tous les comptes
                    </Link>
                </div>
                <div v-if="users.length" class="divide-y">
                    <Link
                        v-for="user in users"
                        :key="user.id"
                        :href="`/platform/users?search=${encodeURIComponent(user.email)}`"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 transition hover:bg-muted/40"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium">
                                {{ user.name }}
                            </span>
                            <span
                                class="mt-1 block truncate text-xs text-muted-foreground"
                            >
                                {{ user.email }}
                            </span>
                        </span>
                        <span class="text-right">
                            <span class="block text-sm">
                                {{ user.stores_count }} boutique(s)
                            </span>
                            <span
                                class="mt-1 block text-xs"
                                :class="
                                    user.is_verified
                                        ? 'text-emerald-700'
                                        : 'text-amber-700'
                                "
                            >
                                {{
                                    user.is_verified
                                        ? 'Adresse vérifiée'
                                        : 'À vérifier'
                                }}
                            </span>
                        </span>
                    </Link>
                </div>
                <p v-else class="px-5 py-8 text-sm text-muted-foreground">
                    Aucun compte utilisateur n’a encore été créé.
                </p>
            </div>
        </section>
    </main>
</template>
