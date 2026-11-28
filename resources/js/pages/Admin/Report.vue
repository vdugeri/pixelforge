<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { formatDateTime, formatNanoUsd, formatTokens } from '@/lib/money';
import type { AdminReport } from '@/types/domain';

const props = defineProps<{
    report: AdminReport;
    range: { from: string; to: string };
}>();

const from = ref(props.range.from);
const to = ref(props.range.to);

const reconciled = computed(
    () =>
        props.report.reconciliation.provider_cost_delta_nano_usd === 0 &&
        props.report.reconciliation.tokens_match &&
        props.report.reconciliation.missing_usage_days.length === 0,
);

function applyRange(): void {
    router.get(
        '/admin/report',
        { from: from.value, to: to.value },
        { preserveState: true, preserveScroll: true },
    );
}

function refreshUsage(): void {
    router.post('/admin/report/refresh', {}, { preserveScroll: true });
}

type TokenKey = keyof AdminReport['tokens']['usage'];

function tokenDelta(key: TokenKey): string {
    const delta = props.report.tokens.usage[key] - props.report.tokens.local[key];

    if (delta === 0) {
        return '0';
    }

    return `${delta > 0 ? '+' : '-'}${formatTokens(Math.abs(delta))}`;
}
</script>

<template>
    <Head title="Admin report" />

    <AppLayout>
        <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Admin report
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Revenue we charged, provider cost from
                    <code class="rounded bg-slate-100 px-1 py-0.5 text-xs">GET /v1/usage</code>,
                    and profit — by UTC completion day and by user.
                </p>
            </div>

            <div class="flex flex-wrap items-end gap-2">
                <label class="text-xs font-medium text-slate-500">
                    From
                    <input
                        v-model="from"
                        type="date"
                        class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                    />
                </label>
                <label class="text-xs font-medium text-slate-500">
                    To
                    <input
                        v-model="to"
                        type="date"
                        class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                    />
                </label>
                <button
                    type="button"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                    @click="applyRange"
                >
                    Apply
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    @click="refreshUsage"
                >
                    Refresh usage
                </button>
            </div>
        </div>

        <div
            class="mb-6 rounded-xl border px-4 py-3 text-sm"
            :class="
                reconciled
                    ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
                    : 'border-amber-200 bg-amber-50 text-amber-900'
            "
        >
            <p class="font-semibold">
                {{
                    reconciled
                        ? 'Reconciled: our records match Pixelforge usage.'
                        : 'Reconciliation needs attention.'
                }}
            </p>
            <p class="mt-1 text-xs">
                Provider-cost delta for the current key (local − usage):
                {{
                    formatNanoUsd(
                        report.reconciliation.provider_cost_delta_nano_usd,
                        { signed: true },
                    )
                }}.
                Tokens {{ report.reconciliation.tokens_match ? 'match' : 'differ' }}.
                <span
                    v-if="report.reconciliation.missing_usage_days.length > 0"
                >
                    Missing usage days with local generations:
                    {{ report.reconciliation.missing_usage_days.join(', ') }}.
                </span>
                <span v-if="report.reconciliation.other_keys.generations > 0">
                    {{ report.reconciliation.other_keys.generations }} generation(s)
                    from other API keys
                    ({{ formatNanoUsd(report.reconciliation.other_keys.provider_cost_nano_usd) }})
                    are included in profit but excluded from reconciliation.
                </span>
                Key {{ report.reconciliation.current_key_fingerprint ?? 'not configured' }}.
                Last usage sync:
                {{ formatDateTime(report.last_synced_at) }}.
            </p>
        </div>

        <div
            class="mb-6 rounded-xl border px-4 py-3 text-sm"
            :class="
                report.integration.webhook_healthy
                    ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
                    : 'border-rose-200 bg-rose-50 text-rose-900'
            "
        >
            <p class="font-semibold">
                {{
                    report.integration.webhook_healthy
                        ? 'Webhook delivery looks healthy.'
                        : 'Webhooks have gone silent for the current key.'
                }}
            </p>
            <p class="mt-1 text-xs">
                Key {{ report.integration.key_fingerprint ?? 'not configured' }} ·
                events (24h): {{ report.integration.events_last_24h }} ·
                generations with events:
                {{ report.integration.generations_with_events_last_24h }}/{{
                    report.integration.generations_last_24h
                }} ·
                last event: {{ formatDateTime(report.integration.last_event_received_at) }}.
            </p>
            <p class="mt-1 text-xs">
                Dashboard webhook URL should be
                <code class="rounded bg-white/60 px-1 py-0.5">{{
                    report.integration.expected_webhook_url ?? '—'
                }}</code>.
            </p>
            <p v-if="!report.integration.webhook_healthy" class="mt-1 text-xs">
                The newest generation
                ({{ formatDateTime(report.integration.latest_generation_at) }})
                has no provider event at or after it. Check that the dashboard key
                matches PIXELFORGE_API_KEY, that its webhook URL matches the URL
                above, then send a test event.
            </p>
        </div>

        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">
                    Revenue
                </p>
                <p class="mt-2 text-xl font-bold text-slate-900">
                    <MoneyAmount :amount="report.totals.revenue_nano_usd" />
                </p>
                <p class="text-xs text-slate-500">charged to users</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">
                    Provider cost
                </p>
                <p class="mt-2 text-xl font-bold text-slate-900">
                    <MoneyAmount
                        :amount="report.totals.provider_cost_usage_nano_usd"
                    />
                </p>
                <p class="text-xs text-slate-500">from GET /v1/usage</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">
                    Local provider cost
                </p>
                <p class="mt-2 text-xl font-bold text-slate-900">
                    <MoneyAmount
                        :amount="report.totals.provider_cost_local_nano_usd"
                    />
                </p>
                <p class="text-xs text-slate-500">from generation records</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">
                    Profit
                </p>
                <p class="mt-2 text-xl font-bold text-slate-900">
                    <MoneyAmount :amount="report.totals.profit_nano_usd" />
                </p>
                <p class="text-xs text-slate-500">
                    margin
                    {{
                        report.totals.margin_percent === null
                            ? '—'
                            : `${report.totals.margin_percent}%`
                    }}
                </p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">
                    Generations
                </p>
                <p class="mt-2 text-xl font-bold text-slate-900">
                    {{ formatTokens(report.totals.generations_usage) }}
                </p>
                <p class="text-xs text-slate-500">
                    usage / {{ formatTokens(report.totals.generations_local) }}
                    local
                </p>
            </div>
        </div>

        <section class="mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-800">By day (UTC)</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Date</th>
                            <th class="px-4 py-3 text-right font-semibold">Revenue</th>
                            <th class="px-4 py-3 text-right font-semibold">Provider (usage)</th>
                            <th class="px-4 py-3 text-right font-semibold">Provider (local, this key)</th>
                            <th class="px-4 py-3 text-right font-semibold">Delta</th>
                            <th class="px-4 py-3 text-right font-semibold">Profit</th>
                            <th class="px-4 py-3 text-right font-semibold">Gens</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="day in report.days"
                            :key="day.date"
                            :class="day.is_current_day ? 'bg-indigo-50/40' : ''"
                        >
                            <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-800">
                                {{ day.date }}
                                <span
                                    v-if="day.is_current_day"
                                    class="ml-1 rounded bg-indigo-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-indigo-700"
                                >
                                    Today
                                </span>
                                <span
                                    v-if="!day.has_usage"
                                    class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-amber-700"
                                >
                                    No usage
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount :amount="day.revenue_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount
                                    :amount="day.provider_cost_usage_nano_usd"
                                    muted
                                />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount
                                    :amount="day.provider_cost_local_current_key_nano_usd"
                                    muted
                                />
                            </td>
                            <td
                                class="px-4 py-3 text-right font-medium"
                                :class="
                                    day.provider_cost_delta_nano_usd === 0
                                        ? 'text-slate-400'
                                        : 'text-amber-700'
                                "
                            >
                                <MoneyAmount
                                    :amount="day.provider_cost_delta_nano_usd"
                                    signed
                                />
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-slate-800">
                                <MoneyAmount :amount="day.profit_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right text-slate-600">
                                {{ day.generations_usage }} /
                                {{ day.generations_local_current_key }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-if="report.reconciliation.other_keys.generations > 0"
                class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500"
            >
                Other API keys: {{ report.reconciliation.other_keys.generations }}
                generation(s) costing
                {{ formatNanoUsd(report.reconciliation.other_keys.provider_cost_nano_usd) }}
                (counted in profit, excluded from this key's reconciliation).
            </p>
        </section>

        <section class="mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-800">By user</h2>
            </div>
            <div v-if="report.per_user.length === 0" class="px-6 py-8 text-center text-sm text-slate-500">
                No charged generations in this range.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">User</th>
                            <th class="px-4 py-3 text-right font-semibold">Revenue</th>
                            <th class="px-4 py-3 text-right font-semibold">Provider cost</th>
                            <th class="px-4 py-3 text-right font-semibold">Profit</th>
                            <th class="px-4 py-3 text-right font-semibold">Generations</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="user in report.per_user" :key="user.user_id">
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-800">{{ user.name }}</p>
                                <p class="text-xs text-slate-400">{{ user.email }}</p>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount :amount="user.revenue_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount
                                    :amount="user.provider_cost_nano_usd"
                                    muted
                                />
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-slate-800">
                                <MoneyAmount :amount="user.profit_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right text-slate-600">
                                {{ user.generations }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-semibold text-slate-800">
                Token reconciliation
            </h2>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="py-2 pr-4 font-semibold">Token type</th>
                            <th class="py-2 pr-4 text-right font-semibold">Pixelforge usage</th>
                            <th class="py-2 pr-4 text-right font-semibold">Local records</th>
                            <th class="py-2 text-right font-semibold">Delta</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="key in [
                                'input_text_tokens',
                                'input_image_tokens',
                                'output_tokens',
                                'reasoning_tokens',
                                'total_tokens',
                            ] as const"
                            :key="key"
                        >
                            <td class="py-2 pr-4 text-slate-600">
                                {{ key.replaceAll('_', ' ') }}
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums text-slate-800">
                                {{ formatTokens(report.tokens.usage[key]) }}
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums text-slate-800">
                                {{ formatTokens(report.tokens.local[key]) }}
                            </td>
                            <td
                                class="py-2 text-right tabular-nums font-medium"
                                :class="
                                    report.tokens.usage[key] === report.tokens.local[key]
                                        ? 'text-slate-400'
                                        : 'text-amber-700'
                                "
                            >
                                {{ tokenDelta(key) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-slate-400">
                A zero delta in every row means our per-generation token records
                for the current key match Pixelforge’s daily usage report for
                this range.
            </p>
        </section>
    </AppLayout>
</template>
