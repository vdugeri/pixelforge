<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { formatDateTime, formatNanoUsd } from '@/lib/money';
import type { Balance, LedgerEntry } from '@/types/domain';

const props = defineProps<{
    balance: Balance;
    presets: number[];
    entries: LedgerEntry[];
}>();

const form = useForm({
    amount_nano_usd: props.presets[0] ?? 5_000_000_000,
});

const typeLabel: Record<LedgerEntry['type'], string> = {
    generation_charge: 'Generation',
    credit_purchase: 'Credit purchase',
    adjustment: 'Adjustment',
};

function purchase(): void {
    form.post('/credits/purchase', { preserveScroll: true });
}
</script>

<template>
    <Head title="Credits" />

    <AppLayout>
        <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Credits
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Credits are US dollars. Top-ups are fake purchases for this
                    demo — no payment is taken.
                </p>
            </div>
            <Link
                href="/generations/create"
                class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
            >
                Create an image
            </Link>
        </div>

        <div class="grid gap-6 lg:grid-cols-[360px_minmax(0,1fr)]">
            <section class="space-y-4">
                <div
                    class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
                >
                    <p class="text-sm font-semibold text-slate-800">
                        Available balance
                    </p>
                    <p class="mt-2 text-3xl font-bold tracking-tight text-slate-900">
                        {{ formatNanoUsd(balance.available_nano_usd) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        Balance {{ formatNanoUsd(balance.balance_nano_usd) }} ·
                        active holds are reserved for queued generations.
                    </p>
                </div>

                <form
                    class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
                    @submit.prevent="purchase"
                >
                    <p class="text-sm font-semibold text-slate-800">
                        Buy demo credits
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        Pick an amount. This is a fake purchase and is recorded
                        in your ledger.
                    </p>

                    <div class="mt-4 grid gap-2">
                        <label
                            v-for="preset in presets"
                            :key="preset"
                            class="flex cursor-pointer items-center justify-between rounded-xl border px-4 py-3 text-sm transition"
                            :class="
                                form.amount_nano_usd === preset
                                    ? 'border-indigo-300 bg-indigo-50 ring-2 ring-indigo-100'
                                    : 'border-slate-200 hover:border-slate-300'
                            "
                        >
                            <input
                                v-model="form.amount_nano_usd"
                                type="radio"
                                name="amount"
                                :value="preset"
                                class="sr-only"
                            />
                            <span class="font-semibold text-slate-900">
                                {{ formatNanoUsd(preset) }}
                            </span>
                            <span class="text-xs text-slate-500">demo</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="mt-4 w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{
                            form.processing
                                ? 'Adding credits…'
                                : `Add ${formatNanoUsd(form.amount_nano_usd)}`
                        }}
                    </button>
                </form>

                <div
                    class="rounded-2xl border border-dashed border-slate-300 bg-slate-100/60 p-4 text-xs text-slate-500"
                >
                    <p class="font-semibold text-slate-600">How credit works</p>
                    <p class="mt-1">
                        Submitting a generation reserves the estimated maximum.
                        When it succeeds we charge the actual amount; when it
                        fails the reservation is released and you pay nothing.
                    </p>
                </div>
            </section>

            <section
                class="rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
                <div class="border-b border-slate-100 px-6 py-4">
                    <h2 class="text-sm font-semibold text-slate-800">
                        Ledger
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Every charge and purchase, newest first.
                    </p>
                </div>

                <div v-if="entries.length === 0" class="px-6 py-10 text-center">
                    <p class="text-sm text-slate-500">
                        No ledger entries yet. Buy credits or generate an image.
                    </p>
                </div>

                <ul v-else class="divide-y divide-slate-100">
                    <li
                        v-for="entry in entries"
                        :key="entry.id"
                        class="flex items-center justify-between gap-4 px-6 py-3.5"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-slate-800">
                                {{ entry.description }}
                            </p>
                            <p class="text-xs text-slate-400">
                                {{ typeLabel[entry.type] }} ·
                                {{ formatDateTime(entry.created_at) }}
                            </p>
                        </div>
                        <MoneyAmount
                            :amount="entry.amount_nano_usd"
                            signed
                            :class="
                                entry.amount_nano_usd < 0
                                    ? 'font-semibold text-rose-600'
                                    : 'font-semibold text-emerald-600'
                            "
                        />
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
