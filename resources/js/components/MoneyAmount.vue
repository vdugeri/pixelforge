<script setup lang="ts">
import { computed } from 'vue';
import { formatNanoUsd, formatUsd } from '@/lib/money';

const props = defineProps<{
    amount: number | null | undefined;
    signed?: boolean;
    muted?: boolean;
    /** Show every nano-dollar (reconciliation); otherwise round for reading. */
    exact?: boolean;
}>();

const formatted = computed(() =>
    props.exact
        ? formatNanoUsd(props.amount, { signed: props.signed })
        : formatSigned(props.amount, props.signed),
);

function formatSigned(amount: number | null | undefined, signed?: boolean): string {
    const text = formatUsd(amount);

    return signed && amount !== null && amount !== undefined && amount > 0
        ? `+${text}`
        : text;
}

const title = computed(() =>
    props.exact || props.amount === null || props.amount === undefined
        ? undefined
        : formatNanoUsd(props.amount),
);
</script>

<template>
    <span
        class="tabular-nums"
        :class="muted ? 'text-zinc-500' : 'text-zinc-100'"
        :title="title"
    >
        {{ formatted }}
    </span>
</template>
