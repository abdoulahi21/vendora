<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { dashboard } from '@/routes';

type Member = {
    id: number;
    name: string;
    email: string;
    role: 'owner' | 'manager' | 'staff';
};

type Invitation = {
    id: number;
    email: string;
    role: 'manager' | 'staff';
    expires_at: string;
};

const props = defineProps<{
    store: { id: number; name: string };
    members: Member[];
    invitations: Invitation[];
}>();

const form = useForm({
    email: '',
    role: 'staff' as 'manager' | 'staff',
});

function inviteMember() {
    form.post(`/stores/${props.store.id}/invitations`, {
        onSuccess: () => form.reset(),
    });
}

function cancelInvitation(invitationId: number) {
    router.delete(`/stores/${props.store.id}/invitations/${invitationId}`);
}

const roleLabels = {
    owner: 'Propriétaire',
    manager: 'Gestionnaire',
    staff: 'Équipe',
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Équipe', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Équipe — ${store.name}`" />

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
                    Équipe et accès
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Invitez des collaborateurs avec les permissions adaptées à
                    leur rôle.
                </p>
            </div>
            <Link
                :href="`/stores/${store.id}`"
                class="text-sm font-medium text-primary hover:underline"
                >Retour au tableau de bord</Link
            >
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div class="grid gap-6">
                <section class="rounded-xl border bg-card">
                    <div
                        class="flex items-center justify-between border-b px-5 py-4"
                    >
                        <h2 class="font-semibold">Membres</h2>
                        <span class="text-sm text-muted-foreground">{{
                            members.length
                        }}</span>
                    </div>
                    <div class="divide-y">
                        <div
                            v-for="member in members"
                            :key="member.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
                        >
                            <div>
                                <p class="font-medium">{{ member.name }}</p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ member.email }}
                                </p>
                            </div>
                            <span
                                class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                                >{{ roleLabels[member.role] }}</span
                            >
                        </div>
                    </div>
                </section>

                <section class="rounded-xl border bg-card">
                    <div
                        class="flex items-center justify-between border-b px-5 py-4"
                    >
                        <h2 class="font-semibold">Invitations en attente</h2>
                        <span class="text-sm text-muted-foreground">{{
                            invitations.length
                        }}</span>
                    </div>
                    <div v-if="invitations.length" class="divide-y">
                        <div
                            v-for="invitation in invitations"
                            :key="invitation.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
                        >
                            <div>
                                <p class="font-medium">
                                    {{ invitation.email }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ roleLabels[invitation.role] }} · expire
                                    le
                                    {{
                                        new Date(
                                            invitation.expires_at,
                                        ).toLocaleDateString('fr-FR')
                                    }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="rounded-lg border px-3 py-2 text-xs font-medium text-muted-foreground hover:border-destructive hover:text-destructive"
                                @click="cancelInvitation(invitation.id)"
                            >
                                Annuler
                            </button>
                        </div>
                    </div>
                    <p v-else class="px-5 py-8 text-sm text-muted-foreground">
                        Aucune invitation en attente.
                    </p>
                </section>
            </div>

            <section class="rounded-xl border bg-card p-5">
                <h2 class="font-semibold">Inviter un collaborateur</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Le lien d’invitation expire après 7 jours.
                </p>
                <form class="mt-5 grid gap-4" @submit.prevent="inviteMember">
                    <div>
                        <label
                            for="invite-email"
                            class="mb-1.5 block text-sm font-medium"
                            >Adresse courriel</label
                        >
                        <input
                            id="invite-email"
                            v-model="form.email"
                            type="email"
                            required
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
                    <div>
                        <label
                            for="invite-role"
                            class="mb-1.5 block text-sm font-medium"
                            >Rôle</label
                        >
                        <select
                            id="invite-role"
                            v-model="form.role"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        >
                            <option value="staff">
                                Équipe — ventes, clients et stock
                            </option>
                            <option value="manager">
                                Gestionnaire — accès complet à la boutique
                            </option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                    >
                        {{
                            form.processing ? 'Envoi…' : 'Envoyer l’invitation'
                        }}
                    </button>
                </form>
            </section>
        </div>
    </div>
</template>
