<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { dashboard } from '@/routes';

const props = defineProps<{
    invitation: {
        token: string;
        storeName: string;
        role: 'manager' | 'staff';
        email: string;
    };
}>();

const form = useForm({});

function acceptInvitation() {
    form.post(`/store-invitations/${props.invitation.token}`);
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Invitation', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Accepter une invitation — Vendora" />

    <div class="flex flex-1 items-center justify-center p-6">
        <section
            class="w-full max-w-lg rounded-2xl border bg-card p-8 text-center shadow-sm"
        >
            <span
                class="mx-auto flex size-12 items-center justify-center rounded-full bg-primary/10 text-lg font-bold text-primary"
                >V</span
            >
            <p class="mt-5 text-sm font-medium text-muted-foreground">
                Invitation Vendora
            </p>
            <h1 class="mt-2 text-2xl font-semibold">
                Rejoindre {{ invitation.storeName }}
            </h1>
            <p class="mt-3 text-sm leading-6 text-muted-foreground">
                Vous êtes invité(e) en tant que
                {{
                    invitation.role === 'manager'
                        ? 'gestionnaire'
                        : 'membre de l’équipe'
                }}
                avec l’adresse {{ invitation.email }}.
            </p>
            <p
                v-if="
                    form.errors['email' as keyof typeof form.errors] ||
                    form.errors['subscription' as keyof typeof form.errors]
                "
                class="mt-4 rounded-lg bg-amber-500/10 p-3 text-sm text-amber-800"
            >
                {{
                    form.errors['email' as keyof typeof form.errors] ||
                    form.errors['subscription' as keyof typeof form.errors]
                }}
            </p>
            <form class="mt-6" @submit.prevent="acceptInvitation">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                >
                    {{
                        form.processing
                            ? 'Acceptation…'
                            : 'Accepter et rejoindre la boutique'
                    }}
                </button>
            </form>
            <Link
                :href="dashboard()"
                class="mt-4 inline-block text-sm text-muted-foreground hover:text-foreground"
                >Retour à mes boutiques</Link
            >
        </section>
    </div>
</template>
