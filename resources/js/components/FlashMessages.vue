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
            class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
        >
            {{ flash.success }}
        </div>
        <div
            v-if="flash.error"
            class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
        >
            {{ flash.error }}
        </div>
    </div>
</template>
