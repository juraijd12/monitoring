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
        src="/brand/aiyu-logo.png"
        alt="AIYU Builders"
        :class="['rounded-md object-contain', className]"
        v-bind="$attrs"
    />
</template>
