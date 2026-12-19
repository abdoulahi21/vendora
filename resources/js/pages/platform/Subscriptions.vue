<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Plan = {
    id: number;
    name: string;
    description: string | null;
    monthly_price: string | number;
    currency: string;
    period_unit: 'day' | 'month';
    period_count: number;
    product_limit: number | null;
    member_limit: number | null;
    is_active: boolean;
};

type StoreSubscription = {
    id: number;
    subscription_plan_id: number;
    status: string;
    starts_at: string | null;
    ends_at: string | null;
    manual_payment_reference: string | null;
    notes: string | null;
    plan: Plan;
};

type StoreRow = {
    id: number;
    name: string;
    products_count: number;
    users_count: number;
    subscription: StoreSubscription | null;
};

const props = defineProps<{
    plans: Plan[];
    stores: StoreRow[];
    statuses: Array<{ value: string; label: string }>;
}>();

const editingPlanId = ref<number | null>(null);
const editingStoreId = ref<number | null>(null);

const planForm = useForm({
    name: '',
    description: '',
    monthly_price: 0,
    currency: 'XOF',
    period_unit: 'month' as 'day' | 'month',
    period_count: 1,
    product_limit: null as number | null,
    member_limit: null as number | null,
    is_active: true,
});

const subscriptionForm = useForm({
    subscription_plan_id: null as number | null,
    status: 'trial',
    starts_at: '',
    ends_at: '',
    manual_payment_reference: '',
    notes: '',
});

function resetPlanForm() {
    editingPlanId.value = null;
    planForm.reset();
    planForm.currency = 'XOF';
    planForm.is_active = true;
}

function editPlan(plan: Plan) {
    editingPlanId.value = plan.id;
    planForm.name = plan.name;
    planForm.description = plan.description ?? '';
    planForm.monthly_price = Number(plan.monthly_price);
    planForm.currency = plan.currency;
    planForm.period_unit = plan.period_unit;
    planForm.period_count = plan.period_count;
    planForm.product_limit = plan.product_limit;
    planForm.member_limit = plan.member_limit;
    planForm.is_active = plan.is_active;
}

function savePlan() {
    if (editingPlanId.value) {
        planForm.patch(`/platform/subscription-plans/${editingPlanId.value}`, {
            preserveScroll: true,
            onSuccess: resetPlanForm,
        });

        return;
    }

    planForm.post('/platform/subscription-plans', {
        preserveScroll: true,
        onSuccess: resetPlanForm,
    });
}

function editSubscription(store: StoreRow) {
    editingStoreId.value = store.id;
    subscriptionForm.reset();
    subscriptionForm.subscription_plan_id =
        store.subscription?.subscription_plan_id ?? props.plans[0]?.id ?? null;
    subscriptionForm.status = store.subscription?.status ?? 'trial';
    subscriptionForm.starts_at =
        store.subscription?.starts_at?.slice(0, 10) ?? '';
    subscriptionForm.ends_at = store.subscription?.ends_at?.slice(0, 10) ?? '';
    subscriptionForm.manual_payment_reference =
        store.subscription?.manual_payment_reference ?? '';
    subscriptionForm.notes = store.subscription?.notes ?? '';
}

function saveSubscription() {
    if (!editingStoreId.value) {
        return;
    }

    subscriptionForm.patch(
        `/platform/stores/${editingStoreId.value}/subscription`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingStoreId.value = null;
                subscriptionForm.reset();
            },
        },
    );
}

function limitLabel(value: number | null): string {
    return value === null ? 'Illimité' : String(value);
}

function periodLabel(plan: Plan): string {
    const unit = plan.period_unit === 'day' ? 'jour' : 'mois';

    return `${plan.period_count} ${unit}${plan.period_count > 1 ? 's' : ''}`;
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Administration plateforme', href: '/platform' },
            { title: 'Gestion des abonnements', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Gestion des abonnements — Vendora" />

    <main class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"
        >
            <div>
                <p class="text-sm font-medium text-muted-foreground">
                    Administration Vendora
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Abonnements et forfaits
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Gérez les forfaits, limites et périodes d’abonnement.
                </p>
            </div>
            <Link
                href="/platform"
                class="text-sm font-medium text-primary hover:underline"
            >
                Retour à l’administration
            </Link>
        </header>

        <div
            class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.2fr)_minmax(320px,0.8fr)]"
        >
            <section class="overflow-hidden rounded-xl border bg-card">
                <div class="border-b px-5 py-4">
                    <h2 class="font-semibold">Forfaits</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Une limite vide signifie qu’il n’y a pas de plafond.
                    </p>
                </div>
                <div v-if="plans.length" class="divide-y">
                    <article
                        v-for="plan in plans"
                        :key="plan.id"
                        class="flex flex-wrap items-center justify-between gap-4 px-5 py-4"
                    >
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-medium">{{ plan.name }}</h3>
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs"
                                    :class="
                                        plan.is_active
                                            ? 'bg-emerald-500/10 text-emerald-700'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    {{ plan.is_active ? 'Actif' : 'Archivé' }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ plan.description || '—' }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ plan.monthly_price }} {{ plan.currency }} /
                                {{ periodLabel(plan) }} ·
                                {{ limitLabel(plan.product_limit) }} produits ·
                                {{ limitLabel(plan.member_limit) }}
                                membres
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                            @click="editPlan(plan)"
                        >
                            Modifier
                        </button>
                    </article>
                </div>
                <p v-else class="px-5 py-8 text-sm text-muted-foreground">
                    Aucun forfait. Créez-en un avant de gérer les abonnements.
                </p>
            </section>

            <section class="rounded-xl border bg-card p-5">
                <h2 class="font-semibold">
                    {{
                        editingPlanId
                            ? 'Modifier le forfait'
                            : 'Créer un forfait'
                    }}
                </h2>
                <form class="mt-4 grid gap-3" @submit.prevent="savePlan">
                    <label class="grid gap-1 text-sm font-medium">
                        Nom du forfait
                        <input
                            v-model="planForm.name"
                            required
                            maxlength="100"
                            class="rounded-lg border bg-background px-3 py-2"
                        />
                    </label>
                    <p
                        v-if="planForm.errors.name"
                        class="text-xs text-destructive"
                    >
                        {{ planForm.errors.name }}
                    </p>
                    <label class="grid gap-1 text-sm font-medium">
                        Description
                        <textarea
                            v-model="planForm.description"
                            rows="2"
                            maxlength="2000"
                            class="rounded-lg border bg-background px-3 py-2"
                        ></textarea>
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-1 text-sm font-medium">
                            Prix total de la période
                            <input
                                v-model.number="planForm.monthly_price"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Devise
                            <input
                                v-model="planForm.currency"
                                required
                                maxlength="3"
                                pattern="[A-Z]{3}"
                                class="rounded-lg border bg-background px-3 py-2 uppercase"
                            />
                        </label>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-1 text-sm font-medium">
                            Durée
                            <input
                                v-model.number="planForm.period_count"
                                type="number"
                                min="1"
                                max="120"
                                required
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Unité
                            <select
                                v-model="planForm.period_unit"
                                class="rounded-lg border bg-background px-3 py-2"
                            >
                                <option value="day">Jour(s)</option>
                                <option value="month">Mois</option>
                            </select>
                        </label>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-1 text-sm font-medium">
                            Limite de produits
                            <input
                                v-model.number="planForm.product_limit"
                                type="number"
                                min="1"
                                placeholder="Illimité"
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Limite de membres
                            <input
                                v-model.number="planForm.member_limit"
                                type="number"
                                min="1"
                                placeholder="Illimité"
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="planForm.is_active"
                            type="checkbox"
                            class="size-4 rounded border"
                        />
                        Disponible pour les nouveaux abonnements
                    </label>
                    <div class="flex flex-wrap gap-2 pt-2">
                        <button
                            type="submit"
                            :disabled="planForm.processing"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                        >
                            {{
                                planForm.processing
                                    ? 'Enregistrement…'
                                    : editingPlanId
                                      ? 'Enregistrer'
                                      : 'Créer le forfait'
                            }}
                        </button>
                        <button
                            v-if="editingPlanId"
                            type="button"
                            class="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                            @click="resetPlanForm"
                        >
                            Annuler
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="border-b px-5 py-4">
                <h2 class="font-semibold">Boutiques et abonnements manuels</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Les changements d’état et de période sont enregistrés par un
                    administrateur Vendora.
                </p>
            </div>
            <div class="divide-y">
                <article
                    v-for="store in stores"
                    :key="store.id"
                    :id="`store-${store.id}`"
                    class="grid gap-4 px-5 py-4 lg:grid-cols-[minmax(0,1fr)_auto]"
                >
                    <div>
                        <span class="font-medium">
                            {{ store.name }}
                        </span>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ store.products_count }} produit(s) ·
                            {{ store.users_count }} membre(s)
                            <span v-if="store.subscription">
                                · {{ store.subscription.plan.name }}
                                ·
                                {{
                                    statuses.find(
                                        (status) =>
                                            status.value ===
                                            store.subscription?.status,
                                    )?.label ?? store.subscription.status
                                }}
                            </span>
                            <span v-else> · Aucun forfait attribué</span>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="h-fit rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                        @click="editSubscription(store)"
                    >
                        Gérer l’abonnement
                    </button>

                    <form
                        v-if="editingStoreId === store.id"
                        class="grid gap-3 rounded-lg bg-muted/30 p-4 lg:col-span-2 lg:grid-cols-3"
                        @submit.prevent="saveSubscription"
                    >
                        <label class="grid gap-1 text-sm font-medium">
                            Forfait
                            <select
                                v-model.number="
                                    subscriptionForm.subscription_plan_id
                                "
                                required
                                class="rounded-lg border bg-background px-3 py-2"
                            >
                                <option :value="null" disabled>
                                    Sélectionner un forfait
                                </option>
                                <option
                                    v-for="plan in plans.filter(
                                        (item) =>
                                            item.is_active ||
                                            item.id ===
                                                subscriptionForm.subscription_plan_id,
                                    )"
                                    :key="plan.id"
                                    :value="plan.id"
                                >
                                    {{ plan.name }}
                                </option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Statut
                            <select
                                v-model="subscriptionForm.status"
                                class="rounded-lg border bg-background px-3 py-2"
                            >
                                <option
                                    v-for="status in statuses"
                                    :key="status.value"
                                    :value="status.value"
                                >
                                    {{ status.label }}
                                </option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Début
                            <input
                                v-model="subscriptionForm.starts_at"
                                type="date"
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Fin (facultative)
                            <input
                                v-model="subscriptionForm.ends_at"
                                type="date"
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Référence de paiement manuel
                            <input
                                v-model="
                                    subscriptionForm.manual_payment_reference
                                "
                                maxlength="255"
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Note interne
                            <input
                                v-model="subscriptionForm.notes"
                                maxlength="2000"
                                class="rounded-lg border bg-background px-3 py-2"
                            />
                        </label>
                        <p
                            v-if="subscriptionForm.errors.subscription_plan_id"
                            class="text-sm text-destructive lg:col-span-3"
                        >
                            {{ subscriptionForm.errors.subscription_plan_id }}
                        </p>
                        <p
                            v-if="subscriptionForm.errors.ends_at"
                            class="text-sm text-destructive lg:col-span-3"
                        >
                            {{ subscriptionForm.errors.ends_at }}
                        </p>
                        <div class="flex gap-2 lg:col-span-3">
                            <button
                                type="submit"
                                :disabled="
                                    subscriptionForm.processing ||
                                    (!plans.some((plan) => plan.is_active) &&
                                        store.subscription
                                            ?.subscription_plan_id !==
                                            subscriptionForm.subscription_plan_id)
                                "
                                class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                Enregistrer sans paiement en ligne
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                                @click="editingStoreId = null"
                            >
                                Annuler
                            </button>
                        </div>
                    </form>
                </article>
            </div>
        </section>
    </main>
</template>
