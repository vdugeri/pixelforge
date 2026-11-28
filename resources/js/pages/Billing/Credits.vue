<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { formatNanoUsd, formatUsd } from '@/lib/money';
import type { Balance, LedgerEntry } from '@/types/domain';

const props = defineProps<{
    balance: Balance;
    presets: number[];
    entries: LedgerEntry[];
}>();

const form = useForm({
    amount_nano_usd: props.presets[0] ?? 5_000_000_000,
});

const reserved = computed(
    () => props.balance.balance_nano_usd - props.balance.available_nano_usd,
);

const typeLabel: Record<LedgerEntry['type'], string> = {
    generation_charge: 'Generation',
    credit_purchase: 'Credit purchase',
    adjustment: 'Adjustment',
};

function purchase(): void {
    form.post('/credits/purchase', { preserveScroll: true });
}

function dayLabel(iso: string | null): string {
    if (!iso) {
        return 'Earlier';
    }

    const date = new Date(iso);
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    if (date.toDateString() === today.toDateString()) {
        return 'Today';
    }

    if (date.toDateString() === yesterday.toDateString()) {
        return 'Yesterday';
    }

    return new Intl.DateTimeFormat('en-US', { dateStyle: 'medium' }).format(date);
}

function timeLabel(iso: string | null): string {
    return iso
        ? new Intl.DateTimeFormat('en-US', { timeStyle: 'short' }).format(new Date(iso))
        : '';
}

// Entries arrive newest first; keep that order and group neighbours by day.
const groups = computed(() => {
    const result: { label: string; entries: LedgerEntry[] }[] = [];

    for (const entry of props.entries) {
        const label = dayLabel(entry.created_at);
        const last = result[result.length - 1];

        if (last && last.label === label) {
            last.entries.push(entry);
        } else {
            result.push({ label, entries: [entry] });
        }
    }

    return result;
});
</script>

<template>
    <Head title="Credits" />

    <AppLayout>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="page-title">Credits</h1>
                <p class="muted mt-1">
                    Credits are US dollars. Top-ups are fake purchases for this
                    demo; no payment is taken.
                </p>
            </div>
            <Link href="/studio" class="btn btn-secondary">Back to Studio</Link>
        </div>

        <div class="grid gap-6 lg:grid-cols-[360px_minmax(0,1fr)]">
            <section class="space-y-4">
                <div class="surface p-6">
                    <p class="eyebrow">Available</p>
                    <p
                        class="mt-2 text-4xl font-bold tabular-nums tracking-tight text-white"
                        :title="formatNanoUsd(balance.available_nano_usd)"
                    >
                        {{ formatUsd(balance.available_nano_usd) }}
                    </p>
                    <dl class="mt-4 space-y-1.5 border-t border-white/10 pt-4 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-400">Balance</dt>
                            <dd class="tabular-nums text-zinc-100">
                                {{ formatUsd(balance.balance_nano_usd) }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-400">Reserved for queued work</dt>
                            <dd class="tabular-nums text-zinc-100">
                                −{{ formatUsd(reserved) }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <form class="surface p-6" @submit.prevent="purchase">
                    <h2 class="section-title">Add demo credit</h2>
                    <p class="muted mt-1">
                        Pick an amount. It is recorded in your ledger.
                    </p>

                    <fieldset class="mt-4">
                        <legend class="sr-only">Amount</legend>
                        <div class="grid grid-cols-3 gap-2">
                            <label
                                v-for="preset in presets"
                                :key="preset"
                                class="cursor-pointer rounded-xl border px-3 py-3 text-center text-sm font-semibold transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-white"
                                :class="
                                    form.amount_nano_usd === preset
                                        ? 'border-white/60 bg-white/10 text-white'
                                        : 'border-white/10 text-zinc-300 hover:border-white/30'
                                "
                            >
                                <input
                                    v-model="form.amount_nano_usd"
                                    type="radio"
                                    name="amount"
                                    :value="preset"
                                    class="sr-only"
                                />
                                {{ formatUsd(preset, { minDecimals: 0, maxDecimals: 0 }) }}
                            </label>
                        </div>
                    </fieldset>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="btn btn-primary mt-4 w-full"
                    >
                        {{
                            form.processing
                                ? 'Adding credit…'
                                : `Add ${formatUsd(form.amount_nano_usd)}`
                        }}
                    </button>
                </form>

                <div class="rounded-2xl border border-dashed border-white/15 p-4 text-xs text-zinc-500">
                    <p class="font-semibold text-zinc-300">How credit works</p>
                    <p class="mt-1">
                        Submitting a generation reserves its maximum price. When it
                        succeeds you are charged the actual amount; when it fails
                        the reservation is released and you pay nothing.
                    </p>
                </div>
            </section>

            <section class="surface">
                <div class="border-b border-white/10 px-6 py-4">
                    <h2 class="section-title">Activity</h2>
                    <p class="mt-0.5 text-xs text-zinc-500">
                        Every charge and top-up, newest first.
                    </p>
                </div>

                <div v-if="entries.length === 0" class="px-6 py-12 text-center">
                    <p class="muted">
                        Nothing yet. Add credit or generate an image.
                    </p>
                </div>

                <div v-else>
                    <div v-for="group in groups" :key="group.label">
                        <p class="eyebrow border-b border-white/5 bg-zinc-950/40 px-6 py-2">
                            {{ group.label }}
                        </p>
                        <ul class="divide-y divide-white/5">
                            <li
                                v-for="entry in group.entries"
                                :key="entry.id"
                                class="flex items-center gap-4 px-6 py-3.5"
                            >
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-full text-sm font-bold"
                                    :class="
                                        entry.amount_nano_usd < 0
                                            ? 'bg-white/10 text-zinc-300'
                                            : 'bg-emerald-400/10 text-emerald-300'
                                    "
                                    aria-hidden="true"
                                >
                                    {{ entry.amount_nano_usd < 0 ? '−' : '+' }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-zinc-100">
                                        {{ entry.description }}
                                    </p>
                                    <p class="text-xs text-zinc-500">
                                        {{ typeLabel[entry.type] }} ·
                                        {{ timeLabel(entry.created_at) }}
                                    </p>
                                </div>
                                <MoneyAmount
                                    :amount="entry.amount_nano_usd"
                                    signed
                                    class="shrink-0 text-sm font-semibold"
                                    :class="
                                        entry.amount_nano_usd < 0
                                            ? '!text-zinc-100'
                                            : '!text-emerald-300'
                                    "
                                />
                            </li>
                        </ul>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
