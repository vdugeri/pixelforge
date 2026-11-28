<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { glyphSize } from '@/lib/aspect';
import { formatNanoUsd, formatUsd, formatUsdRange } from '@/lib/money';
import type {
    Balance,
    EstimateResponse,
    GenerationOptions,
} from '@/types/domain';

export interface ComposerForm {
    prompt: string;
    size: string;
    quality: string;
    reference_image_urls: string[];
    processing: boolean;
    errors: Record<string, string | undefined>;
}

const props = defineProps<{
    form: ComposerForm;
    options: GenerationOptions;
    balance: Balance;
    estimate: EstimateResponse | null;
    estimateError: string | null;
    estimating: boolean;
    estimateErrors: Record<string, string | undefined>;
}>();

const emit = defineEmits<{ submit: [] }>();

const textarea = ref<HTMLTextAreaElement | null>(null);

defineExpose({
    focus: () => textarea.value?.focus(),
});

const qualityCopy: Record<string, string> = {
    low: 'Fast',
    medium: 'Balanced',
    high: 'Detailed',
};

const sizeCopy: Record<string, string> = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};

const maxCost = computed(() => props.estimate?.range?.max_user_cost_nano_usd ?? null);
const insufficient = computed(
    () => maxCost.value !== null && maxCost.value > props.balance.available_nano_usd,
);
const creditsRejected = computed(() => !!props.form.errors.credits);

const blocker = computed<string | null>(() => {
    if (props.form.processing) {
        return null;
    }

    if (props.form.prompt.trim() === '') {
        return 'Describe an image to continue.';
    }

    if (props.estimating && props.estimate === null) {
        return 'Calculating the price…';
    }

    if (props.estimateError) {
        return 'Fix the problem above to continue.';
    }

    if (props.estimate === null) {
        return 'Waiting for the price…';
    }

    if (insufficient.value) {
        return 'The maximum price is more than your available credit.';
    }

    return null;
});

// Share of available credit the worst case would use, as a gentle meter.
const meterPercent = computed(() => {
    if (maxCost.value === null || props.balance.available_nano_usd <= 0) {
        return maxCost.value === null ? 0 : 100;
    }

    return Math.min(100, Math.round((maxCost.value / props.balance.available_nano_usd) * 100));
});

const serverError = computed(
    () =>
        props.form.errors.throttle ??
        props.form.errors.credits ??
        props.form.errors.reference_image_urls,
);

function qualityPrice(quality: string): string {
    const range = props.estimate?.quality_options?.[quality];

    return props.form.prompt.trim() !== '' && range
        ? `≈ ${formatUsdRange(range.min_user_cost_nano_usd, range.max_user_cost_nano_usd)}`
        : '—';
}

function trySubmit(): void {
    if (blocker.value === null && !props.form.processing) {
        emit('submit');
    }
}

function addReference(): void {
    if (props.form.reference_image_urls.length < props.options.max_reference_images) {
        props.form.reference_image_urls.push('');
    }
}

function removeReference(index: number): void {
    props.form.reference_image_urls.splice(index, 1);
}

// The server validates after dropping blank rows, so its error keys index the
// filtered list rather than the visible rows.
function referenceError(index: number): string | undefined {
    const value = props.form.reference_image_urls[index]?.trim() ?? '';

    if (value === '') {
        return undefined;
    }

    const position = props.form.reference_image_urls
        .slice(0, index)
        .filter((url) => url.trim() !== '').length;
    const key = `reference_image_urls.${position}`;

    return props.form.errors[key] ?? props.estimateErrors[key];
}

// Previews wait for typing to settle; a failed preview is only a hint, since
// the provider fetches the URL itself.
const settledUrls = ref<string[]>([]);
const previewFailed = reactive<Record<string, boolean>>({});
let previewTimer: ReturnType<typeof setTimeout> | undefined;

function previewUrl(index: number): string | null {
    const current = props.form.reference_image_urls[index]?.trim() ?? '';

    return /^https?:\/\/\S+$/i.test(current) && settledUrls.value[index] === current
        ? current
        : null;
}

watch(
    () => props.form.reference_image_urls.map((url) => url.trim()).join('|'),
    () => {
        if (previewTimer) {
            clearTimeout(previewTimer);
        }

        previewTimer = setTimeout(() => {
            settledUrls.value = props.form.reference_image_urls.map((url) => url.trim());
        }, 600);
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (previewTimer) {
        clearTimeout(previewTimer);
    }
});

const inputClasses =
    'w-full rounded-xl border border-white/10 bg-zinc-950 px-3.5 py-3 text-sm text-zinc-100 placeholder:text-zinc-500 outline-none focus:border-white/40 focus:ring-2 focus:ring-white/10';
</script>

<template>
    <form class="space-y-6" @submit.prevent="trySubmit">
        <div>
            <div class="flex items-baseline justify-between gap-3">
                <label for="studio-prompt" class="text-sm font-semibold text-white">
                    Prompt
                </label>
                <span class="text-xs tabular-nums text-zinc-500">
                    {{ form.prompt.length }} / {{ options.prompt_max_length }}
                </span>
            </div>
            <textarea
                id="studio-prompt"
                ref="textarea"
                v-model="form.prompt"
                rows="6"
                :maxlength="options.prompt_max_length"
                placeholder="A lighthouse on a cliff at dawn, oil painting…"
                class="mt-2 resize-y"
                :class="inputClasses"
                @keydown.meta.enter.prevent="trySubmit"
                @keydown.ctrl.enter.prevent="trySubmit"
            />
            <p v-if="form.errors.prompt" class="mt-1 text-sm text-rose-400">
                {{ form.errors.prompt }}
            </p>
        </div>

        <fieldset>
            <legend class="text-sm font-semibold text-white">Size</legend>
            <div class="mt-2 grid grid-cols-3 gap-2">
                <label
                    v-for="size in options.sizes"
                    :key="size"
                    class="cursor-pointer rounded-xl border px-2 py-3 text-center transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-white"
                    :class="
                        form.size === size
                            ? 'border-white/60 bg-white/10 text-white'
                            : 'border-white/10 text-zinc-300 hover:border-white/30'
                    "
                >
                    <input
                        v-model="form.size"
                        type="radio"
                        name="studio-size"
                        :value="size"
                        class="sr-only"
                    />
                    <span class="mx-auto grid h-7 w-7 place-items-center" aria-hidden="true">
                        <span
                            class="block rounded-[3px] border-2"
                            :class="form.size === size ? 'border-white' : 'border-zinc-500'"
                            :style="{
                                width: glyphSize(size, 26).w + 'px',
                                height: glyphSize(size, 26).h + 'px',
                            }"
                        />
                    </span>
                    <span class="mt-1.5 block text-xs font-semibold">
                        {{ sizeCopy[size] ?? size }}
                    </span>
                    <span class="block text-[11px] text-zinc-500">{{ size }}</span>
                </label>
            </div>
        </fieldset>

        <fieldset>
            <legend class="text-sm font-semibold text-white">Quality</legend>
            <div class="mt-2 grid grid-cols-3 gap-2">
                <label
                    v-for="quality in options.qualities"
                    :key="quality"
                    class="cursor-pointer rounded-xl border px-2 py-3 text-center transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-white"
                    :class="
                        form.quality === quality
                            ? 'border-white/60 bg-white/10 text-white'
                            : 'border-white/10 text-zinc-300 hover:border-white/30'
                    "
                >
                    <input
                        v-model="form.quality"
                        type="radio"
                        name="studio-quality"
                        :value="quality"
                        class="sr-only"
                    />
                    <span class="block text-sm font-semibold capitalize">{{ quality }}</span>
                    <span class="block text-[11px] text-zinc-500">
                        {{ qualityCopy[quality] ?? '' }}
                    </span>
                    <span class="mt-1.5 block text-xs tabular-nums" :class="form.quality === quality ? 'text-white' : 'text-zinc-400'">
                        {{ qualityPrice(quality) }}
                    </span>
                </label>
            </div>
        </fieldset>

        <details class="group rounded-xl border border-white/10" :open="form.reference_image_urls.length > 0">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-3.5 py-3 text-sm font-semibold text-white">
                <span>
                    Reference images
                    <span class="font-normal text-zinc-500">
                        (optional{{ form.reference_image_urls.length ? `, ${form.reference_image_urls.length}` : '' }})
                    </span>
                </span>
                <span class="text-zinc-500 transition group-open:rotate-90" aria-hidden="true">›</span>
            </summary>
            <div class="space-y-2 border-t border-white/10 p-3.5">
                <p class="text-xs text-zinc-500">
                    Up to {{ options.max_reference_images }} public http(s) image URLs. Each adds input image tokens.
                </p>
                <div v-for="(_, index) in form.reference_image_urls" :key="index">
                    <div class="flex items-center gap-2">
                        <img
                            v-if="previewUrl(index) && !previewFailed[previewUrl(index)!]"
                            :src="previewUrl(index)!"
                            alt=""
                            referrerpolicy="no-referrer"
                            loading="lazy"
                            class="h-10 w-10 shrink-0 rounded-lg border border-white/10 object-cover"
                            @error="previewFailed[previewUrl(index)!] = true"
                        />
                        <input
                            v-model="form.reference_image_urls[index]"
                            type="url"
                            placeholder="https://example.com/style.png"
                            :aria-label="`Reference image URL ${index + 1}`"
                            :aria-invalid="!!referenceError(index)"
                            class="min-w-0 flex-1 rounded-lg border bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none placeholder:text-zinc-500 focus:ring-2"
                            :class="referenceError(index) ? 'border-rose-400 focus:ring-rose-400/20' : 'border-white/10 focus:border-white/40 focus:ring-white/10'"
                        />
                        <button
                            type="button"
                            class="rounded-lg px-2 text-sm text-zinc-500 hover:bg-white/10 hover:text-rose-300"
                            aria-label="Remove reference image"
                            @click="removeReference(index)"
                        >
                            ✕
                        </button>
                    </div>
                    <p v-if="referenceError(index)" class="mt-1 text-sm text-rose-400">
                        {{ referenceError(index) }}
                    </p>
                    <p
                        v-else-if="previewUrl(index) && previewFailed[previewUrl(index)!]"
                        class="mt-1 text-xs text-amber-300"
                    >
                        No preview. Pixelforge must be able to fetch this URL without signing in.
                    </p>
                </div>
                <button
                    type="button"
                    :disabled="form.reference_image_urls.length >= options.max_reference_images"
                    class="rounded-lg border border-white/15 px-2.5 py-1.5 text-xs font-semibold text-zinc-200 hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40"
                    @click="addReference"
                >
                    Add URL
                </button>
            </div>
        </details>

        <div
            v-if="serverError"
            class="rounded-xl border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200"
            role="alert"
        >
            {{ serverError }}
            <Link
                v-if="insufficient || creditsRejected"
                href="/credits"
                class="ml-1 font-semibold underline"
            >
                Buy credits
            </Link>
        </div>

        <!-- On mobile this footer is pinned to the bottom of the sheet so the price and
             the Generate button are always reachable without scrolling the form. -->
        <div
            class="sticky bottom-0 z-10 -mx-5 -mb-8 space-y-3 border-t border-white/10 bg-zinc-900 px-5 pb-6 pt-4 lg:static lg:mx-0 lg:mb-0 lg:bg-transparent lg:p-0 lg:pt-5"
            aria-live="polite"
        >
            <div class="flex items-end justify-between gap-3">
                <div>
                    <p class="text-xs text-zinc-500">Estimated price</p>
                    <p
                        class="text-2xl font-bold tabular-nums text-white"
                        :class="{ 'opacity-60': estimating }"
                        :title="maxCost !== null ? `Maximum ${formatNanoUsd(maxCost)}` : undefined"
                    >
                        {{
                            estimate?.range
                                ? formatUsdRange(
                                      estimate.range.min_user_cost_nano_usd,
                                      estimate.range.max_user_cost_nano_usd,
                                  )
                                : '—'
                        }}
                    </p>
                </div>
                <p class="text-right text-xs text-zinc-500">
                    Available {{ formatUsd(balance.available_nano_usd) }}
                </p>
            </div>

            <div
                class="h-1 overflow-hidden rounded-full bg-zinc-800 max-lg:hidden"
                aria-hidden="true"
            >
                <div
                    class="h-full rounded-full transition-all"
                    :class="meterPercent >= 100 ? 'bg-rose-400' : meterPercent >= 60 ? 'bg-amber-300' : 'bg-emerald-400'"
                    :style="{ width: meterPercent + '%' }"
                />
            </div>

            <p v-if="estimateError" class="text-sm text-rose-400">{{ estimateError }}</p>
            <p v-else class="text-xs text-zinc-500 max-lg:hidden">
                You pay the actual cost only if it succeeds. Failed generations are free.
            </p>

            <button
                type="submit"
                :disabled="blocker !== null || form.processing"
                class="w-full rounded-xl bg-white px-5 py-3 text-sm font-semibold text-zinc-900 transition hover:bg-zinc-200 disabled:cursor-not-allowed disabled:bg-zinc-700 disabled:text-zinc-400"
            >
                {{ form.processing ? 'Submitting…' : 'Generate' }}
                <kbd v-if="blocker === null && !form.processing" class="ml-2 hidden rounded bg-zinc-900/10 px-1.5 py-0.5 text-[11px] font-medium sm:inline">⌘↵</kbd>
            </button>

            <p v-if="blocker" class="text-xs font-medium text-amber-300" role="status">
                {{ blocker }}
                <Link v-if="insufficient" href="/credits" class="font-semibold underline">Buy credits</Link>
            </p>
        </div>
    </form>
</template>
