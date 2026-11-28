<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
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

const tokenKeys: TokenKey[] = [
    'input_text_tokens',
    'input_image_tokens',
    'output_tokens',
    'reasoning_tokens',
    'total_tokens',
];

function tokenDelta(key: TokenKey): string {
    const delta = props.report.tokens.usage[key] - props.report.tokens.local[key];

    if (delta === 0) {
        return '0';
    }

    return `${delta > 0 ? '+' : '-'}${formatTokens(Math.abs(delta))}`;
}

// Most of a 30-day range is usually empty; hide those rows unless asked.
const hideEmpty = ref(true);

const visibleDays = computed(() =>
    hideEmpty.value
        ? props.report.days.filter(
              (day) =>
                  day.is_current_day ||
                  day.revenue_nano_usd !== 0 ||
                  day.provider_cost_usage_nano_usd !== 0 ||
                  day.provider_cost_local_current_key_nano_usd !== 0 ||
                  day.provider_cost_delta_nano_usd !== 0 ||
                  day.generations_usage !== 0 ||
                  day.generations_local_current_key !== 0,
          )
        : props.report.days,
);
const hiddenDayCount = computed(
    () => props.report.days.length - visibleDays.value.length,
);

const th = 'px-4 py-3 font-semibold';
const kpiLabel = 'eyebrow';
</script>

<template>
    <Head title="Admin report" />

    <AdminLayout>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="page-title">Report</h1>
                <p class="muted mt-1">
                    Revenue we charged, provider cost from
                    <code class="rounded bg-white/10 px-1 py-0.5 text-xs">GET /v1/usage</code>,
                    and profit, by UTC completion day and by user.
                </p>
            </div>

            <div class="flex flex-wrap items-end gap-2">
                <label class="text-xs font-medium text-zinc-500">
                    From
                    <input v-model="from" type="date" class="field mt-1 block" />
                </label>
                <label class="text-xs font-medium text-zinc-500">
                    To
                    <input v-model="to" type="date" class="field mt-1 block" />
                </label>
                <button type="button" class="btn btn-primary" @click="applyRange">
                    Apply
                </button>
                <button type="button" class="btn btn-secondary" @click="refreshUsage">
                    Refresh usage
                </button>
            </div>
        </div>

        <!-- Health first: is the data trustworthy right now? -->
        <div class="mb-6 grid gap-4 lg:grid-cols-2">
            <details class="surface group" :open="!reconciled">
                <summary class="flex cursor-pointer list-none items-start gap-3 p-4">
                    <span
                        class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
                        :class="reconciled ? 'bg-emerald-400' : 'bg-amber-400'"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="section-title block">
                            {{
                                reconciled
                                    ? 'Reconciled with Pixelforge'
                                    : 'Reconciliation needs attention'
                            }}
                        </span>
                        <span class="mt-0.5 block text-xs text-zinc-400">
                            Cost delta
                            <MoneyAmount
                                :amount="report.reconciliation.provider_cost_delta_nano_usd"
                                signed
                                exact
                            />
                            · tokens
                            {{ report.reconciliation.tokens_match ? 'match' : 'differ' }}
                            · last sync {{ formatDateTime(report.last_synced_at) }}
                        </span>
                    </span>
                    <span class="text-zinc-500 transition group-open:rotate-90" aria-hidden="true">›</span>
                </summary>
                <div class="space-y-2 border-t border-white/10 p-4 text-xs text-zinc-400">
                    <p>
                        Provider-cost delta for the current key (local − usage):
                        {{
                            formatNanoUsd(report.reconciliation.provider_cost_delta_nano_usd, {
                                signed: true,
                            })
                        }}.
                    </p>
                    <p v-if="report.reconciliation.missing_usage_days.length > 0">
                        Missing usage days with local generations:
                        {{ report.reconciliation.missing_usage_days.join(', ') }}.
                    </p>
                    <p v-if="report.reconciliation.other_keys.generations > 0">
                        {{ report.reconciliation.other_keys.generations }} generation(s)
                        from other API keys
                        ({{ formatNanoUsd(report.reconciliation.other_keys.provider_cost_nano_usd) }})
                        are included in profit but excluded from reconciliation.
                    </p>
                    <p>
                        Local provider cost, all keys:
                        {{ formatNanoUsd(report.totals.provider_cost_local_nano_usd) }}.
                        Key
                        {{ report.reconciliation.current_key_fingerprint ?? 'not configured' }}.
                    </p>
                </div>
            </details>

            <details class="surface group" :open="!report.integration.webhook_healthy">
                <summary class="flex cursor-pointer list-none items-start gap-3 p-4">
                    <span
                        class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
                        :class="report.integration.webhook_healthy ? 'bg-emerald-400' : 'bg-rose-400'"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="section-title block">
                            {{
                                report.integration.webhook_healthy
                                    ? 'Webhook delivery healthy'
                                    : 'Webhooks have gone silent'
                            }}
                        </span>
                        <span class="mt-0.5 block text-xs text-zinc-400">
                            {{ report.integration.events_last_24h }} events (24h) ·
                            {{ report.integration.generations_with_events_last_24h }}/{{
                                report.integration.generations_last_24h
                            }}
                            generations with events · last
                            {{ formatDateTime(report.integration.last_event_received_at) }}
                        </span>
                    </span>
                    <span class="text-zinc-500 transition group-open:rotate-90" aria-hidden="true">›</span>
                </summary>
                <div class="space-y-2 border-t border-white/10 p-4 text-xs text-zinc-400">
                    <p>
                        Key {{ report.integration.key_fingerprint ?? 'not configured' }}.
                        Dashboard webhook URL should be
                        <code class="rounded bg-white/10 px-1 py-0.5 text-zinc-200">{{
                            report.integration.expected_webhook_url ?? '—'
                        }}</code>.
                    </p>
                    <p v-if="!report.integration.webhook_healthy">
                        The newest generation
                        ({{ formatDateTime(report.integration.latest_generation_at) }})
                        has no provider event at or after it. Check that the dashboard
                        key matches PIXELFORGE_API_KEY and its webhook URL matches the
                        URL above, then send a test event.
                    </p>
                </div>
            </details>
        </div>

        <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
            <div class="surface p-4">
                <p :class="kpiLabel">Revenue</p>
                <p class="mt-2 text-xl font-bold">
                    <MoneyAmount :amount="report.totals.revenue_nano_usd" />
                </p>
                <p class="text-xs text-zinc-500">charged to users</p>
            </div>
            <div class="surface p-4">
                <p :class="kpiLabel">Provider cost</p>
                <p class="mt-2 text-xl font-bold">
                    <MoneyAmount :amount="report.totals.provider_cost_usage_nano_usd" />
                </p>
                <p class="text-xs text-zinc-500">from usage report</p>
            </div>
            <div class="surface p-4">
                <p :class="kpiLabel">Profit</p>
                <p class="mt-2 text-xl font-bold">
                    <MoneyAmount :amount="report.totals.profit_nano_usd" />
                </p>
                <p class="text-xs text-zinc-500">revenue − local cost</p>
            </div>
            <div class="surface p-4">
                <p :class="kpiLabel">Margin</p>
                <p class="mt-2 text-xl font-bold tabular-nums text-zinc-100">
                    {{
                        report.totals.margin_percent === null
                            ? '—'
                            : `${report.totals.margin_percent}%`
                    }}
                </p>
                <p class="text-xs text-zinc-500">of revenue</p>
            </div>
            <div class="surface col-span-2 p-4 lg:col-span-1">
                <p :class="kpiLabel">Generations</p>
                <p class="mt-2 text-xl font-bold tabular-nums text-zinc-100">
                    {{ formatTokens(report.totals.generations_usage) }}
                </p>
                <p class="text-xs text-zinc-500">
                    usage / {{ formatTokens(report.totals.generations_local) }} local
                </p>
            </div>
        </div>

        <section class="surface mb-6 overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-white/10 px-5 py-3.5">
                <h2 class="section-title">By day (UTC)</h2>
                <label class="flex items-center gap-2 text-xs text-zinc-400">
                    <input
                        v-model="hideEmpty"
                        type="checkbox"
                        class="h-4 w-4 rounded border-white/20 bg-zinc-950 accent-white"
                    />
                    Hide empty days
                    <span v-if="hideEmpty && hiddenDayCount > 0" class="text-zinc-600">
                        ({{ hiddenDayCount }} hidden)
                    </span>
                </label>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-zinc-950/50 text-left text-xs uppercase tracking-wide text-zinc-500">
                        <tr>
                            <th :class="th">Date</th>
                            <th :class="[th, 'text-right']">Revenue</th>
                            <th :class="[th, 'text-right']">Provider (usage)</th>
                            <th :class="[th, 'text-right']">Provider (local, this key)</th>
                            <th :class="[th, 'text-right']">Delta</th>
                            <th :class="[th, 'text-right']">Profit</th>
                            <th :class="[th, 'text-right']">Gens</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <tr
                            v-for="day in visibleDays"
                            :key="day.date"
                            :class="day.is_current_day ? 'bg-white/[0.03]' : ''"
                        >
                            <td class="whitespace-nowrap px-4 py-3 font-medium text-zinc-100">
                                {{ day.date }}
                                <span
                                    v-if="day.is_current_day"
                                    class="ml-1 rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-zinc-300"
                                >
                                    Today
                                </span>
                                <span
                                    v-if="!day.has_usage"
                                    class="ml-1 rounded bg-amber-400/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-amber-300"
                                >
                                    No usage
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount :amount="day.revenue_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount :amount="day.provider_cost_usage_nano_usd" muted />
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
                                        ? 'text-zinc-600'
                                        : 'text-amber-300'
                                "
                            >
                                <MoneyAmount
                                    :amount="day.provider_cost_delta_nano_usd"
                                    signed
                                    exact
                                    class="!text-inherit"
                                />
                            </td>
                            <td class="px-4 py-3 text-right font-medium">
                                <MoneyAmount :amount="day.profit_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right text-zinc-400">
                                {{ day.generations_usage }} /
                                {{ day.generations_local_current_key }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-if="report.reconciliation.other_keys.generations > 0"
                class="border-t border-white/10 px-5 py-3 text-xs text-zinc-500"
            >
                Other API keys: {{ report.reconciliation.other_keys.generations }}
                generation(s) costing
                {{ formatNanoUsd(report.reconciliation.other_keys.provider_cost_nano_usd) }}
                (counted in profit, excluded from this key's reconciliation).
            </p>
        </section>

        <section class="surface mb-6 overflow-hidden">
            <div class="border-b border-white/10 px-5 py-3.5">
                <h2 class="section-title">By user</h2>
            </div>
            <div v-if="report.per_user.length === 0" class="px-6 py-8 text-center text-sm text-zinc-500">
                No charged generations in this range.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-zinc-950/50 text-left text-xs uppercase tracking-wide text-zinc-500">
                        <tr>
                            <th :class="th">User</th>
                            <th :class="[th, 'text-right']">Revenue</th>
                            <th :class="[th, 'text-right']">Provider cost</th>
                            <th :class="[th, 'text-right']">Profit</th>
                            <th :class="[th, 'text-right']">Generations</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <tr v-for="user in report.per_user" :key="user.user_id">
                            <td class="px-4 py-3">
                                <p class="font-medium text-zinc-100">{{ user.name }}</p>
                                <p class="text-xs text-zinc-500">{{ user.email }}</p>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount :amount="user.revenue_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <MoneyAmount :amount="user.provider_cost_nano_usd" muted />
                            </td>
                            <td class="px-4 py-3 text-right font-medium">
                                <MoneyAmount :amount="user.profit_nano_usd" />
                            </td>
                            <td class="px-4 py-3 text-right text-zinc-400">
                                {{ user.generations }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="surface p-5">
            <h2 class="section-title">Token reconciliation</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-zinc-500">
                        <tr>
                            <th class="py-2 pr-4 font-semibold">Token type</th>
                            <th class="py-2 pr-4 text-right font-semibold">Pixelforge usage</th>
                            <th class="py-2 pr-4 text-right font-semibold">Local records</th>
                            <th class="py-2 text-right font-semibold">Delta</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <tr v-for="key in tokenKeys" :key="key">
                            <td class="py-2 pr-4 text-zinc-400">
                                {{ key.replaceAll('_', ' ') }}
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums text-zinc-100">
                                {{ formatTokens(report.tokens.usage[key]) }}
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums text-zinc-100">
                                {{ formatTokens(report.tokens.local[key]) }}
                            </td>
                            <td
                                class="py-2 text-right font-medium tabular-nums"
                                :class="
                                    report.tokens.usage[key] === report.tokens.local[key]
                                        ? 'text-zinc-600'
                                        : 'text-amber-300'
                                "
                            >
                                {{ tokenDelta(key) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-zinc-500">
                A zero delta in every row means our per-generation token records
                for the current key match Pixelforge’s daily usage report for
                this range.
            </p>
        </section>
    </AdminLayout>
</template>
