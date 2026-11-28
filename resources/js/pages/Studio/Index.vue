<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Composer, { type ComposerForm } from '@/components/studio/Composer.vue';
import DetailDrawer from '@/components/studio/DetailDrawer.vue';
import GenerationTile from '@/components/studio/GenerationTile.vue';
import { useEstimate } from '@/composables/useEstimate';
import { formatUsdRange } from '@/lib/money';
import type {
    Balance,
    Generation,
    GenerationOptions,
    GenerationPaginator,
} from '@/types/domain';

const props = defineProps<{
    generations: GenerationPaginator;
    hasActiveGenerations: boolean;
    options: GenerationOptions;
    balance: Balance;
}>();

const form = useForm({
    prompt: '',
    size: props.options.default_size,
    quality: props.options.default_quality,
    reference_image_urls: [] as string[],
    studio: true,
});
const composerForm = form as unknown as ComposerForm;

const { estimate, error: estimateError, estimating, http } = useEstimate(form);
const estimateErrors = computed(
    () => http.errors as Record<string, string | undefined>,
);

const composer = ref<InstanceType<typeof Composer> | null>(null);
const galleryEl = ref<HTMLElement | null>(null);
// Below lg the composer is a bottom sheet over a single-column gallery.
const desktopQuery = '(min-width: 1024px)';
const desktop = ref(true);
const sheetOpen = ref(false);
let mediaList: MediaQueryList | undefined;

function onMediaChange(event: MediaQueryListEvent): void {
    desktop.value = event.matches;

    if (event.matches) {
        sheetOpen.value = false;
    }
}

async function openSheet(): Promise<void> {
    sheetOpen.value = true;
    await nextTick();
    composer.value?.focus();
}

function onSheetKey(event: KeyboardEvent): void {
    if (event.key === 'Escape' && sheetOpen.value && !selectedId.value) {
        sheetOpen.value = false;
    }
}

// Live updates while anything is in flight.
const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'hasActiveGenerations', 'balance', 'auth'] },
    { autoStart: false },
);

watch(
    () => props.hasActiveGenerations,
    (active) => (active ? start() : stop()),
    { immediate: true },
);

// One shared clock drives elapsed timers and expiry countdowns.
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    clock = setInterval(() => (now.value = Date.now()), 1000);
    document.addEventListener('visibilitychange', onVisibility);
    document.addEventListener('keydown', onSheetKey);

    mediaList = window.matchMedia(desktopQuery);
    desktop.value = mediaList.matches;
    mediaList.addEventListener('change', onMediaChange);
});

onBeforeUnmount(() => {
    if (clock) {
        clearInterval(clock);
    }

    document.removeEventListener('visibilitychange', onVisibility);
    document.removeEventListener('keydown', onSheetKey);
    mediaList?.removeEventListener('change', onMediaChange);
    restoreTitle();
});

// While the form is posting, show the new tile immediately instead of
// waiting for the server's response to bring it in.
const pending = computed<Generation | null>(() =>
    form.processing
        ? {
              id: -1,
              reference: '',
              prompt: form.prompt,
              size: form.size,
              quality: form.quality,
              status: 'queued',
              accepted_by_provider: false,
              reference_image_urls: [],
              estimated_provider_cost_nano_usd: 0,
              estimated_user_cost_nano_usd:
                  estimate.value?.range?.max_user_cost_nano_usd ?? 0,
              actual_provider_cost_nano_usd: null,
              actual_user_cost_nano_usd: null,
              tokens: null,
              image_url: null,
              image_url_expires_at: null,
              failure_code: null,
              failure_message: null,
              created_at: new Date(now.value).toISOString(),
              completed_at: null,
          }
        : null,
);

const selectedId = ref<number | null>(null);
const selected = computed(
    () =>
        props.generations.data.find((g) => g.id === selectedId.value) ?? null,
);
const failedImages = ref<Record<number, boolean>>({});

function reuse(generation: Generation): void {
    form.prompt = generation.prompt;
    form.size = generation.size;
    form.quality = generation.quality;
    form.reference_image_urls = [...generation.reference_image_urls];
    selectedId.value = null;

    if (desktop.value) {
        composer.value?.focus();
    } else {
        void openSheet();
    }
}

function usePrompt(text: string): void {
    form.prompt = text;

    if (desktop.value) {
        composer.value?.focus();
    } else {
        void openSheet();
    }
}

function submit(): void {
    // On small screens close the sheet and show the gallery so submitting
    // visibly does something: the new tile appears right at the top.
    if (!desktop.value) {
        sheetOpen.value = false;
        galleryEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    form.post('/generations', { preserveScroll: true });
}

const draftPrice = computed(() => {
    const range = estimate.value?.range;

    return form.prompt.trim() !== '' && range
        ? formatUsdRange(range.min_user_cost_nano_usd, range.max_user_cost_nano_usd)
        : null;
});

const suggestions = [
    'A lighthouse on a cliff at dawn, oil painting',
    'Isometric cutaway of a tiny ramen shop, soft studio light',
    'Macro photo of a dew-covered spiderweb, shallow depth of field',
];

// Tab-title badge when work finishes while the tab is in the background.
const baseTitle = ref('');
const finishedInBackground = ref(0);
const lastStatus = new Map<number, string>();

watch(
    () => props.generations.data.map((g) => [g.id, g.status] as const),
    (entries) => {
        for (const [id, status] of entries) {
            const previous = lastStatus.get(id);
            const wasActive = previous === 'queued' || previous === 'processing';
            const isDone = status === 'succeeded' || status === 'failed';

            if (wasActive && isDone && document.hidden) {
                finishedInBackground.value++;
                applyTitle();
            }

            lastStatus.set(id, status);
        }
    },
    { immediate: true },
);

function applyTitle(): void {
    baseTitle.value ||= document.title;
    document.title =
        finishedInBackground.value > 0
            ? `(${finishedInBackground.value}) Ready · ${baseTitle.value}`
            : baseTitle.value;
}

function restoreTitle(): void {
    if (baseTitle.value) {
        finishedInBackground.value = 0;
        document.title = baseTitle.value;
    }
}

function onVisibility(): void {
    if (!document.hidden) {
        restoreTitle();
    }
}
</script>

<template>
    <Head title="Studio" />

    <AppLayout wide>
        <div class="pb-24 text-zinc-100 lg:pb-0">
            <div class="grid gap-6 lg:grid-cols-[380px_minmax(0,1fr)]">
                <!-- Mobile: dim the gallery while the sheet is open. -->
                <div
                    v-if="sheetOpen && !desktop"
                    class="fixed inset-0 z-30 bg-black/60"
                    aria-hidden="true"
                    @click="sheetOpen = false"
                />

                <div
                    id="composer-panel"
                    class="fixed inset-x-0 bottom-0 z-40 max-h-[88vh] overflow-y-auto rounded-t-3xl border-t border-white/10 bg-zinc-900 p-5 pb-8 shadow-2xl transition-transform duration-200 motion-reduce:transition-none lg:surface lg:static lg:z-auto lg:max-h-[calc(100vh-3rem)] lg:translate-y-0 lg:self-start lg:overflow-y-auto lg:rounded-2xl lg:border lg:pb-5 lg:shadow-none lg:sticky lg:top-6"
                    :class="sheetOpen ? 'translate-y-0' : 'translate-y-full'"
                    :inert="!desktop && !sheetOpen"
                    :role="desktop ? undefined : 'dialog'"
                    :aria-modal="desktop ? undefined : 'true'"
                    aria-label="New image"
                >
                    <div class="mb-4 flex items-center justify-between lg:hidden">
                        <span class="eyebrow">New image</span>
                        <button
                            type="button"
                            class="rounded-lg px-2.5 py-1.5 text-sm text-zinc-300 hover:bg-white/10 hover:text-white"
                            aria-label="Close composer"
                            @click="sheetOpen = false"
                        >
                            ✕
                        </button>
                    </div>
                    <Composer
                        ref="composer"
                        :form="composerForm"
                        :options="options"
                        :balance="balance"
                        :estimate="estimate"
                        :estimate-error="estimateError"
                        :estimating="estimating"
                        :estimate-errors="estimateErrors"
                        @submit="submit"
                    />
                </div>

                <!-- Mobile: always-visible entry point to the composer. -->
                <div
                    v-if="!sheetOpen"
                    class="fixed inset-x-0 bottom-0 z-20 flex items-center gap-3 border-t border-white/10 bg-zinc-950/90 p-3 backdrop-blur lg:hidden"
                >
                    <p class="min-w-0 flex-1 truncate text-xs text-zinc-400">
                        <template v-if="form.prompt.trim()">
                            Draft:
                            <span class="font-semibold text-zinc-200">
                                {{ draftPrice ?? 'pricing…' }}
                            </span>
                        </template>
                        <template v-else>Describe an image to see its price.</template>
                    </p>
                    <button
                        type="button"
                        class="btn btn-primary shrink-0"
                        aria-controls="composer-panel"
                        :aria-expanded="sheetOpen"
                        @click="openSheet"
                    >
                        {{ form.prompt.trim() ? 'Edit' : 'Create image' }}
                    </button>
                </div>

                <section
                    ref="galleryEl"
                    aria-label="Your generations"
                    class="min-w-0 scroll-mt-4"
                >
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h1 class="text-sm font-semibold text-zinc-300">
                            Your generations
                            <span class="font-normal text-zinc-500">
                                · {{ generations.meta.total }}
                            </span>
                        </h1>
                        <span
                            v-if="hasActiveGenerations"
                            class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold text-zinc-200"
                        >
                            <span
                                class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-400 motion-reduce:animate-none"
                            />
                            Live
                        </span>
                    </div>

                    <div
                        v-if="generations.data.length === 0 && !pending"
                        class="rounded-2xl border border-dashed border-white/15 p-10 text-center"
                    >
                        <p class="text-base font-semibold text-white">
                            Your studio is empty
                        </p>
                        <p class="mx-auto mt-1 max-w-sm text-sm text-zinc-400">
                            Describe an image on the left. You will see the price
                            before anything is generated.
                        </p>
                        <div class="mt-5 flex flex-col items-center gap-2">
                            <button
                                v-for="text in suggestions"
                                :key="text"
                                type="button"
                                class="max-w-md rounded-full border border-white/15 px-4 py-2 text-xs text-zinc-300 hover:bg-white/10 hover:text-white"
                                @click="usePrompt(text)"
                            >
                                {{ text }}
                            </button>
                        </div>
                    </div>

                    <div v-else class="columns-1 gap-4 sm:columns-2 min-[1500px]:columns-3">
                        <GenerationTile
                            v-if="pending"
                            :generation="pending"
                            :now="now"
                            :interactive="false"
                        />
                        <GenerationTile
                            v-for="generation in generations.data"
                            :key="generation.id"
                            :generation="generation"
                            :now="now"
                            :image-failed="failedImages[generation.id]"
                            @open="selectedId = $event.id"
                            @reuse="reuse"
                            @image-error="failedImages[$event.id] = true"
                        />
                    </div>

                    <nav
                        v-if="generations.meta.last_page > 1"
                        class="mt-6 flex items-center justify-between gap-3 text-sm"
                        aria-label="Pagination"
                    >
                        <Link
                            v-if="generations.links.prev"
                            :href="generations.links.prev"
                            preserve-scroll
                            class="rounded-lg border border-white/15 px-3 py-2 font-medium text-zinc-200 hover:bg-white/10"
                        >
                            ← Newer
                        </Link>
                        <span v-else class="text-zinc-600">← Newer</span>
                        <span class="text-zinc-500">
                            Page {{ generations.meta.current_page }} of
                            {{ generations.meta.last_page }}
                        </span>
                        <Link
                            v-if="generations.links.next"
                            :href="generations.links.next"
                            preserve-scroll
                            class="rounded-lg border border-white/15 px-3 py-2 font-medium text-zinc-200 hover:bg-white/10"
                        >
                            Older →
                        </Link>
                        <span v-else class="text-zinc-600">Older →</span>
                    </nav>
                </section>
            </div>
        </div>

        <DetailDrawer
            :generation="selected"
            :now="now"
            @close="selectedId = null"
            @reuse="reuse"
        />
    </AppLayout>
</template>
