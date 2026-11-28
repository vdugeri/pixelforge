<script setup lang="ts">
import { computed } from 'vue';
import { formatNanoUsd } from '@/lib/money';

const props = defineProps<{
    amount: number | null | undefined;
    signed?: boolean;
    muted?: boolean;
}>();

const formatted = computed(() =>
    formatNanoUsd(props.amount, { signed: props.signed }),
);
</script>

<template>
    <span
        class="tabular-nums"
        :class="muted ? 'text-slate-500' : 'text-slate-900'"
    >
        {{ formatted }}
    </span>
</template>
