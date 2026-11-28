<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
</script>

<template>
    <div
        v-if="flash.success || flash.error"
        class="mb-6 space-y-3"
        role="status"
        aria-live="polite"
    >
        <div
            v-if="flash.success"
            class="rounded-xl border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200"
        >
            {{ flash.success }}
        </div>
        <div
            v-if="flash.error"
            class="rounded-xl border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200"
        >
            {{ flash.error }}
        </div>
    </div>
</template>
