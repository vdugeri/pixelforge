<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { aspectRatio } from '@/lib/aspect';
import { STAGE_LABEL, stageOf } from '@/lib/lifecycle';
import {
    formatDateTime,
    formatNanoUsd,
    formatTokens,
    formatUsd,
} from '@/lib/money';
import { timeRemaining } from '@/lib/time';
import type { Generation } from '@/types/domain';

const props = defineProps<{
    generation: Generation | null;
    now: number;
}>();

const emit = defineEmits<{
    close: [];
    reuse: [generation: Generation];
}>();

const closeButton = ref<HTMLButtonElement | null>(null);
const copied = ref(false);
const imageFailed = ref(false);
let opener: HTMLElement | null = null;
let copiedTimer: ReturnType<typeof setTimeout> | undefined;

const stage = computed(() =>
    props.generation ? stageOf(props.generation) : null,
);
const expiry = computed(() =>
    props.generation
        ? timeRemaining(props.generation.image_url_expires_at, props.now)
        : null,
);
const hasImage = computed(
    () =>
        stage.value === 'done' &&
        !!props.generation?.image_url &&
        !imageFailed.value &&
        !expiry.value?.expired,
);
const markup = computed(() => {
    const g = props.generation;

    if (!g || g.actual_user_cost_nano_usd === null || g.actual_provider_cost_nano_usd === null) {
        return null;
    }

    return g.actual_user_cost_nano_usd - g.actual_provider_cost_nano_usd;
});

function onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        emit('close');
    }
}

watch(
    () => props.generation?.id,
    async (id, previous) => {
        imageFailed.value = false;
        copied.value = false;

        if (id !== undefined && previous === undefined) {
            opener = document.activeElement as HTMLElement | null;
            window.addEventListener('keydown', onKey);
            await nextTick();
            closeButton.value?.focus();
        } else if (id === undefined) {
            window.removeEventListener('keydown', onKey);
            opener?.focus();
            opener = null;
        }
    },
);

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);

    if (copiedTimer) {
        clearTimeout(copiedTimer);
    }
});

async function copyPrompt(): Promise<void> {
    if (!props.generation) {
        return;
    }

    try {
        await navigator.clipboard.writeText(props.generation.prompt);
        copied.value = true;

        if (copiedTimer) {
            clearTimeout(copiedTimer);
        }

        copiedTimer = setTimeout(() => (copied.value = false), 1800);
    } catch {
        // Clipboard can be unavailable (insecure origin); the text is selectable.
    }
}
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition-opacity duration-150"
            leave-active-class="transition-opacity duration-150"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="generation"
                class="fixed inset-0 z-40 flex justify-end bg-black/60"
                @click.self="emit('close')"
            >
                <aside
                    class="flex h-full w-full max-w-md flex-col overflow-y-auto bg-zinc-900 text-zinc-100 shadow-2xl ring-1 ring-white/10"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Generation details"
                >
                    <div class="flex items-center justify-between gap-3 p-4">
                        <span
                            class="rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold"
                        >
                            {{ stage ? STAGE_LABEL[stage] : '' }}
                        </span>
                        <button
                            ref="closeButton"
                            type="button"
                            class="rounded-lg px-2.5 py-1.5 text-sm text-zinc-300 hover:bg-white/10 hover:text-white"
                            aria-label="Close details"
                            @click="emit('close')"
                        >
                            ✕
                        </button>
                    </div>

                    <div
                        class="relative mx-4 shrink-0 overflow-hidden rounded-xl bg-zinc-950 ring-1 ring-white/10"
                        :style="{ aspectRatio: aspectRatio(generation.size) }"
                    >
                        <a
                            v-if="hasImage"
                            :href="generation.image_url!"
                            target="_blank"
                            rel="noopener"
                            title="Open full size"
                        >
                            <img
                                :src="generation.image_url!"
                                :alt="generation.prompt"
                                class="h-full w-full object-contain"
                                @error="imageFailed = true"
                            />
                        </a>
                        <div
                            v-else
                            class="absolute inset-0 grid place-items-center px-6 text-center text-sm text-zinc-400"
                        >
                            <span v-if="stage === 'failed'">
                                No image. {{ generation.failure_message }}
                            </span>
                            <span v-else-if="stage === 'done'">
                                {{ expiry?.expired ? 'This image has expired.' : 'The image could not load.' }}
                            </span>
                            <span v-else>Still working on it…</span>
                        </div>
                    </div>

                    <div class="space-y-5 p-4">
                        <div
                            v-if="hasImage"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <a
                                :href="`/generations/${generation.id}/download`"
                                class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-zinc-900 hover:bg-zinc-200"
                            >
                                Download
                            </a>
                            <a
                                :href="generation.image_url!"
                                target="_blank"
                                rel="noopener"
                                class="rounded-lg border border-white/20 px-3 py-2 text-sm font-semibold text-white hover:bg-white/10"
                            >
                                Open full size
                            </a>
                            <p
                                v-if="expiry && !expiry.expired"
                                class="basis-full text-xs"
                                :class="expiry.urgent ? 'font-medium text-amber-300' : 'text-zinc-400'"
                            >
                                Link expires in {{ expiry.label }}{{ expiry.urgent ? ' · save it soon' : '' }}
                            </p>
                        </div>

                        <section>
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="text-xs font-semibold uppercase tracking-wide text-zinc-400">
                                    Prompt
                                </h2>
                                <button
                                    type="button"
                                    class="text-xs font-semibold text-zinc-300 hover:text-white"
                                    @click="copyPrompt"
                                >
                                    {{ copied ? 'Copied' : 'Copy' }}
                                </button>
                            </div>
                            <p class="mt-1.5 whitespace-pre-wrap text-sm leading-relaxed text-zinc-100">
                                {{ generation.prompt }}
                            </p>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <span class="rounded-md bg-white/10 px-2 py-0.5 text-xs">{{ generation.size }}</span>
                                <span class="rounded-md bg-white/10 px-2 py-0.5 text-xs capitalize">{{ generation.quality }}</span>
                                <span
                                    v-if="generation.reference_image_urls.length"
                                    class="rounded-md bg-white/10 px-2 py-0.5 text-xs"
                                >
                                    {{ generation.reference_image_urls.length }}
                                    reference{{ generation.reference_image_urls.length === 1 ? '' : 's' }}
                                </span>
                            </div>
                            <button
                                type="button"
                                class="mt-4 w-full rounded-lg border border-white/20 px-3 py-2 text-sm font-semibold text-white hover:bg-white/10"
                                @click="emit('reuse', generation)"
                            >
                                {{ stage === 'failed' ? 'Retry with this prompt' : 'Reuse prompt and settings' }}
                            </button>
                        </section>

                        <section>
                            <h2 class="text-xs font-semibold uppercase tracking-wide text-zinc-400">
                                Cost
                            </h2>
                            <dl class="mt-2 space-y-1.5 text-sm">
                                <template v-if="stage === 'done' && generation.actual_user_cost_nano_usd !== null">
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-zinc-400">Provider cost</dt>
                                        <dd class="tabular-nums" :title="formatNanoUsd(generation.actual_provider_cost_nano_usd)">
                                            {{ formatUsd(generation.actual_provider_cost_nano_usd) }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-zinc-400">Markup</dt>
                                        <dd class="tabular-nums" :title="formatNanoUsd(markup)">
                                            {{ formatUsd(markup) }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-3 border-t border-white/10 pt-1.5 font-semibold">
                                        <dt>Charged</dt>
                                        <dd class="tabular-nums" :title="formatNanoUsd(generation.actual_user_cost_nano_usd)">
                                            {{ formatUsd(generation.actual_user_cost_nano_usd) }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-3 text-xs text-zinc-500">
                                        <dt>Reserved (maximum)</dt>
                                        <dd class="tabular-nums">{{ formatUsd(generation.estimated_user_cost_nano_usd) }}</dd>
                                    </div>
                                </template>
                                <template v-else-if="stage === 'failed'">
                                    <div class="flex justify-between gap-3 font-semibold">
                                        <dt>Charged</dt>
                                        <dd class="text-emerald-300">Nothing</dd>
                                    </div>
                                    <p class="text-xs text-zinc-400">Failed generations are free; the reserved credit was released.</p>
                                </template>
                                <template v-else>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-zinc-400">Reserved (maximum)</dt>
                                        <dd class="tabular-nums">{{ formatUsd(generation.estimated_user_cost_nano_usd) }}</dd>
                                    </div>
                                    <p class="text-xs text-zinc-400">You are charged the actual amount when it succeeds.</p>
                                </template>
                            </dl>
                        </section>

                        <section v-if="generation.tokens">
                            <h2 class="text-xs font-semibold uppercase tracking-wide text-zinc-400">
                                Tokens
                            </h2>
                            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1.5 text-sm">
                                <dt class="text-zinc-400">Text</dt>
                                <dd class="text-right tabular-nums">{{ formatTokens(generation.tokens.input_text_tokens) }}</dd>
                                <dt class="text-zinc-400">Reference images</dt>
                                <dd class="text-right tabular-nums">{{ formatTokens(generation.tokens.input_image_tokens) }}</dd>
                                <dt class="text-zinc-400">Output</dt>
                                <dd class="text-right tabular-nums">{{ formatTokens(generation.tokens.output_tokens) }}</dd>
                                <dt class="text-zinc-400">Reasoning</dt>
                                <dd class="text-right tabular-nums">{{ formatTokens(generation.tokens.reasoning_tokens) }}</dd>
                                <dt class="font-semibold">Total</dt>
                                <dd class="text-right font-semibold tabular-nums">{{ formatTokens(generation.tokens.total_tokens) }}</dd>
                            </dl>
                        </section>

                        <p class="text-xs text-zinc-500">
                            Created {{ formatDateTime(generation.created_at) }}
                            <template v-if="generation.completed_at">
                                · finished {{ formatDateTime(generation.completed_at) }}
                            </template>
                        </p>
                    </div>
                </aside>
            </div>
        </Transition>
    </Teleport>
</template>
