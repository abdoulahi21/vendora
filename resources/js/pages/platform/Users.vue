<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';

type StoreSummary = { id: number; name: string };
type UserSummary = {
    id: number;
    name: string;
    email: string;
    is_verified: boolean;
    created_at: string | null;
    can_delete: boolean;
    stores: StoreSummary[];
};
type PaginatedUsers = {
    data: UserSummary[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

defineProps<{
    users: PaginatedUsers;
    filters: { search: string };
}>();

function deleteUser(user: UserSummary): void {
    const confirmed = window.confirm(
        `Supprimer définitivement ${user.name} (${user.email}) ? Ses boutiques et leurs données seront également supprimées. Les membres de ces boutiques perdront leur accès. Cette action est irréversible.`,
    );

    if (confirmed) {
        router.delete(`/platform/users/${user.id}`, { preserveScroll: true });
    }
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Administration plateforme', href: '/platform' },
            { title: 'Utilisateurs plateforme', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Utilisateurs — Administration Vendora" />

    <main class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"
        >
            <div>
                <p class="text-sm font-medium text-muted-foreground">
                    Administration Vendora
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Utilisateurs de la plateforme
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    La suppression d’un compte efface aussi ses boutiques et
                    leurs données. Les boutiques où il est seulement membre
                    restent disponibles.
                </p>
            </div>
            <Link
                href="/platform"
                class="text-sm font-medium text-primary hover:underline"
            >
                Retour à l’administration
            </Link>
        </header>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div
                class="flex flex-col justify-between gap-4 border-b px-5 py-4 sm:flex-row sm:items-end"
            >
                <div>
                    <h2 class="font-semibold">Comptes inscrits</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ users.total }} compte(s) au total
                    </p>
                </div>
                <form
                    method="get"
                    action="/platform/users"
                    class="flex w-full gap-2 sm:max-w-md"
                >
                    <label class="sr-only" for="user-search">
                        Rechercher un utilisateur
                    </label>
                    <input
                        id="user-search"
                        type="search"
                        name="search"
                        :value="filters.search"
                        maxlength="100"
                        placeholder="Nom ou adresse courriel"
                        class="min-w-0 flex-1 rounded-lg border bg-background px-3 py-2 text-sm"
                    />
                    <button
                        type="submit"
                        class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                    >
                        Rechercher
                    </button>
                </form>
            </div>

            <div v-if="users.data.length" class="divide-y">
                <article
                    v-for="user in users.data"
                    :key="user.id"
                    class="grid gap-3 px-5 py-4 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_auto_auto]"
                >
                    <div class="min-w-0">
                        <h3 class="truncate font-medium">{{ user.name }}</h3>
                        <p class="mt-1 truncate text-sm text-muted-foreground">
                            {{ user.email }}
                        </p>
                    </div>
                    <div>
                        <p class="text-sm font-medium">
                            {{ user.stores.length }} boutique(s)
                        </p>
                        <div
                            v-if="user.stores.length"
                            class="mt-1 flex flex-wrap gap-1.5"
                        >
                            <span
                                v-for="store in user.stores"
                                :key="store.id"
                                class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                            >
                                {{ store.name }}
                            </span>
                        </div>
                        <p v-else class="mt-1 text-xs text-muted-foreground">
                            Aucune boutique associée
                        </p>
                    </div>
                    <div class="text-sm md:text-right">
                        <span
                            class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                            :class="
                                user.is_verified
                                    ? 'bg-emerald-500/10 text-emerald-700'
                                    : 'bg-amber-500/10 text-amber-700'
                            "
                        >
                            {{
                                user.is_verified
                                    ? 'Courriel vérifié'
                                    : 'Non vérifié'
                            }}
                        </span>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Inscrit le {{ user.created_at ?? '—' }}
                        </p>
                    </div>
                    <div class="flex items-center md:justify-end">
                        <button
                            v-if="user.can_delete"
                            type="button"
                            class="rounded-lg border border-destructive px-3 py-2 text-sm font-medium text-destructive hover:bg-destructive/10"
                            @click="deleteUser(user)"
                        >
                            Supprimer
                        </button>
                        <span
                            v-else
                            class="text-xs text-muted-foreground"
                            title="Le compte connecté ou le dernier administrateur ne peut pas être supprimé."
                        >
                            Protégé
                        </span>
                    </div>
                </article>
            </div>
            <p
                v-else
                class="px-5 py-10 text-center text-sm text-muted-foreground"
            >
                Aucun utilisateur ne correspond à cette recherche.
            </p>

            <footer
                v-if="users.last_page > 1"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-sm text-muted-foreground">
                    {{ users.from ?? 0 }}–{{ users.to ?? 0 }} sur
                    {{ users.total }}
                </p>
                <div class="flex gap-2">
                    <Link
                        v-if="users.prev_page_url"
                        :href="users.prev_page_url"
                        class="rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                    >
                        Précédent
                    </Link>
                    <span
                        v-else
                        class="rounded-lg border px-3 py-2 text-sm text-muted-foreground opacity-50"
                    >
                        Précédent
                    </span>
                    <span class="self-center text-sm text-muted-foreground">
                        {{ users.current_page }} / {{ users.last_page }}
                    </span>
                    <Link
                        v-if="users.next_page_url"
                        :href="users.next_page_url"
                        class="rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                    >
                        Suivant
                    </Link>
                    <span
                        v-else
                        class="rounded-lg border px-3 py-2 text-sm text-muted-foreground opacity-50"
                    >
                        Suivant
                    </span>
                </div>
            </footer>
        </section>
    </main>
</template>
