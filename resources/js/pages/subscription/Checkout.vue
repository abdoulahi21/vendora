<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

defineProps<{
    plan: {
        name: string;
        description: string | null;
        price: string | number;
        currency: string;
        period_unit: 'day' | 'month';
        period_count: number;
    };
    cancelled: boolean;
    test_mode: boolean;
    errors?: Record<string, string>;
}>();

const form = useForm({ recurring_consent: false });

function periodLabel(unit: 'day' | 'month', count: number): string {
    const label = unit === 'day' ? 'jour' : 'mois';

    return `${count} ${label}${count > 1 ? 's' : ''}`;
}
</script>

<template>
    <Head title="Paiement du forfait — Vendora" />

    <main class="flex min-h-[70vh] items-center justify-center p-4">
        <section
            class="w-full max-w-lg rounded-2xl border bg-card p-6 shadow-sm sm:p-8"
        >
            <p class="text-sm font-medium text-emerald-700">
                Vendora · Abonnement
            </p>
            <h1 class="mt-2 text-2xl font-semibold">
                Finalisez votre inscription
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Le paiement est traité sur la page sécurisée Stripe. Après
                confirmation, vous pourrez créer votre première boutique.
            </p>

            <div class="mt-6 rounded-xl border bg-muted/30 p-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="font-semibold">{{ plan.name }}</h2>
                        <p
                            v-if="plan.description"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{ plan.description }}
                        </p>
                    </div>
                    <p class="text-lg font-bold whitespace-nowrap">
                        {{ Number(plan.price).toLocaleString('fr-FR') }}
                        {{ plan.currency }}
                    </p>
                </div>
                <p class="mt-3 text-xs text-muted-foreground">
                    Renouvellement automatique tous les
                    {{ periodLabel(plan.period_unit, plan.period_count) }},
                    jusqu’à résiliation. Vous pourrez gérer ou résilier
                    l’abonnement depuis votre espace client Stripe.
                </p>
            </div>

            <label class="mt-5 flex items-start gap-3 text-sm leading-6">
                <input
                    v-model="form.recurring_consent"
                    type="checkbox"
                    required
                    class="mt-1 size-4 rounded border-input accent-primary"
                />
                <span>
                    J’accepte le prélèvement récurrent de
                    {{ Number(plan.price).toLocaleString('fr-FR') }}
                    {{ plan.currency }} tous les
                    {{ periodLabel(plan.period_unit, plan.period_count) }} et
                    comprends que je peux résilier à tout moment.
                </span>
            </label>
            <p
                v-if="
                    errors?.recurring_consent || form.errors.recurring_consent
                "
                class="mt-2 text-sm text-destructive"
            >
                {{ errors?.recurring_consent ?? form.errors.recurring_consent }}
            </p>

            <p
                v-if="test_mode"
                class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
            >
                Mode test : aucun paiement réel ne sera encaissé.
            </p>
            <p
                v-if="cancelled"
                class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
            >
                Le paiement n’a pas été terminé. Vous pouvez réessayer.
            </p>
            <p
                v-if="errors?.stripe"
                class="mt-4 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
            >
                {{ errors.stripe }}
            </p>

            <form
                class="mt-6"
                @submit.prevent="form.post('/subscription/checkout/start')"
            >
                <Button
                    type="submit"
                    class="w-full"
                    :disabled="form.processing"
                >
                    <Spinner v-if="form.processing" />
                    Continuer vers l’abonnement Stripe
                </Button>
            </form>
        </section>
    </main>
</template>
