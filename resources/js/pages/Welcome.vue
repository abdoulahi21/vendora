<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dashboard, login, register } from '@/routes';

const features = [
    {
        number: '01',
        title: 'Vos ventes, au même endroit',
        description:
            'Suivez vos commandes et vos ventes au quotidien, sans multiplier les outils.',
    },
    {
        number: '02',
        title: 'Un stock toujours maîtrisé',
        description:
            'Gardez une vue claire sur vos produits et sachez ce qui doit être réapprovisionné.',
    },
    {
        number: '03',
        title: 'Des clients mieux connus',
        description:
            'Retrouvez les informations utiles sur vos clients et leurs achats en quelques clics.',
    },
];

const sectors = [
    'Mode & accessoires',
    'Alimentation',
    'Beauté & bien-être',
    'Maison & décoration',
    'Électronique',
    'Et votre domaine',
];

const products = [
    {
        name: 'Produit en boutique',
        category: 'Référence #1042',
        stock: 'En stock',
        color: 'bg-emerald-100 text-emerald-700',
    },
    {
        name: 'Nouvelle collection',
        category: 'Référence #1043',
        stock: 'À surveiller',
        color: 'bg-amber-100 text-amber-700',
    },
    {
        name: 'Article populaire',
        category: 'Référence #1044',
        stock: 'En stock',
        color: 'bg-emerald-100 text-emerald-700',
    },
];
</script>

<template>
    <Head title="Vendora — Gérez votre boutique en toute simplicité">
        <meta
            name="description"
            content="Vendora vous aide à gérer les ventes, les stocks et les clients de votre boutique, quel que soit votre domaine."
        />
    </Head>

    <div class="min-h-screen bg-white text-slate-950">
        <header class="border-b border-slate-100">
            <nav
                class="mx-auto flex max-w-7xl items-center justify-between px-6 py-5 lg:px-8"
                aria-label="Navigation principale"
            >
                <a
                    href="/"
                    class="flex items-center gap-2.5"
                    aria-label="Vendora, accueil"
                >
                    <AppLogoIcon class="size-9 rounded-xl object-contain" />
                    <span class="text-xl font-bold tracking-tight"
                        >Vendora</span
                    >
                </a>

                <div
                    class="hidden items-center gap-8 text-sm font-medium text-slate-600 md:flex"
                >
                    <a
                        href="#fonctionnalites"
                        class="transition hover:text-emerald-700"
                        >Fonctionnalités</a
                    >
                    <a
                        href="#secteurs"
                        class="transition hover:text-emerald-700"
                        >Pour tous les secteurs</a
                    >
                </div>

                <div class="flex items-center gap-3">
                    <Link
                        v-if="$page.props.auth.user"
                        :href="dashboard()"
                        class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100"
                    >
                        Mon espace
                    </Link>
                    <template v-else>
                        <Link
                            :href="login()"
                            class="hidden rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 sm:inline-flex"
                        >
                            Connexion
                        </Link>
                        <Link
                            :href="register()"
                            class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
                        >
                            Créer mon compte
                        </Link>
                    </template>
                </div>
            </nav>
        </header>

        <main>
            <section class="overflow-hidden">
                <div
                    class="mx-auto grid max-w-7xl items-center gap-14 px-6 py-16 md:py-24 lg:grid-cols-2 lg:px-8 lg:py-28"
                >
                    <div class="max-w-2xl">
                        <p
                            class="mb-6 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3.5 py-1.5 text-sm font-semibold text-emerald-800"
                        >
                            <span
                                class="size-2 rounded-full bg-orange-500"
                            ></span>
                            Le pilotage de votre boutique, simplifié
                        </p>
                        <h1
                            class="text-4xl font-bold tracking-tight text-slate-950 sm:text-5xl lg:text-6xl"
                        >
                            Votre boutique.
                            <span class="text-emerald-700"
                                >Toute votre gestion.</span
                            >
                        </h1>
                        <p
                            class="mt-6 max-w-xl text-lg leading-8 text-slate-600"
                        >
                            Ventes, stocks et clients réunis dans un seul
                            espace. Vendora s’adapte à votre façon de vendre,
                            quel que soit votre domaine.
                        </p>
                        <div class="mt-9 flex flex-col gap-3 sm:flex-row">
                            <Link
                                v-if="!$page.props.auth.user"
                                :href="register()"
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-700 px-6 py-3.5 text-base font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
                            >
                                Commencer avec Vendora
                                <svg
                                    viewBox="0 0 20 20"
                                    fill="none"
                                    class="size-5"
                                    aria-hidden="true"
                                >
                                    <path
                                        d="M4.167 10h11.666m0 0L10 4.167M15.833 10 10 15.833"
                                        stroke="currentColor"
                                        stroke-width="1.7"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    />
                                </svg>
                            </Link>
                            <Link
                                v-else
                                :href="dashboard()"
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-700 px-6 py-3.5 text-base font-semibold text-white shadow-sm transition hover:bg-emerald-800"
                            >
                                Accéder à mon espace
                            </Link>
                            <a
                                href="#fonctionnalites"
                                class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-6 py-3.5 text-base font-semibold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50"
                            >
                                Découvrir la plateforme
                            </a>
                        </div>
                        <p class="mt-5 text-sm text-slate-500">
                            Pensé pour les commerces de toutes tailles et de
                            tous secteurs.
                        </p>
                    </div>

                    <div class="relative mx-auto w-full max-w-xl">
                        <div
                            class="absolute -inset-8 rounded-full bg-emerald-100/70 blur-3xl"
                        ></div>
                        <div
                            class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-emerald-950/10"
                        >
                            <div
                                class="flex items-center justify-between border-b border-slate-100 px-5 py-4"
                            >
                                <div class="flex items-center gap-3">
                                    <span
                                        class="flex size-9 items-center justify-center overflow-hidden rounded-xl bg-white ring-1 ring-slate-200"
                                    >
                                        <AppLogoIcon
                                            class="size-full object-contain"
                                        />
                                    </span>
                                    <div>
                                        <p
                                            class="text-sm font-semibold text-slate-900"
                                        >
                                            Vue d’ensemble
                                        </p>
                                        <p class="text-xs text-slate-500">
                                            Votre boutique en un coup d’œil
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700"
                                >
                                    <span
                                        class="size-1.5 rounded-full bg-emerald-500"
                                    ></span>
                                    À jour
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-3 p-5">
                                <div class="rounded-xl bg-slate-50 p-4">
                                    <p
                                        class="text-xs font-medium text-slate-500"
                                    >
                                        Ventes
                                    </p>
                                    <p
                                        class="mt-2 text-2xl font-bold tracking-tight text-slate-900"
                                    >
                                        En un regard
                                    </p>
                                    <p class="mt-1 text-xs text-emerald-700">
                                        Suivez votre activité
                                    </p>
                                </div>
                                <div class="rounded-xl bg-orange-50 p-4">
                                    <p
                                        class="text-xs font-medium text-orange-700"
                                    >
                                        Stock
                                    </p>
                                    <p
                                        class="mt-2 text-2xl font-bold tracking-tight text-slate-900"
                                    >
                                        Bien organisé
                                    </p>
                                    <p class="mt-1 text-xs text-orange-700">
                                        Gardez le contrôle
                                    </p>
                                </div>
                            </div>

                            <div class="px-5 pb-5">
                                <div
                                    class="mb-3 flex items-center justify-between"
                                >
                                    <p
                                        class="text-sm font-semibold text-slate-900"
                                    >
                                        Vos produits
                                    </p>
                                    <a
                                        href="#fonctionnalites"
                                        class="text-xs font-semibold text-emerald-700 hover:text-emerald-800"
                                        >Tout voir</a
                                    >
                                </div>
                                <div
                                    class="divide-y divide-slate-100 rounded-xl border border-slate-100"
                                >
                                    <div
                                        v-for="product in products"
                                        :key="product.category"
                                        class="flex items-center justify-between gap-3 px-3.5 py-3"
                                    >
                                        <div
                                            class="flex min-w-0 items-center gap-3"
                                        >
                                            <span
                                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500"
                                            >
                                                <svg
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    class="size-4"
                                                    aria-hidden="true"
                                                >
                                                    <path
                                                        d="m4 7 8-4 8 4v10l-8 4-8-4V7Z"
                                                        stroke="currentColor"
                                                        stroke-width="1.7"
                                                        stroke-linejoin="round"
                                                    />
                                                    <path
                                                        d="m4.5 7.3 7.5 4 7.5-4M12 11.5V20"
                                                        stroke="currentColor"
                                                        stroke-width="1.7"
                                                        stroke-linejoin="round"
                                                    />
                                                </svg>
                                            </span>
                                            <span class="min-w-0">
                                                <span
                                                    class="block truncate text-xs font-semibold text-slate-800"
                                                    >{{ product.name }}</span
                                                >
                                                <span
                                                    class="block text-xs text-slate-500"
                                                    >{{
                                                        product.category
                                                    }}</span
                                                >
                                            </span>
                                        </div>
                                        <span
                                            :class="[
                                                'shrink-0 rounded-full px-2 py-1 text-[10px] font-medium',
                                                product.color,
                                            ]"
                                            >{{ product.stock }}</span
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div
                            class="absolute -bottom-5 -left-5 hidden rounded-xl border border-slate-100 bg-white px-4 py-3 shadow-lg sm:block"
                        >
                            <p class="text-xs font-medium text-slate-500">
                                Un espace clair
                            </p>
                            <p
                                class="mt-1 text-sm font-semibold text-slate-900"
                            >
                                Pour gérer sereinement
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section
                id="fonctionnalites"
                class="border-y border-slate-100 bg-slate-50 py-20 sm:py-24"
            >
                <div class="mx-auto max-w-7xl px-6 lg:px-8">
                    <div class="mx-auto max-w-2xl text-center">
                        <p
                            class="text-sm font-semibold tracking-wider text-emerald-700 uppercase"
                        >
                            Une gestion plus simple
                        </p>
                        <h2
                            class="mt-3 text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl"
                        >
                            Tout ce qu’il faut pour faire tourner votre boutique
                        </h2>
                        <p class="mt-4 text-lg leading-8 text-slate-600">
                            Les informations essentielles de votre activité,
                            réunies dans un espace facile à prendre en main.
                        </p>
                    </div>

                    <div class="mt-14 grid gap-5 md:grid-cols-3">
                        <article
                            v-for="feature in features"
                            :key="feature.number"
                            class="rounded-2xl border border-slate-200 bg-white p-7 shadow-sm"
                        >
                            <p class="text-sm font-bold text-emerald-700">
                                {{ feature.number }}
                            </p>
                            <h3
                                class="mt-5 text-lg font-semibold text-slate-950"
                            >
                                {{ feature.title }}
                            </h3>
                            <p class="mt-3 text-sm leading-6 text-slate-600">
                                {{ feature.description }}
                            </p>
                        </article>
                    </div>
                </div>
            </section>

            <section id="secteurs" class="py-20 sm:py-24">
                <div
                    class="mx-auto grid max-w-7xl gap-12 px-6 lg:grid-cols-2 lg:items-center lg:px-8"
                >
                    <div>
                        <p
                            class="text-sm font-semibold tracking-wider text-emerald-700 uppercase"
                        >
                            Votre métier, vos besoins
                        </p>
                        <h2
                            class="mt-3 text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl"
                        >
                            Un outil pour tous les domaines de vente
                        </h2>
                        <p
                            class="mt-5 max-w-xl text-lg leading-8 text-slate-600"
                        >
                            Une boutique de vêtements, une épicerie ou un
                            magasin spécialisé : organisez votre activité avec
                            une plateforme conçue pour s’adapter à votre
                            commerce.
                        </p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div
                            v-for="(sector, index) in sectors"
                            :key="sector"
                            class="flex items-center gap-3 rounded-xl border border-slate-200 p-4"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-orange-50 text-sm font-bold text-orange-700"
                                >{{ String(index + 1).padStart(2, '0') }}</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-800"
                                >{{ sector }}</span
                            >
                        </div>
                    </div>
                </div>
            </section>

            <section class="px-6 pb-20 sm:pb-24 lg:px-8">
                <div
                    class="mx-auto max-w-7xl overflow-hidden rounded-3xl bg-emerald-800 px-6 py-14 text-center sm:px-12 sm:py-16"
                >
                    <h2
                        class="text-3xl font-bold tracking-tight text-white sm:text-4xl"
                    >
                        Prêt à mieux piloter votre boutique ?
                    </h2>
                    <p
                        class="mx-auto mt-4 max-w-2xl text-lg leading-8 text-emerald-100"
                    >
                        Centralisez votre gestion et consacrez plus de temps à
                        vos clients et à votre activité.
                    </p>
                    <Link
                        v-if="!$page.props.auth.user"
                        :href="register()"
                        class="mt-8 inline-flex items-center justify-center rounded-xl bg-white px-6 py-3.5 text-base font-semibold text-emerald-800 shadow-sm transition hover:bg-emerald-50"
                    >
                        Créer mon compte
                    </Link>
                    <Link
                        v-else
                        :href="dashboard()"
                        class="mt-8 inline-flex items-center justify-center rounded-xl bg-white px-6 py-3.5 text-base font-semibold text-emerald-800 shadow-sm transition hover:bg-emerald-50"
                    >
                        Accéder à mon espace
                    </Link>
                </div>
            </section>
        </main>

        <footer class="border-t border-slate-100">
            <div
                class="mx-auto flex max-w-7xl flex-col gap-4 px-6 py-7 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between lg:px-8"
            >
                <a href="/" class="font-bold tracking-tight text-slate-900"
                    >vendora</a
                >
                <p>La gestion de boutique qui s’adapte à vous.</p>
                <Link
                    v-if="!$page.props.auth.user"
                    :href="login()"
                    class="font-medium text-slate-600 transition hover:text-emerald-700"
                    >Connexion</Link
                >
                <Link
                    v-else
                    :href="dashboard()"
                    class="font-medium text-slate-600 transition hover:text-emerald-700"
                    >Mon espace</Link
                >
            </div>
        </footer>
    </div>
</template>
