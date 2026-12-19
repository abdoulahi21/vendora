<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { dashboard } from '@/routes';

type Customer = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    notes: string | null;
};

const props = defineProps<{
    store: { id: number; name: string };
    customers: Customer[];
}>();

const createForm = useForm({ name: '', email: '', phone: '', notes: '' });
const editForm = useForm({ name: '', email: '', phone: '', notes: '' });
const editingCustomer = ref<number | null>(null);

function createCustomer() {
    createForm.post(`/stores/${props.store.id}/customers`, {
        onSuccess: () => createForm.reset(),
    });
}

function startEditing(customer: Customer) {
    editingCustomer.value = customer.id;
    editForm.name = customer.name;
    editForm.email = customer.email ?? '';
    editForm.phone = customer.phone ?? '';
    editForm.notes = customer.notes ?? '';
}

function updateCustomer() {
    if (editingCustomer.value === null) {
        return;
    }

    editForm.patch(
        `/stores/${props.store.id}/customers/${editingCustomer.value}`,
        {
            onSuccess: () => {
                editingCustomer.value = null;
                editForm.reset();
            },
        },
    );
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Clients', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Clients — ${store.name}`" />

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
                    Clients
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Retrouvez les coordonnées et les notes utiles sur vos
                    clients.
                </p>
            </div>
            <Link
                :href="`/stores/${store.id}`"
                class="text-sm font-medium text-primary hover:underline"
                >Retour au tableau de bord</Link
            >
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <section class="rounded-xl border bg-card">
                <div
                    class="flex items-center justify-between border-b px-5 py-4"
                >
                    <h2 class="font-semibold">Répertoire clients</h2>
                    <span class="text-sm text-muted-foreground"
                        >{{ customers.length }} client(s)</span
                    >
                </div>

                <div v-if="customers.length" class="divide-y">
                    <article
                        v-for="customer in customers"
                        :key="customer.id"
                        class="flex items-start justify-between gap-4 p-5"
                    >
                        <form
                            v-if="editingCustomer === customer.id"
                            class="grid flex-1 gap-3 sm:grid-cols-2"
                            @submit.prevent="updateCustomer"
                        >
                            <input
                                v-model="editForm.name"
                                required
                                maxlength="255"
                                aria-label="Nom du client"
                                class="rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <input
                                v-model="editForm.email"
                                type="email"
                                maxlength="255"
                                aria-label="Adresse courriel"
                                placeholder="Courriel"
                                class="rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <input
                                v-model="editForm.phone"
                                maxlength="40"
                                aria-label="Téléphone"
                                placeholder="Téléphone"
                                class="rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <input
                                v-model="editForm.notes"
                                maxlength="5000"
                                aria-label="Notes"
                                placeholder="Notes"
                                class="rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                            <p
                                v-if="
                                    editForm.errors.name ||
                                    editForm.errors.email ||
                                    editForm.errors.phone ||
                                    editForm.errors.notes
                                "
                                class="text-sm text-destructive sm:col-span-2"
                            >
                                {{
                                    editForm.errors.name ||
                                    editForm.errors.email ||
                                    editForm.errors.phone ||
                                    editForm.errors.notes
                                }}
                            </p>
                            <div class="flex gap-2 sm:col-span-2">
                                <button
                                    type="submit"
                                    :disabled="editForm.processing"
                                    class="rounded-lg bg-primary px-3 py-2 text-sm font-medium text-primary-foreground disabled:opacity-60"
                                >
                                    Enregistrer
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border px-3 py-2 text-sm"
                                    @click="editingCustomer = null"
                                >
                                    Annuler
                                </button>
                            </div>
                        </form>

                        <template v-else>
                            <div class="min-w-0">
                                <h3 class="font-medium">{{ customer.name }}</h3>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ customer.email || 'Aucun courriel'
                                    }}<span v-if="customer.phone">
                                        · {{ customer.phone }}</span
                                    >
                                </p>
                                <p
                                    v-if="customer.notes"
                                    class="mt-2 text-sm text-muted-foreground"
                                >
                                    {{ customer.notes }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="shrink-0 rounded-lg border px-3 py-2 text-xs font-medium hover:bg-muted"
                                @click="startEditing(customer)"
                            >
                                Modifier
                            </button>
                        </template>
                    </article>
                </div>
                <div v-else class="px-5 py-12 text-center">
                    <p class="font-medium">Aucun client enregistré</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Ajoutez vos premiers contacts pour les retrouver
                        facilement.
                    </p>
                </div>
            </section>

            <section class="rounded-xl border bg-card p-5">
                <h2 class="font-semibold">Ajouter un client</h2>
                <form class="mt-5 grid gap-4" @submit.prevent="createCustomer">
                    <div>
                        <label
                            for="customer-name"
                            class="mb-1.5 block text-sm font-medium"
                            >Nom</label
                        >
                        <input
                            id="customer-name"
                            v-model="createForm.name"
                            required
                            maxlength="255"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="createForm.errors.name"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ createForm.errors.name }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="customer-email"
                            class="mb-1.5 block text-sm font-medium"
                            >Courriel</label
                        >
                        <input
                            id="customer-email"
                            v-model="createForm.email"
                            type="email"
                            maxlength="255"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="createForm.errors.email"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ createForm.errors.email }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="customer-phone"
                            class="mb-1.5 block text-sm font-medium"
                            >Téléphone</label
                        >
                        <input
                            id="customer-phone"
                            v-model="createForm.phone"
                            maxlength="40"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            for="customer-notes"
                            class="mb-1.5 block text-sm font-medium"
                            >Notes</label
                        >
                        <textarea
                            id="customer-notes"
                            v-model="createForm.notes"
                            rows="3"
                            maxlength="5000"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        ></textarea>
                    </div>
                    <button
                        type="submit"
                        :disabled="createForm.processing"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                    >
                        {{
                            createForm.processing
                                ? 'Ajout…'
                                : 'Ajouter le client'
                        }}
                    </button>
                </form>
            </section>
        </div>
    </div>
</template>
