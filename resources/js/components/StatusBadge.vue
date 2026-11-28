<script setup lang="ts">
import { computed } from 'vue';
import type { GenerationStatus } from '@/types/domain';

const props = defineProps<{ status: GenerationStatus }>();

const styles = computed(() => {
    switch (props.status) {
        case 'processing':
            return 'bg-amber-50 text-amber-800 ring-amber-200';
        case 'succeeded':
            return 'bg-emerald-50 text-emerald-800 ring-emerald-200';
        case 'failed':
            return 'bg-rose-50 text-rose-800 ring-rose-200';
        default:
            return 'bg-slate-100 text-slate-700 ring-slate-200';
    }
});

const label = computed(
    () => props.status.charAt(0).toUpperCase() + props.status.slice(1),
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset"
        :class="styles"
    >
        <span
            class="h-1.5 w-1.5 rounded-full"
            :class="{
                'animate-pulse bg-amber-500': status === 'processing',
                'bg-emerald-500': status === 'succeeded',
                'bg-rose-500': status === 'failed',
                'bg-slate-400': status === 'queued',
            }"
        />
        {{ label }}
    </span>
</template>
