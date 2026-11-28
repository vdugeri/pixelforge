<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { formatNanoUsd, formatTokens } from '@/lib/money';
import type {
    Balance,
    EstimateResponse,
    GenerationOptions,
} from '@/types/domain';

const props = defineProps<{
    options: GenerationOptions;
    balance: Balance;
}>();

interface EstimateRequest {
    prompt: string;
    size: string;
    quality: string;
    reference_image_urls: string[];
}

const form = useForm({
    prompt: '',
    size: props.options.default_size,
    quality: props.options.default_quality,
    reference_image_urls: [] as string[],
});

const estimateHttp = useHttp<EstimateRequest, EstimateResponse>({
    prompt: '',
    size: props.options.default_size,
    quality: props.options.default_quality,
    reference_image_urls: [],
});

const estimate = ref<EstimateResponse | null>(null);
const estimateError = ref<string | null>(null);
const estimating = ref(false);

let debounce: ReturnType<typeof setTimeout> | undefined;
let requestId = 0;

const referenceCount = computed(
    () =>
        form.reference_image_urls.filter((url) => url.trim() !== '').length,
);
const canAddReference = computed(
    () =>
        form.reference_image_urls.length <
        props.options.max_reference_images,
);
const characterCount = computed(() => form.prompt.length);
const serverError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.throttle ?? errors.credits ?? errors.reference_image_urls;
});
const creditsRejected = computed(
    () => !!(form.errors as Record<string, string | undefined>).credits,
);
const estimatedUserCost = computed(
    () => estimate.value?.data.estimated_user_cost_nano_usd ?? null,
);
const insufficient = computed(
    () =>
        estimatedUserCost.value !== null &&
        estimatedUserCost.value > props.balance.available_nano_usd,
);
const canSubmit = computed(
    () =>
        form.prompt.trim() !== '' &&
        estimate.value !== null &&
        !estimating.value &&
        !insufficient.value,
);

/**
 * Why the Generate button is disabled, in plain words. Null when it is enabled
 * (or while submitting, where the button label already says so).
 */
const submitBlocker = computed<string | null>(() => {
    if (form.processing) {
        return null;
    }

    if (form.prompt.trim() === '') {
        return 'Enter a prompt to continue.';
    }

    if (estimating.value) {
        return 'Calculating the price…';
    }

    if (estimateError.value) {
        return 'Fix the problem in the price estimate to continue.';
    }

    if (estimate.value === null) {
        return 'Waiting for the price estimate…';
    }

    if (insufficient.value) {
        return 'This may cost more than your available credit.';
    }

    return null;
});

// The server validates the list after dropping blank rows, so its error keys
// (reference_image_urls.N) index the filtered list, not the visible rows.
function referenceError(index: number): string | undefined {
    const value = form.reference_image_urls[index]?.trim() ?? '';

    if (value === '') {
        return undefined;
    }

    const position = form.reference_image_urls
        .slice(0, index)
        .filter((url) => url.trim() !== '').length;
    const key = `reference_image_urls.${position}`;

    return (
        (form.errors as Record<string, string | undefined>)[key] ??
        (estimateHttp.errors as Record<string, string | undefined>)[key]
    );
}

// Thumbnail previews wait for typing to settle so we do not request an image on
// every keystroke. A failed preview is only a hint: the provider fetches the
// URL itself, and some hosts block browsers but not servers (or the reverse).
const settledUrls = ref<string[]>([]);
const previewFailed = reactive<Record<string, boolean>>({});
let previewTimer: ReturnType<typeof setTimeout> | undefined;

function previewUrl(index: number): string | null {
    const current = form.reference_image_urls[index]?.trim() ?? '';

    return /^https?:\/\/\S+$/i.test(current) &&
        settledUrls.value[index] === current
        ? current
        : null;
}

watch(
    () => form.reference_image_urls.map((url) => url.trim()).join('|'),
    () => {
        if (previewTimer) {
            clearTimeout(previewTimer);
        }

        previewTimer = setTimeout(() => {
            settledUrls.value = form.reference_image_urls.map((url) =>
                url.trim(),
            );
        }, 600);
    },
    { immediate: true },
);

const qualityCopy: Record<string, string> = {
    low: 'Fast · smallest output',
    medium: 'Balanced · default',
    high: 'Detailed · largest output',
};

const sizeCopy: Record<string, string> = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};

function usableReferences(): string[] {
    return form.reference_image_urls
        .map((url) => url.trim())
        .filter((url) => url !== '');
}

function addReference(): void {
    if (canAddReference.value) {
        form.reference_image_urls.push('');
    }
}

function removeReference(index: number): void {
    form.reference_image_urls.splice(index, 1);
}

async function refreshEstimate(): Promise<void> {
    if (form.prompt.trim() === '') {
        estimate.value = null;
        estimateError.value = null;

        return;
    }

    const currentRequest = ++requestId;
    estimating.value = true;
    estimateError.value = null;

    estimateHttp.prompt = form.prompt;
    estimateHttp.size = form.size;
    estimateHttp.quality = form.quality;
    estimateHttp.reference_image_urls = usableReferences();

    try {
        const response = await estimateHttp.post('/generations/estimate');

        if (currentRequest === requestId) {
            if (response) {
                estimate.value = response;
            } else {
                estimate.value = null;
                estimateError.value =
                    Object.values(estimateHttp.errors)[0] ??
                    'Check the reference image URLs and try again.';
            }
        }
    } catch (error: unknown) {
        if (currentRequest === requestId) {
            estimate.value = null;
            estimateError.value =
                (
                    error as {
                        response?: { data?: { message?: string } };
                    }
                ).response?.data?.message ??
                'Could not price this generation. Try again shortly.';
        }
    } finally {
        if (currentRequest === requestId) {
            estimating.value = false;
        }
    }
}

function scheduleEstimate(): void {
    if (debounce) {
        clearTimeout(debounce);
    }

    debounce = setTimeout(() => {
        void refreshEstimate();
    }, 300);
}

watch(
    () => [
        form.prompt,
        form.size,
        form.quality,
        form.reference_image_urls.join('|'),
    ],
    scheduleEstimate,
    { immediate: true },
);

onBeforeUnmount(() => {
    if (debounce) {
        clearTimeout(debounce);
    }

    if (previewTimer) {
        clearTimeout(previewTimer);
    }
});

function submit(): void {
    if (!canSubmit.value) {
        return;
    }

    form.post('/generations', { preserveScroll: true });
}
</script>

<template>
    <Head title="Create an image" />

    <AppLayout>
        <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Create an image
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Describe what you want. We show the maximum price before you
                    submit, then charge the actual amount once the generation
                    succeeds.
                </p>
            </div>
            <Link
                href="/generations"
                class="text-sm font-semibold text-indigo-600 hover:text-indigo-500"
            >
                View history →
            </Link>
        </div>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
            <form
                class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
                @submit.prevent="submit"
            >
                <div>
                    <div class="flex items-baseline justify-between gap-3">
                        <label
                            for="prompt"
                            class="text-sm font-semibold text-slate-800"
                        >
                            Prompt
                        </label>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                characterCount > options.prompt_max_length
                                    ? 'text-rose-600'
                                    : 'text-slate-400'
                            "
                        >
                            {{ characterCount }} / {{ options.prompt_max_length }}
                        </span>
                    </div>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="6"
                        :maxlength="options.prompt_max_length"
                        required
                        placeholder="A lighthouse on a cliff at dawn, oil painting…"
                        class="mt-2 w-full resize-y rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm shadow-xs outline-none placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                    />
                    <p v-if="form.errors.prompt" class="mt-1 text-sm text-rose-600">
                        {{ form.errors.prompt }}
                    </p>
                </div>

                <fieldset class="mt-6">
                    <legend class="text-sm font-semibold text-slate-800">
                        Size
                    </legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="size in options.sizes"
                            :key="size"
                            class="cursor-pointer rounded-xl border px-3 py-3 text-sm transition"
                            :class="
                                form.size === size
                                    ? 'border-indigo-300 bg-indigo-50 text-indigo-900 ring-2 ring-indigo-100'
                                    : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300'
                            "
                        >
                            <input
                                v-model="form.size"
                                type="radio"
                                name="size"
                                :value="size"
                                class="sr-only"
                            />
                            <span class="block font-semibold">{{ size }}</span>
                            <span class="text-xs text-slate-500">{{
                                sizeCopy[size] ?? ''
                            }}</span>
                        </label>
                    </div>
                </fieldset>

                <fieldset class="mt-6">
                    <legend class="text-sm font-semibold text-slate-800">
                        Quality
                    </legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="quality in options.qualities"
                            :key="quality"
                            class="cursor-pointer rounded-xl border px-3 py-3 text-sm capitalize transition"
                            :class="
                                form.quality === quality
                                    ? 'border-indigo-300 bg-indigo-50 text-indigo-900 ring-2 ring-indigo-100'
                                    : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300'
                            "
                        >
                            <input
                                v-model="form.quality"
                                type="radio"
                                name="quality"
                                :value="quality"
                                class="sr-only"
                            />
                            <span class="block font-semibold">{{ quality }}</span>
                            <span class="text-xs normal-case text-slate-500">{{
                                qualityCopy[quality] ?? ''
                            }}</span>
                        </label>
                    </div>
                </fieldset>

                <div class="mt-6">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">
                                Reference images
                                <span class="font-normal text-slate-400"
                                    >(optional)</span
                                >
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Up to {{ options.max_reference_images }} public
                                http(s) image URLs. Each adds 765 input image
                                tokens.
                            </p>
                        </div>
                        <button
                            type="button"
                            :disabled="!canAddReference"
                            class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="addReference"
                        >
                            Add URL
                        </button>
                    </div>

                    <div
                        v-if="form.reference_image_urls.length > 0"
                        class="mt-3 space-y-2"
                    >
                        <div
                            v-for="(_, index) in form.reference_image_urls"
                            :key="index"
                        >
                            <div class="flex items-center gap-2">
                                <img
                                    v-if="
                                        previewUrl(index) &&
                                        !previewFailed[previewUrl(index)!]
                                    "
                                    :src="previewUrl(index)!"
                                    alt=""
                                    referrerpolicy="no-referrer"
                                    loading="lazy"
                                    class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 object-cover"
                                    @error="previewFailed[previewUrl(index)!] = true"
                                />
                                <input
                                    v-model="form.reference_image_urls[index]"
                                    type="url"
                                    placeholder="https://example.com/style.png"
                                    :aria-label="`Reference image URL ${index + 1}`"
                                    :aria-invalid="!!referenceError(index)"
                                    class="min-w-0 flex-1 rounded-lg border bg-white px-3 py-2 text-sm shadow-xs outline-none placeholder:text-slate-400 focus:ring-2"
                                    :class="
                                        referenceError(index)
                                            ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-100'
                                            : 'border-slate-300 focus:border-indigo-500 focus:ring-indigo-100'
                                    "
                                />
                                <button
                                    type="button"
                                    class="rounded-lg px-2 text-sm font-medium text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                                    aria-label="Remove reference image"
                                    @click="removeReference(index)"
                                >
                                    ✕
                                </button>
                            </div>
                            <p
                                v-if="referenceError(index)"
                                class="mt-1 text-sm text-rose-600"
                            >
                                {{ referenceError(index) }}
                            </p>
                            <p
                                v-else-if="
                                    previewUrl(index) &&
                                    previewFailed[previewUrl(index)!]
                                "
                                class="mt-1 text-xs text-amber-700"
                            >
                                We couldn't load a preview. Pixelforge must be
                                able to fetch this URL publicly, so check it
                                opens without signing in.
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="form.errors.reference_image_urls"
                        class="mt-1 text-sm text-rose-600"
                    >
                        {{ form.errors.reference_image_urls }}
                    </p>
                </div>

                <div
                    v-if="serverError"
                    class="mt-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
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

                <div
                    class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5"
                >
                    <p
                        v-if="submitBlocker"
                        class="text-xs font-medium text-amber-700"
                        role="status"
                    >
                        {{ submitBlocker }}
                        <Link
                            v-if="insufficient"
                            href="/credits"
                            class="font-semibold underline"
                        >
                            Buy credits
                        </Link>
                    </p>
                    <p v-else class="text-xs text-slate-500">
                        Charged only if generation succeeds. Failed generations
                        are free.
                    </p>
                    <button
                        type="submit"
                        :disabled="!canSubmit || form.processing"
                        class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{
                            form.processing
                                ? 'Queuing…'
                                : estimating
                                  ? 'Pricing…'
                                  : 'Generate image'
                        }}
                    </button>
                </div>
            </form>

            <aside class="space-y-4">
                <div
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                    aria-live="polite"
                >
                    <p class="text-sm font-semibold text-slate-800">
                        Price estimate
                    </p>

                    <div v-if="form.prompt.trim() === ''" class="mt-3">
                        <p class="text-sm text-slate-500">
                            Enter a prompt to see the maximum price.
                        </p>
                    </div>

                    <div v-else-if="estimateError" class="mt-3">
                        <p class="text-sm text-rose-600">{{ estimateError }}</p>
                    </div>

                    <div v-else-if="estimate" class="mt-3">
                        <p class="text-3xl font-bold tracking-tight text-slate-900">
                            <MoneyAmount
                                :amount="estimate.data.estimated_user_cost_nano_usd"
                            />
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ estimate.disclaimer }}
                        </p>

                        <dl class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-sm">
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">Pixelforge cost</dt>
                                <dd>
                                    <MoneyAmount
                                        :amount="
                                            estimate.data
                                                .estimated_provider_cost_nano_usd
                                        "
                                        muted
                                    />
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">
                                    Markup ({{ estimate.markup_percent }}%)
                                </dt>
                                <dd class="tabular-nums text-slate-500">
                                    {{
                                        formatNanoUsd(
                                            estimate.data
                                                .estimated_user_cost_nano_usd -
                                                estimate.data
                                                    .estimated_provider_cost_nano_usd,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">Estimated tokens</dt>
                                <dd class="tabular-nums text-slate-700">
                                    {{
                                        formatTokens(
                                            estimate.data.tokens.total_tokens,
                                        )
                                    }}
                                </dd>
                            </div>
                        </dl>

                        <p
                            v-if="estimating"
                            class="mt-3 text-xs font-medium text-indigo-600"
                        >
                            Updating estimate…
                        </p>
                    </div>

                    <div v-else class="mt-3">
                        <p class="text-sm text-slate-400">Pricing…</p>
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <p class="text-sm font-semibold text-slate-800">
                        Your credit
                    </p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900">
                        {{ formatNanoUsd(balance.available_nano_usd) }}
                    </p>
                    <p class="text-xs text-slate-500">
                        Available (balance
                        {{ formatNanoUsd(balance.balance_nano_usd) }} minus active
                        holds)
                    </p>

                    <div
                        v-if="insufficient"
                        class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
                    >
                        This generation may cost more than your available credit.
                        <Link href="/credits" class="font-semibold underline">
                            Buy demo credits
                        </Link>
                        to continue.
                    </div>

                    <Link
                        v-else
                        href="/credits"
                        class="mt-3 inline-block text-sm font-semibold text-indigo-600 hover:text-indigo-500"
                    >
                        Buy credits →
                    </Link>
                </div>

                <div
                    class="rounded-2xl border border-dashed border-slate-300 bg-slate-100/60 p-4 text-xs text-slate-500"
                >
                    <p class="font-semibold text-slate-600">How pricing works</p>
                    <p class="mt-1">
                        Pixelforge charges per token. Output tokens are exact;
                        text and reasoning tokens are only known after
                        completion, so the figure above is the conservative
                        maximum. Your actual charge is usually lower.
                    </p>
                </div>
            </aside>
        </div>
    </AppLayout>
</template>
