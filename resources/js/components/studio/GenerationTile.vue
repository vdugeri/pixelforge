<script setup lang="ts">
import { computed } from 'vue';
import { aspectRatio } from '@/lib/aspect';
import {
    SLOW_AFTER_MS,
    STAGE_LABEL,
    elapsedMs,
    formatElapsed,
    stageOf,
    stageProgress,
} from '@/lib/lifecycle';
import { formatNanoUsd, formatUsd } from '@/lib/money';
import { timeRemaining } from '@/lib/time';
import type { Generation } from '@/types/domain';

// Vue casts an absent boolean prop to false, so the default must be explicit.
const props = withDefaults(
    defineProps<{
        generation: Generation;
        now: number;
        /** False for the optimistic "submitting" tile that has no record yet. */
        interactive?: boolean;
        imageFailed?: boolean;
    }>(),
    { interactive: true, imageFailed: false },
);

const emit = defineEmits<{
    open: [generation: Generation];
    reuse: [generation: Generation];
    imageError: [generation: Generation];
}>();

const stage = computed(() => stageOf(props.generation));
const progress = computed(() => stageProgress(stage.value));
const elapsed = computed(() => elapsedMs(props.generation, props.now));
const slow = computed(() => elapsed.value > SLOW_AFTER_MS);
const expiry = computed(() =>
    timeRemaining(props.generation.image_url_expires_at, props.now),
);
const inFlight = computed(
    () => stage.value !== 'done' && stage.value !== 'failed',
);
const hasImage = computed(
    () =>
        stage.value === 'done' &&
        !!props.generation.image_url &&
        !props.imageFailed &&
        !expiry.value?.expired,
);
const price = computed(() =>
    props.generation.actual_user_cost_nano_usd ??
    props.generation.estimated_user_cost_nano_usd,
);
const clickable = computed(() => props.interactive);
</script>

<template>
    <article
        class="group relative mb-4 break-inside-avoid overflow-hidden rounded-2xl bg-zinc-900 ring-1 ring-white/10"
        :style="{ aspectRatio: aspectRatio(generation.size) }"
    >
        <!-- Finished image -->
        <img
            v-if="hasImage"
            :src="generation.image_url!"
            :alt="generation.prompt"
            class="absolute inset-0 h-full w-full object-contain"
            loading="lazy"
            @error="emit('imageError', generation)"
        />

        <!-- In flight: a skeleton at the final aspect ratio, so nothing jumps -->
        <div
            v-else-if="inFlight"
            class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-gradient-to-br from-zinc-800 via-zinc-900 to-zinc-800 px-6 text-center"
        >
            <span
                class="h-7 w-7 animate-spin rounded-full border-2 border-zinc-600 border-t-white motion-reduce:animate-none"
                aria-hidden="true"
            />
            <p class="text-sm font-semibold text-white">
                {{ STAGE_LABEL[stage] }}…
            </p>
            <div
                class="flex w-32 gap-1"
                role="progressbar"
                aria-label="Generation progress"
                aria-valuemin="0"
                aria-valuemax="3"
                :aria-valuenow="progress"
            >
                <span
                    v-for="step in 3"
                    :key="step"
                    class="h-1 flex-1 rounded-full transition-colors"
                    :class="step <= progress ? 'bg-white' : 'bg-zinc-700'"
                />
            </div>
            <p class="text-xs tabular-nums text-zinc-400">
                {{ formatElapsed(elapsed) }}
            </p>
            <p v-if="slow" class="text-xs font-medium text-amber-300">
                Taking longer than usual. You are only charged if it succeeds.
            </p>
        </div>

        <!-- Failed -->
        <div
            v-else-if="stage === 'failed'"
            class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-zinc-900 px-6 text-center"
        >
            <span
                class="rounded-full bg-emerald-400/10 px-2.5 py-1 text-xs font-semibold text-emerald-300 ring-1 ring-inset ring-emerald-400/30"
            >
                Not charged
            </span>
            <p class="text-sm font-medium text-zinc-200">Generation failed</p>
            <p
                v-if="generation.failure_message"
                class="line-clamp-3 text-xs text-zinc-400"
            >
                {{ generation.failure_message }}
            </p>
            <button
                v-if="clickable"
                type="button"
                class="relative z-10 mt-1 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-zinc-900 hover:bg-zinc-200"
                @click="emit('reuse', generation)"
            >
                Retry
            </button>
        </div>

        <!-- Done, but the link expired or the image would not load -->
        <div
            v-else
            class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-zinc-900 px-6 text-center"
        >
            <p class="text-sm font-medium text-zinc-200">
                {{ expiry?.expired ? 'Image expired' : 'Image could not load' }}
            </p>
            <p class="text-xs text-zinc-400">
                Links last 24 hours. Open the details to reuse the prompt.
            </p>
        </div>

        <!-- Whole tile opens the detail drawer -->
        <button
            v-if="clickable"
            type="button"
            class="absolute inset-0 rounded-2xl outline-none focus-visible:ring-2 focus-visible:ring-white"
            :aria-label="`Open details: ${generation.prompt}`"
            @click="emit('open', generation)"
        />

        <!-- Hover/focus overlay with quick actions (always visible on touch) -->
        <div
            v-if="clickable && stage === 'done'"
            class="pointer-events-none absolute inset-x-0 bottom-0 flex items-end justify-between gap-2 bg-gradient-to-t from-black/80 via-black/40 to-transparent p-3 pt-10 transition-opacity sm:opacity-0 sm:group-focus-within:opacity-100 sm:group-hover:opacity-100"
        >
            <div class="min-w-0">
                <p class="line-clamp-2 text-xs font-medium text-white">
                    {{ generation.prompt }}
                </p>
                <p
                    class="mt-0.5 text-xs tabular-nums text-zinc-300"
                    :title="formatNanoUsd(price)"
                >
                    {{ formatUsd(price) }}
                </p>
            </div>
            <div class="pointer-events-auto relative z-10 flex shrink-0 gap-1.5">
                <button
                    type="button"
                    class="rounded-lg bg-white/15 px-2.5 py-1.5 text-xs font-semibold text-white backdrop-blur hover:bg-white/25"
                    @click="emit('reuse', generation)"
                >
                    Reuse
                </button>
                <a
                    v-if="hasImage"
                    :href="`/generations/${generation.id}/download`"
                    class="rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-900 hover:bg-zinc-200"
                >
                    Download
                </a>
            </div>
        </div>
    </article>
</template>
