<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import {
    formatDateTime,
    formatNanoUsd,
    formatTokens,
} from '@/lib/money';
import { timeRemaining } from '@/lib/time';
import type {
    Balance,
    Generation,
    GenerationPaginator,
} from '@/types/domain';

const props = defineProps<{
    generations: GenerationPaginator;
    hasActiveGenerations: boolean;
    balance: Balance;
}>();

const failedImages = ref<Record<number, boolean>>({});

// Ticks so expiry countdowns stay current without a server round trip.
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    clock = setInterval(() => {
        now.value = Date.now();
    }, 30_000);
});

onBeforeUnmount(() => {
    if (clock) {
        clearInterval(clock);
    }
});

function remaining(generation: Generation) {
    return timeRemaining(generation.image_url_expires_at, now.value);
}

function showImage(generation: Generation): boolean {
    return (
        generation.status === 'succeeded' &&
        !!generation.image_url &&
        !failedImages.value[generation.id] &&
        !remaining(generation)?.expired
    );
}

const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'hasActiveGenerations', 'balance', 'auth'] },
    { autoStart: false },
);

watch(
    () => props.hasActiveGenerations,
    (active) => {
        if (active) {
            start();
        } else {
            stop();
        }
    },
    { immediate: true },
);

function markImageFailed(id: number): void {
    failedImages.value = { ...failedImages.value, [id]: true };
}

function tokenSummary(tokens: {
    input_text_tokens: number | null;
    input_image_tokens: number | null;
    output_tokens: number | null;
    reasoning_tokens: number | null;
}): string {
    return [
        `${formatTokens(tokens.input_text_tokens)} text`,
        `${formatTokens(tokens.input_image_tokens)} image`,
        `${formatTokens(tokens.output_tokens)} output`,
        `${formatTokens(tokens.reasoning_tokens)} reasoning`,
    ].join(' · ');
}
</script>

<template>
    <Head title="Generation history" />

    <AppLayout>
        <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Generation history
                    </h1>
                    <span
                        v-if="hasActiveGenerations"
                        class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-inset ring-indigo-200"
                    >
                        <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-indigo-500" />
                        Live
                    </span>
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    Live status, price estimate, actual charge and the finished
                    image.
                </p>
            </div>

            <div class="flex items-center gap-3">
                <span class="text-sm text-slate-500">
                    Available {{ formatNanoUsd(balance.available_nano_usd) }}
                </span>
                <Link
                    href="/generations/create"
                    class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500"
                >
                    New generation
                </Link>
            </div>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center"
        >
            <div
                class="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-indigo-50 text-2xl"
            >
                ✦
            </div>
            <h2 class="text-base font-semibold text-slate-900">
                No generations yet
            </h2>
            <p class="mx-auto mt-1 max-w-sm text-sm text-slate-500">
                Write a prompt, choose a size and quality, and we will show you
                the maximum price before anything is generated.
            </p>
            <Link
                href="/generations/create"
                class="mt-5 inline-block rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
            >
                Create your first image
            </Link>
        </div>

        <div v-else class="grid gap-5 md:grid-cols-2">
            <article
                v-for="generation in generations.data"
                :key="generation.id"
                class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
                <div class="relative aspect-[4/3] bg-slate-100">
                    <a
                        v-if="showImage(generation)"
                        :href="generation.image_url!"
                        target="_blank"
                        rel="noopener"
                        class="block h-full w-full"
                        title="Open full size"
                    >
                        <img
                            :src="generation.image_url!"
                            :alt="generation.prompt"
                            class="h-full w-full object-contain"
                            loading="lazy"
                            @error="markImageFailed(generation.id)"
                        />
                    </a>
                    <div
                        v-else
                        class="flex h-full flex-col items-center justify-center gap-2 px-6 text-center"
                    >
                        <template v-if="generation.status === 'succeeded'">
                            <span class="text-2xl">🖼️</span>
                            <p class="text-sm font-medium text-slate-600">
                                {{
                                    remaining(generation)?.expired
                                        ? 'This image has expired'
                                        : 'The image could not load'
                                }}
                            </p>
                            <p class="text-xs text-slate-400">
                                Pixelforge image links expire 24 hours after
                                completion. Download images you want to keep.
                            </p>
                        </template>
                        <template v-else-if="generation.status === 'failed'">
                            <span class="text-2xl">⚠️</span>
                            <p class="text-sm font-medium text-slate-600">
                                Generation failed
                            </p>
                            <p class="text-xs text-slate-400">
                                You were not charged.
                            </p>
                        </template>
                        <template v-else>
                            <span
                                class="h-6 w-6 animate-spin rounded-full border-2 border-indigo-200 border-t-indigo-600"
                            />
                            <p class="text-sm font-medium text-slate-600">
                                {{
                                    generation.status === 'queued'
                                        ? 'Queued at Pixelforge…'
                                        : 'Generating…'
                                }}
                            </p>
                            <p class="text-xs text-slate-400">
                                This page refreshes automatically.
                            </p>
                        </template>
                    </div>

                    <div class="absolute left-3 top-3">
                        <StatusBadge :status="generation.status" />
                    </div>
                </div>

                <div class="space-y-4 p-5">
                    <div>
                        <p class="line-clamp-2 text-sm font-medium text-slate-900">
                            {{ generation.prompt }}
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <span
                                class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                            >
                                {{ generation.size }}
                            </span>
                            <span
                                class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium capitalize text-slate-600"
                            >
                                {{ generation.quality }}
                            </span>
                            <span
                                v-if="generation.reference_image_urls.length > 0"
                                class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                            >
                                {{ generation.reference_image_urls.length }}
                                reference{{
                                    generation.reference_image_urls.length === 1
                                        ? ''
                                        : 's'
                                }}
                            </span>
                            <span class="ml-auto text-xs text-slate-400">
                                {{ formatDateTime(generation.created_at) }}
                            </span>
                        </div>
                    </div>

                    <dl class="grid grid-cols-2 gap-3 border-t border-slate-100 pt-3">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">
                                Estimated
                            </dt>
                            <dd class="mt-0.5 text-sm font-semibold text-slate-700">
                                <MoneyAmount
                                    :amount="generation.estimated_user_cost_nano_usd"
                                />
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">
                                {{
                                    generation.status === 'succeeded'
                                        ? 'Actual charge'
                                        : generation.status === 'failed'
                                          ? 'Actual charge'
                                          : 'Actual (pending)'
                                }}
                            </dt>
                            <dd class="mt-0.5 text-sm font-semibold">
                                <MoneyAmount
                                    v-if="generation.actual_user_cost_nano_usd !== null"
                                    :amount="generation.actual_user_cost_nano_usd"
                                    :class="
                                        generation.status === 'failed'
                                            ? 'text-slate-500'
                                            : 'text-slate-900'
                                    "
                                />
                                <span v-else class="text-slate-400">—</span>
                            </dd>
                        </div>
                    </dl>

                    <p
                        v-if="generation.tokens"
                        class="text-xs leading-relaxed text-slate-500"
                    >
                        {{ tokenSummary(generation.tokens) }} ·
                        {{ formatTokens(generation.tokens.total_tokens) }} total
                    </p>

                    <div
                        v-if="generation.status === 'failed' && generation.failure_message"
                        class="rounded-lg border border-rose-100 bg-rose-50 px-3 py-2 text-xs text-rose-800"
                    >
                        {{ generation.failure_message }}
                    </div>

                    <div
                        v-if="
                            generation.status === 'succeeded' &&
                            generation.image_url
                        "
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3"
                    >
                        <p
                            v-if="remaining(generation)"
                            class="text-xs"
                            :class="
                                remaining(generation)!.expired
                                    ? 'text-slate-400'
                                    : remaining(generation)!.urgent
                                      ? 'font-medium text-amber-700'
                                      : 'text-slate-400'
                            "
                        >
                            <template v-if="remaining(generation)!.expired">
                                Image expired
                            </template>
                            <template v-else>
                                Image link expires in
                                {{ remaining(generation)!.label }}
                                <span v-if="remaining(generation)!.urgent">
                                    · save it soon
                                </span>
                            </template>
                        </p>

                        <div
                            v-if="!remaining(generation)?.expired"
                            class="ml-auto flex items-center gap-2"
                        >
                            <a
                                :href="generation.image_url"
                                target="_blank"
                                rel="noopener"
                                class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                Open
                            </a>
                            <a
                                :href="`/generations/${generation.id}/download`"
                                class="rounded-lg bg-indigo-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500"
                            >
                                Download
                            </a>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <nav
            v-if="generations.meta.last_page > 1"
            class="mt-8 flex items-center justify-between gap-3 text-sm"
        >
            <Link
                v-if="generations.links.prev"
                :href="generations.links.prev"
                preserve-scroll
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-medium text-slate-700 hover:bg-slate-50"
            >
                ← Newer
            </Link>
            <span v-else class="text-slate-300">← Newer</span>

            <span class="text-slate-500">
                Page {{ generations.meta.current_page }} of
                {{ generations.meta.last_page }}
            </span>

            <Link
                v-if="generations.links.next"
                :href="generations.links.next"
                preserve-scroll
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-medium text-slate-700 hover:bg-slate-50"
            >
                Older →
            </Link>
            <span v-else class="text-slate-300">Older →</span>
        </nav>
    </AppLayout>
</template>
