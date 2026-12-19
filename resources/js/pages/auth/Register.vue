<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';
import { ref } from 'vue';

const props = defineProps<{
    passwordRules: string;
    plans: Array<{
        id: number;
        name: string;
        description: string | null;
        monthly_price: string | number;
        currency: string;
        period_unit: 'day' | 'month';
        period_count: number;
        product_limit: number | null;
        member_limit: number | null;
    }>;
}>();

const selectedPlanId = ref<number | null>(props.plans[0]?.id ?? null);

function formatPeriod(plan: (typeof props.plans)[number]): string {
    const unit = plan.period_unit === 'day' ? 'jour' : 'mois';

    return `${plan.period_count} ${unit}${plan.period_count > 1 ? 's' : ''}`;
}

defineOptions({
    layout: {
        title: 'Create an account',
        description: 'Enter your details below to create your account',
        wide: true,
    },
});
</script>

<template>
    <Head title="Register" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="mx-auto flex w-full flex-col gap-6"
    >
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    v-focus
                    autocomplete="name"
                    name="name"
                    placeholder="Full name"
                    class="focus-visible:border-emerald-600 focus-visible:ring-emerald-500/30"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    autocomplete="email"
                    name="email"
                    placeholder="email@example.com"
                    class="focus-visible:border-emerald-600 focus-visible:ring-emerald-500/30"
                />
                <InputError :message="errors.email" />
            </div>

            <fieldset class="grid gap-3 lg:col-span-2">
                <legend class="text-sm font-medium">
                    Choisissez votre offre
                </legend>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <label
                        v-for="plan in plans"
                        :key="plan.id"
                        class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition hover:border-emerald-600"
                        :class="
                            selectedPlanId === plan.id
                                ? 'border-emerald-600 bg-emerald-50/60 ring-1 ring-emerald-600 dark:bg-emerald-950/20'
                                : ''
                        "
                    >
                        <input
                            v-model="selectedPlanId"
                            type="radio"
                            name="subscription_plan_id"
                            :value="plan.id"
                            required
                            class="mt-1 accent-emerald-700"
                        />
                        <span class="grid flex-1 gap-3">
                            <span
                                class="flex flex-wrap items-start justify-between gap-2"
                            >
                                <span class="grid gap-1">
                                    <span class="font-semibold">{{
                                        plan.name
                                    }}</span>
                                    <span class="text-sm text-muted-foreground">
                                        {{
                                            plan.description ||
                                            'No description provided.'
                                        }}
                                    </span>
                                </span>
                                <span class="text-right">
                                    <span class="block text-lg font-bold">
                                        {{
                                            Number(plan.monthly_price) === 0
                                                ? 'Gratuit'
                                                : `${Number(plan.monthly_price).toLocaleString('fr-FR')} ${plan.currency}`
                                        }}
                                    </span>
                                    <span class="text-xs text-muted-foreground">
                                        {{ formatPeriod(plan) }}
                                    </span>
                                </span>
                            </span>

                            <span
                                class="grid gap-2 border-t pt-3 text-sm text-muted-foreground"
                            >
                                <span
                                    class="flex items-center justify-between gap-3"
                                >
                                    <span>Produits</span>
                                    <span class="font-medium text-foreground">
                                        {{
                                            plan.product_limit === null
                                                ? 'Illimités'
                                                : `Jusqu’à ${plan.product_limit}`
                                        }}
                                    </span>
                                </span>
                                <span
                                    class="flex items-center justify-between gap-3"
                                >
                                    <span>Membres de l’équipe</span>
                                    <span class="font-medium text-foreground">
                                        {{
                                            plan.member_limit === null
                                                ? 'Illimités'
                                                : `Jusqu’à ${plan.member_limit}`
                                        }}
                                    </span>
                                </span>
                                <span
                                    v-if="Number(plan.monthly_price) > 0"
                                    class="border-t pt-2"
                                >
                                    Paiement unique, sans renouvellement
                                    automatique
                                </span>
                                <span v-else class="border-t pt-2">
                                    Essai gratuit de {{ formatPeriod(plan) }} à
                                    partir de la création de votre première
                                    boutique
                                </span>
                            </span>
                        </span>
                    </label>
                </div>
                <p v-if="!plans.length" class="text-sm text-destructive">
                    Aucune offre n’est disponible pour le moment.
                </p>
                <InputError :message="errors.subscription_plan_id" />
            </fieldset>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
                    autocomplete="new-password"
                    name="password"
                    placeholder="Password"
                    :passwordrules="passwordRules"
                    class="focus-visible:border-emerald-600 focus-visible:ring-emerald-500/30"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    autocomplete="new-password"
                    name="password_confirmation"
                    placeholder="Confirm password"
                    :passwordrules="passwordRules"
                    class="focus-visible:border-emerald-600 focus-visible:ring-emerald-500/30"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full bg-emerald-700 text-white shadow-sm shadow-emerald-900/10 hover:bg-emerald-800 focus-visible:ring-emerald-500/30 dark:bg-emerald-600 dark:hover:bg-emerald-700"
                :disabled="processing || !plans.length"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Create account
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            Already have an account?
            <TextLink :href="login()" class="underline underline-offset-4"
                >Log in</TextLink
            >
        </div>
    </Form>
</template>
