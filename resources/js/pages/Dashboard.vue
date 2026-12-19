<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    CircleDollarSign,
    ClipboardList,
    Package,
    ReceiptText,
    Sparkles,
    Store as StoreIcon,
    UsersRound,
} from '@lucide/vue';
import { computed, type Component } from 'vue';
import { dashboard } from '@/routes';

type StoreSummary = {
    id: number;
    name: string;
    currency: string;
    logo_url: string | null;
};

type StoreOverview = StoreSummary & {
    can_manage: boolean;
    prices_include_tax: boolean;
};
type DashboardCard = {
    title: string;
    value: string | number;
    hint: string;
    href: string;
    icon: Component;
    iconStyle: string;
};
type QuickAction = {
    title: string;
    description: string;
    href: string;
    icon: Component;
    iconStyle: string;
};

const props = defineProps<{
    stores: StoreSummary[];
    store?: StoreOverview;
    can_manage_platform?: boolean;
    stats?: {
        products: number;
        customers: number;
        sales: number;
        pendingOrders: number;
        todayRevenue: number | string;
    };
}>();

const form = useForm({
    name: '',
    currency: 'EUR',
    timezone: 'UTC',
    default_tax_rate: 0,
    prices_include_tax: false,
    logo: null as File | null,
});

const storeLogoForm = useForm({ logo: null as File | null });

function setLogo(form: { logo: File | null }, event: Event) {
    const input = event.target as HTMLInputElement;
    form.logo = input.files?.[0] ?? null;
}

function updateLogo(event: Event) {
    setLogo(storeLogoForm, event);
}

function saveStoreLogo() {
    if (!props.store?.id || !storeLogoForm.logo) {
        return;
    }

    storeLogoForm.post(`/stores/${props.store.id}/logo`, {
        forceFormData: true,
        onSuccess: () => storeLogoForm.reset(),
    });
}

function removeStoreLogo() {
    if (props.store?.id) {
        router.delete(`/stores/${props.store.id}/logo`);
    }
}

const currencyFormatter = (value: number | string) =>
    new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: props.store?.currency ?? 'EUR',
    }).format(Number(value));

const metricCards = computed<DashboardCard[]>(() => {
    if (!props.store || !props.stats) {
        return [];
    }

    return [
        {
            title: 'Chiffre encaissé aujourd’hui',
            value: currencyFormatter(props.stats.todayRevenue),
            hint: 'Paiements reçus aujourd’hui',
            href: `/stores/${props.store.id}/sales`,
            icon: CircleDollarSign,
            iconStyle:
                'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        },
        {
            title: 'Ventes enregistrées',
            value: props.stats.sales,
            hint: 'Ventes finalisées',
            href: `/stores/${props.store.id}/sales`,
            icon: ReceiptText,
            iconStyle: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
        },
        {
            title: 'Produits au catalogue',
            value: props.stats.products,
            hint: 'Références disponibles',
            href: `/stores/${props.store.id}/products`,
            icon: Package,
            iconStyle: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
        },
        {
            title: 'Clients enregistrés',
            value: props.stats.customers,
            hint: 'Votre fichier client',
            href: `/stores/${props.store.id}/customers`,
            icon: UsersRound,
            iconStyle: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
        },
        {
            title: 'Commandes à régler',
            value: props.stats.pendingOrders,
            hint: props.stats.pendingOrders
                ? 'Des soldes restent à encaisser'
                : 'Tout est à jour',
            href: `/stores/${props.store.id}/orders`,
            icon: ClipboardList,
            iconStyle: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
        },
    ];
});

const quickActions = computed<QuickAction[]>(() => {
    if (!props.store) {
        return [];
    }

    const actions: QuickAction[] = [
        {
            title: 'Enregistrer une vente',
            description: 'Saisir des articles et encaisser un paiement.',
            href: `/stores/${props.store.id}/sales`,
            icon: ReceiptText,
            iconStyle:
                'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        },
        {
            title: 'Créer une commande',
            description: 'Réserver des articles et suivre un acompte.',
            href: `/stores/${props.store.id}/orders`,
            icon: ClipboardList,
            iconStyle: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
        },
        {
            title: 'Ajouter un produit',
            description: 'Compléter le catalogue et les stocks.',
            href: `/stores/${props.store.id}/products`,
            icon: Package,
            iconStyle: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
        },
        {
            title: 'Voir les clients',
            description: 'Retrouver votre fichier client.',
            href: `/stores/${props.store.id}/customers`,
            icon: UsersRound,
            iconStyle: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
        },
        {
            title: 'Consulter les rapports',
            description: 'Suivre les ventes, encaissements et stocks.',
            href: `/stores/${props.store.id}/reports`,
            icon: CircleDollarSign,
            iconStyle:
                'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        },
    ];

    if (props.store.can_manage) {
        actions.push({
            title: 'Profil de facturation',
            description:
                'Configurer les informations visibles sur les factures.',
            href: `/stores/${props.store.id}/settings`,
            icon: StoreIcon,
            iconStyle: 'bg-slate-500/10 text-slate-700 dark:text-slate-300',
        });
    }

    actions.push({
        title: 'Mon abonnement',
        description: 'Consulter votre forfait, sa période et vos limites.',
        href: `/stores/${props.store.id}/subscription`,
        icon: CircleDollarSign,
        iconStyle: 'bg-teal-500/10 text-teal-700 dark:text-teal-300',
    });

    if (props.can_manage_platform) {
        actions.push({
            title: 'Administration plateforme',
            description:
                'Suivre les boutiques, utilisateurs et abonnements Vendora.',
            href: '/platform',
            icon: StoreIcon,
            iconStyle: 'bg-slate-500/10 text-slate-700 dark:text-slate-300',
        });
    }

    return actions;
});

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head :title="store ? `Vue d’ensemble — ${store.name}` : 'Mes boutiques'" />

    <main class="min-h-full flex-1 bg-muted/30">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-8 p-4 md:p-8">
            <template v-if="store && stats">
                <header
                    class="relative isolate overflow-hidden rounded-[2rem] bg-gradient-to-br from-slate-950 via-emerald-950 to-teal-900 p-6 text-white shadow-xl shadow-emerald-950/10 sm:p-8 lg:p-10"
                >
                    <div
                        aria-hidden="true"
                        class="absolute -top-32 -right-20 size-96 rounded-full bg-emerald-400/10 blur-3xl"
                    ></div>
                    <div
                        aria-hidden="true"
                        class="absolute -bottom-48 left-1/3 size-80 rounded-full bg-teal-300/10 blur-3xl"
                    ></div>

                    <div
                        class="relative flex flex-col justify-between gap-8 xl:flex-row xl:items-end"
                    >
                        <div class="flex items-start gap-4 sm:gap-6">
                            <img
                                v-if="store.logo_url"
                                :src="store.logo_url"
                                :alt="`Logo de ${store.name}`"
                                class="size-16 shrink-0 rounded-2xl border border-white/15 bg-white object-cover shadow-lg sm:size-20"
                            />
                            <div
                                v-else
                                class="grid size-16 shrink-0 place-items-center rounded-2xl border border-white/15 bg-white/10 text-emerald-100 shadow-lg sm:size-20"
                            >
                                <StoreIcon class="size-8 sm:size-9" />
                            </div>
                            <div class="min-w-0">
                                <p
                                    class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-medium tracking-wide text-emerald-100"
                                >
                                    <Sparkles class="size-3.5" />
                                    TABLEAU DE BORD
                                </p>
                                <h1
                                    class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl"
                                >
                                    {{ store.name }}
                                </h1>
                                <p
                                    class="mt-2 max-w-xl text-sm leading-6 text-emerald-50/75 sm:text-base"
                                >
                                    Retrouvez l’essentiel de votre activité et
                                    gérez votre boutique depuis un seul endroit.
                                </p>
                                <div class="mt-4 flex flex-wrap gap-2">
                                    <span
                                        class="rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-medium text-white/90"
                                        >{{ store.currency }}</span
                                    >
                                    <span
                                        class="rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-medium text-white/90"
                                    >
                                        {{
                                            store.prices_include_tax
                                                ? 'Prix taxes incluses'
                                                : 'Taxes ajoutées aux prix'
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-3">
                            <Link
                                :href="`/stores/${store.id}/sales`"
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-semibold text-emerald-950 shadow-lg shadow-black/10 transition hover:-translate-y-0.5 hover:bg-emerald-50"
                            >
                                <ReceiptText class="size-4" />
                                Enregistrer une vente
                            </Link>
                            <Link
                                :href="`/stores/${store.id}/products`"
                                class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 py-3 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-white/15"
                            >
                                <Package class="size-4" />
                                Gérer les produits
                            </Link>
                        </div>
                    </div>
                </header>

                <section>
                    <div
                        class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between"
                    >
                        <div>
                            <h2 class="text-lg font-semibold tracking-tight">
                                Votre activité en un regard
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                Les indicateurs clés de votre boutique.
                            </p>
                        </div>
                    </div>
                    <div
                        class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5"
                    >
                        <Link
                            v-for="metric in metricCards"
                            :key="metric.title"
                            :href="metric.href"
                            class="group rounded-2xl border border-border/70 bg-card p-5 shadow-sm transition duration-200 hover:-translate-y-1 hover:border-primary/25 hover:shadow-lg hover:shadow-slate-900/5"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div
                                    class="grid size-11 place-items-center rounded-xl"
                                    :class="metric.iconStyle"
                                >
                                    <component
                                        :is="metric.icon"
                                        class="size-5"
                                    />
                                </div>
                                <ArrowUpRight
                                    class="size-4 text-muted-foreground/50 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                                />
                            </div>
                            <p
                                class="mt-5 text-sm font-medium text-muted-foreground"
                            >
                                {{ metric.title }}
                            </p>
                            <p
                                class="mt-1 text-2xl font-semibold tracking-tight"
                            >
                                {{ metric.value }}
                            </p>
                            <p class="mt-2 text-xs text-muted-foreground">
                                {{ metric.hint }}
                            </p>
                        </Link>
                    </div>
                </section>

                <section
                    class="grid gap-6 2xl:grid-cols-[minmax(0,1.35fr)_minmax(360px,0.8fr)]"
                >
                    <div
                        class="rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6"
                    >
                        <div class="mb-5">
                            <p
                                class="text-xs font-semibold tracking-[0.16em] text-emerald-700 uppercase dark:text-emerald-300"
                            >
                                Raccourcis
                            </p>
                            <h2
                                class="mt-1 text-xl font-semibold tracking-tight"
                            >
                                Que souhaitez-vous faire ?
                            </h2>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <Link
                                v-for="action in quickActions"
                                :key="action.title"
                                :href="action.href"
                                class="group flex items-start gap-3 rounded-xl border border-border/70 p-4 transition hover:border-primary/30 hover:bg-muted/40"
                            >
                                <span
                                    class="grid size-10 shrink-0 place-items-center rounded-xl"
                                    :class="action.iconStyle"
                                >
                                    <component
                                        :is="action.icon"
                                        class="size-5"
                                    />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium">
                                        {{ action.title }}
                                    </span>
                                    <span
                                        class="mt-1 block text-sm leading-5 text-muted-foreground"
                                    >
                                        {{ action.description }}
                                    </span>
                                </span>
                                <ArrowUpRight
                                    class="mt-1 size-4 shrink-0 text-muted-foreground/50 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                                />
                            </Link>
                        </div>
                    </div>

                    <section
                        v-if="store.can_manage"
                        class="rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6"
                    >
                        <div class="flex items-start gap-4">
                            <div
                                class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-xl border border-border/70 bg-muted"
                            >
                                <img
                                    v-if="store.logo_url"
                                    :src="store.logo_url"
                                    :alt="`Logo de ${store.name}`"
                                    class="size-full object-cover"
                                />
                                <StoreIcon
                                    v-else
                                    class="size-5 text-muted-foreground"
                                />
                            </div>
                            <div>
                                <p
                                    class="text-xs font-semibold tracking-[0.16em] text-muted-foreground uppercase"
                                >
                                    Identité visuelle
                                </p>
                                <h2 class="mt-1 font-semibold">
                                    Logo de la boutique
                                </h2>
                                <p
                                    class="mt-1 text-sm leading-5 text-muted-foreground"
                                >
                                    JPG, PNG ou WebP · 5 Mo maximum.
                                </p>
                            </div>
                        </div>
                        <form
                            class="mt-5 grid gap-3"
                            @submit.prevent="saveStoreLogo"
                        >
                            <label for="store-logo" class="text-sm font-medium"
                                >Choisir une image</label
                            >
                            <input
                                id="store-logo"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="block w-full text-sm text-muted-foreground file:mr-3 file:rounded-lg file:border-0 file:bg-muted file:px-3 file:py-2 file:font-medium file:text-foreground"
                                @change="updateLogo"
                            />
                            <p
                                v-if="storeLogoForm.errors.logo"
                                class="text-xs text-destructive"
                            >
                                {{ storeLogoForm.errors.logo }}
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="submit"
                                    :disabled="
                                        storeLogoForm.processing ||
                                        !storeLogoForm.logo
                                    "
                                    class="inline-flex items-center justify-center rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    {{
                                        storeLogoForm.processing
                                            ? 'Envoi…'
                                            : 'Enregistrer le logo'
                                    }}
                                </button>
                                <button
                                    v-if="store.logo_url"
                                    type="button"
                                    class="rounded-lg px-4 py-2.5 text-sm font-medium text-destructive transition hover:bg-destructive/10"
                                    @click="removeStoreLogo"
                                >
                                    Supprimer
                                </button>
                            </div>
                        </form>
                    </section>
                </section>
            </template>

            <template v-else>
                <header
                    class="relative isolate overflow-hidden rounded-[2rem] bg-gradient-to-br from-slate-950 via-emerald-950 to-teal-900 p-6 text-white shadow-xl shadow-emerald-950/10 sm:p-8 lg:p-10"
                >
                    <div
                        aria-hidden="true"
                        class="absolute -top-40 -right-24 size-96 rounded-full bg-emerald-400/10 blur-3xl"
                    ></div>
                    <div
                        aria-hidden="true"
                        class="absolute -bottom-48 left-1/3 size-80 rounded-full bg-teal-300/10 blur-3xl"
                    ></div>
                    <div
                        class="relative flex flex-col justify-between gap-6 sm:flex-row sm:items-end"
                    >
                        <div>
                            <p
                                class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-medium tracking-wide text-emerald-100"
                            >
                                <Sparkles class="size-3.5" />
                                VENDORA · GESTION COMMERCIALE
                            </p>
                            <h1
                                class="mt-4 max-w-2xl text-3xl font-semibold tracking-tight sm:text-4xl lg:text-5xl"
                            >
                                Vos boutiques,
                                <span class="text-emerald-200"
                                    >en un seul endroit.</span
                                >
                            </h1>
                            <p
                                class="mt-3 max-w-xl text-sm leading-6 text-emerald-50/75 sm:text-base"
                            >
                                Retrouvez vos espaces de gestion ou créez une
                                boutique pour commencer.
                            </p>
                        </div>
                        <div
                            class="inline-flex w-fit items-center gap-3 rounded-2xl border border-white/15 bg-white/10 px-4 py-3"
                        >
                            <span
                                class="grid size-10 place-items-center rounded-xl bg-white/10"
                            >
                                <StoreIcon class="size-5 text-emerald-100" />
                            </span>
                            <span>
                                <span
                                    class="block text-2xl leading-none font-semibold"
                                >
                                    {{ stores.length }}
                                </span>
                                <span class="mt-1 block text-xs text-white/65">
                                    {{
                                        stores.length === 1
                                            ? 'boutique'
                                            : 'boutiques'
                                    }}
                                </span>
                            </span>
                        </div>
                        <Link
                            v-if="can_manage_platform"
                            href="/platform"
                            class="inline-flex w-fit items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 py-3 text-sm font-semibold text-white transition hover:bg-white/15"
                        >
                            <StoreIcon class="size-4" />
                            Administration plateforme
                        </Link>
                    </div>
                </header>

                <div
                    class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.2fr)_minmax(360px,0.8fr)]"
                >
                    <section
                        class="rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6"
                    >
                        <div class="mb-5 flex items-end justify-between gap-3">
                            <div>
                                <p
                                    class="text-xs font-semibold tracking-[0.16em] text-emerald-700 uppercase dark:text-emerald-300"
                                >
                                    Vos espaces
                                </p>
                                <h2
                                    class="mt-1 text-xl font-semibold tracking-tight"
                                >
                                    Mes boutiques
                                </h2>
                            </div>
                            <span
                                class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground"
                            >
                                {{ stores.length }}
                                {{ stores.length === 1 ? 'espace' : 'espaces' }}
                            </span>
                        </div>

                        <div
                            v-if="stores.length"
                            class="grid gap-3 sm:grid-cols-2"
                        >
                            <Link
                                v-for="shop in stores"
                                :key="shop.id"
                                :href="`/stores/${shop.id}`"
                                class="group flex items-center gap-3 rounded-xl border border-border/70 bg-background p-4 transition duration-200 hover:-translate-y-0.5 hover:border-emerald-500/40 hover:shadow-md"
                            >
                                <span
                                    class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-xl border border-border/70 bg-muted text-base font-semibold text-emerald-800 dark:text-emerald-200"
                                >
                                    <img
                                        v-if="shop.logo_url"
                                        :src="shop.logo_url"
                                        :alt="`Logo de ${shop.name}`"
                                        class="size-full object-cover"
                                    />
                                    <span v-else>
                                        {{
                                            shop.name
                                                .trim()
                                                .charAt(0)
                                                .toUpperCase() || 'B'
                                        }}
                                    </span>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-semibold">
                                        {{ shop.name }}
                                    </span>
                                    <span
                                        class="mt-1 block text-sm text-muted-foreground"
                                    >
                                        {{ shop.currency }}
                                    </span>
                                </span>
                                <ArrowUpRight
                                    class="size-4 shrink-0 text-muted-foreground/50 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-emerald-700"
                                />
                            </Link>
                        </div>
                        <div
                            v-else
                            class="rounded-xl border border-dashed border-border p-8 text-center"
                        >
                            <span
                                class="mx-auto grid size-12 place-items-center rounded-2xl bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                            >
                                <StoreIcon class="size-6" />
                            </span>
                            <h3 class="mt-4 font-semibold">
                                Votre premier espace vous attend
                            </h3>
                            <p
                                class="mx-auto mt-1 max-w-sm text-sm leading-5 text-muted-foreground"
                            >
                                Créez une boutique pour commencer à gérer vos
                                produits, vos clients et vos ventes.
                            </p>
                        </div>
                    </section>

                    <section
                        class="rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6"
                    >
                        <div class="mb-5">
                            <p
                                class="text-xs font-semibold tracking-[0.16em] text-emerald-700 uppercase dark:text-emerald-300"
                            >
                                Nouveau départ
                            </p>
                            <h2
                                class="mt-1 text-xl font-semibold tracking-tight"
                            >
                                {{
                                    stores.length
                                        ? 'Créer une boutique'
                                        : 'Créer votre boutique'
                                }}
                            </h2>
                            <p
                                class="mt-1 text-sm leading-5 text-muted-foreground"
                            >
                                Configurez votre espace de gestion en quelques
                                étapes.
                            </p>
                        </div>

                        <form
                            class="grid gap-4"
                            @submit.prevent="
                                form.post('/stores', { forceFormData: true })
                            "
                        >
                            <div>
                                <label
                                    for="store-name"
                                    class="mb-1.5 block text-sm font-medium"
                                    >Nom de la boutique</label
                                >
                                <input
                                    id="store-name"
                                    v-model="form.name"
                                    required
                                    maxlength="255"
                                    autocomplete="organization"
                                    class="w-full rounded-xl border border-input bg-background px-3.5 py-2.5 text-sm transition outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10"
                                    placeholder="Ex. La boutique de Marie"
                                />
                                <p
                                    v-if="form.errors.name"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ form.errors.name }}
                                </p>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label
                                        for="store-currency"
                                        class="mb-1.5 block text-sm font-medium"
                                        >Devise</label
                                    >
                                    <select
                                        id="store-currency"
                                        v-model="form.currency"
                                        class="w-full rounded-xl border border-input bg-background px-3.5 py-2.5 text-sm transition outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10"
                                    >
                                        <option value="EUR">EUR — Euro</option>
                                        <option value="USD">
                                            USD — Dollar américain
                                        </option>
                                        <option value="GBP">
                                            GBP — Livre sterling
                                        </option>
                                        <option value="CAD">
                                            CAD — Dollar canadien
                                        </option>
                                        <option value="CHF">
                                            CHF — Franc suisse
                                        </option>
                                        <option value="XOF">
                                            XOF — Franc CFA
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label
                                        for="store-timezone"
                                        class="mb-1.5 block text-sm font-medium"
                                        >Fuseau horaire</label
                                    >
                                    <select
                                        id="store-timezone"
                                        v-model="form.timezone"
                                        class="w-full rounded-xl border border-input bg-background px-3.5 py-2.5 text-sm transition outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10"
                                    >
                                        <option value="UTC">UTC</option>
                                        <option value="Europe/Paris">
                                            Europe/Paris
                                        </option>
                                        <option value="America/Montreal">
                                            America/Montreal
                                        </option>
                                        <option value="Africa/Abidjan">
                                            Africa/Abidjan
                                        </option>
                                    </select>
                                </div>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label
                                        for="store-tax"
                                        class="mb-1.5 block text-sm font-medium"
                                        >Taxe par défaut (%)</label
                                    >
                                    <input
                                        id="store-tax"
                                        v-model.number="form.default_tax_rate"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        required
                                        class="w-full rounded-xl border border-input bg-background px-3.5 py-2.5 text-sm transition outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10"
                                    />
                                </div>
                                <label
                                    class="flex items-center gap-3 rounded-xl border border-border/70 bg-muted/30 p-3 text-sm leading-5"
                                >
                                    <input
                                        v-model="form.prices_include_tax"
                                        type="checkbox"
                                        class="size-4 shrink-0 rounded border-input accent-emerald-700"
                                    />
                                    Les prix saisis incluent les taxes
                                </label>
                            </div>
                            <div>
                                <label
                                    for="new-store-logo"
                                    class="mb-1.5 block text-sm font-medium"
                                    >Logo (facultatif)</label
                                >
                                <input
                                    id="new-store-logo"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="block w-full text-sm text-muted-foreground file:mr-3 file:rounded-lg file:border-0 file:bg-muted file:px-3 file:py-2 file:font-medium file:text-foreground"
                                    @change="setLogo(form, $event)"
                                />
                                <p class="mt-1 text-xs text-muted-foreground">
                                    JPG, PNG ou WebP · 5 Mo maximum.
                                </p>
                                <p
                                    v-if="form.errors.logo"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ form.errors.logo }}
                                </p>
                            </div>
                            <div
                                v-if="
                                    form.errors.currency ||
                                    form.errors.timezone ||
                                    form.errors.default_tax_rate ||
                                    form.errors.prices_include_tax
                                "
                                class="rounded-lg bg-destructive/10 p-3 text-sm text-destructive"
                            >
                                {{
                                    form.errors.currency ||
                                    form.errors.timezone ||
                                    form.errors.default_tax_rate ||
                                    form.errors.prices_include_tax
                                }}
                            </div>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-emerald-500 dark:text-emerald-950 dark:hover:bg-emerald-400"
                            >
                                <StoreIcon class="size-4" />
                                {{
                                    form.processing
                                        ? 'Création…'
                                        : 'Créer la boutique'
                                }}
                            </button>
                        </form>
                    </section>
                </div>
            </template>
        </div>
    </main>
</template>
