<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <img
        src="/vendora-mark.png"
        alt=""
        draggable="false"
        :class="['rounded-md object-contain', className]"
        v-bind="$attrs"
    />
</template>
