<script setup lang="ts">
import type { LinkComponentBaseProps, Method } from '@inertiajs/core';
import { Link } from '@inertiajs/vue3';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    href: LinkComponentBaseProps['href'];
    tabindex?: number;
    method?: Method;
    as?: string;
    class?: HTMLAttributes['class'];
};

defineOptions({ inheritAttrs: false });

const props = defineProps<Props>();
</script>

<template>
    <Link
        :href="href"
        :tabindex="tabindex"
        :method="method"
        :as="as"
        :class="
            cn(
                'text-emerald-700 underline decoration-emerald-300 underline-offset-4 transition-colors duration-300 ease-out hover:text-emerald-800 hover:decoration-current dark:text-emerald-300 dark:decoration-emerald-800 dark:hover:text-emerald-200',
                props.class,
            )
        "
        v-bind="$attrs"
    >
        <slot />
    </Link>
</template>
