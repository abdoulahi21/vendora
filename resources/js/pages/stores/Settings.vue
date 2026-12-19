<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { dashboard } from '@/routes';

const props = defineProps<{
    store: {
        id: number;
        name: string;
        business_name: string | null;
        country_code: string;
        ninea: string | null;
        rccm: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
    };
}>();

const form = useForm({
    business_name: props.store.business_name ?? '',
    country_code: props.store.country_code,
    ninea: props.store.ninea ?? '',
    rccm: props.store.rccm ?? '',
    address: props.store.address ?? '',
    phone: props.store.phone ?? '',
    email: props.store.email ?? '',
});

function saveSettings() {
    form.patch(`/stores/${props.store.id}/settings`);
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Paramètres de facturation', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Paramètres de facturation — ${store.name}`" />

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
                    Profil de facturation
                </h1>
                <p class="mt-1 max-w-2xl text-sm text-muted-foreground">
                    Ces informations apparaissent sur les factures et les
                    documents d’avoir lorsqu’elles sont renseignées. Vérifiez
                    avec votre comptable les mentions applicables à votre
                    activité.
                    <a
                        href="https://www.dgid.sn/loi-reglement"
                        target="_blank"
                        rel="noreferrer"
                        class="font-medium text-primary underline"
                    >
                        Consulter les textes fiscaux de la DGID.
                    </a>
                </p>
            </div>
            <Link
                :href="`/stores/${store.id}`"
                class="text-sm font-medium text-primary hover:underline"
            >
                Retour au tableau de bord
            </Link>
        </header>

        <section class="w-full max-w-3xl rounded-xl border bg-card p-5 md:p-7">
            <form class="grid gap-5" @submit.prevent="saveSettings">
                <div>
                    <label
                        for="business-name"
                        class="mb-1.5 block text-sm font-medium"
                    >
                        Nom commercial ou raison sociale
                    </label>
                    <input
                        id="business-name"
                        v-model="form.business_name"
                        maxlength="255"
                        autocomplete="organization"
                        class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                    />
                    <p
                        v-if="form.errors.business_name"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.business_name }}
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            for="country-code"
                            class="mb-1.5 block text-sm font-medium"
                        >
                            Code pays
                        </label>
                        <input
                            id="country-code"
                            v-model="form.country_code"
                            required
                            minlength="2"
                            maxlength="2"
                            pattern="[A-Z]{2}"
                            placeholder="SN"
                            @input="
                                form.country_code = form.country_code
                                    .toUpperCase()
                                    .slice(0, 2)
                            "
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm uppercase"
                        />
                        <p class="mt-1 text-xs text-muted-foreground">
                            Code ISO à deux lettres — SN pour le Sénégal.
                        </p>
                        <p
                            v-if="form.errors.country_code"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.country_code }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="ninea"
                            class="mb-1.5 block text-sm font-medium"
                        >
                            NINEA
                        </label>
                        <input
                            id="ninea"
                            v-model="form.ninea"
                            maxlength="50"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="form.errors.ninea"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.ninea }}
                        </p>
                    </div>
                </div>

                <div>
                    <label for="rccm" class="mb-1.5 block text-sm font-medium">
                        RCCM
                    </label>
                    <input
                        id="rccm"
                        v-model="form.rccm"
                        maxlength="100"
                        class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                    />
                    <p
                        v-if="form.errors.rccm"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.rccm }}
                    </p>
                </div>

                <div>
                    <label
                        for="business-address"
                        class="mb-1.5 block text-sm font-medium"
                    >
                        Adresse
                    </label>
                    <textarea
                        id="business-address"
                        v-model="form.address"
                        rows="3"
                        maxlength="2000"
                        autocomplete="street-address"
                        class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                    ></textarea>
                    <p
                        v-if="form.errors.address"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.address }}
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            for="business-phone"
                            class="mb-1.5 block text-sm font-medium"
                        >
                            Téléphone
                        </label>
                        <input
                            id="business-phone"
                            v-model="form.phone"
                            type="tel"
                            maxlength="40"
                            autocomplete="tel"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="form.errors.phone"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.phone }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="business-email"
                            class="mb-1.5 block text-sm font-medium"
                        >
                            Courriel
                        </label>
                        <input
                            id="business-email"
                            v-model="form.email"
                            type="email"
                            maxlength="255"
                            autocomplete="email"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="form.errors.email"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.email }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t pt-5">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-50"
                    >
                        {{
                            form.processing
                                ? 'Enregistrement…'
                                : 'Enregistrer le profil'
                        }}
                    </button>
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-sm text-emerald-700"
                    >
                        Profil enregistré.
                    </p>
                </div>
            </form>
        </section>
    </main>
</template>
