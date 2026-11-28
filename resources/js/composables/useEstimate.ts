import { onBeforeUnmount, ref, watch } from 'vue';
import { useHttp } from '@inertiajs/vue3';
import type { EstimateResponse } from '@/types/domain';

interface EstimateInput {
    prompt: string;
    size: string;
    quality: string;
    reference_image_urls: string[];
}

/**
 * Debounced price estimate for a prompt form. Keeps the previous estimate
 * on screen while a new one is in flight so prices do not flicker, and ignores
 * responses that arrive after a newer request was made.
 */
export function useEstimate(form: EstimateInput) {
    const http = useHttp<EstimateInput, EstimateResponse>({
        prompt: '',
        size: form.size,
        quality: form.quality,
        reference_image_urls: [],
    });

    const estimate = ref<EstimateResponse | null>(null);
    const error = ref<string | null>(null);
    const estimating = ref(false);

    let debounce: ReturnType<typeof setTimeout> | undefined;
    let requestId = 0;

    function usableReferences(): string[] {
        return form.reference_image_urls
            .map((url) => url.trim())
            .filter((url) => url !== '');
    }

    async function refresh(): Promise<void> {
        if (form.prompt.trim() === '') {
            estimate.value = null;
            error.value = null;

            return;
        }

        const current = ++requestId;
        estimating.value = true;
        error.value = null;

        http.prompt = form.prompt;
        http.size = form.size;
        http.quality = form.quality;
        http.reference_image_urls = usableReferences();

        try {
            const response = await http.post('/generations/estimate');

            if (current === requestId) {
                if (response) {
                    estimate.value = response;
                } else {
                    estimate.value = null;
                    error.value =
                        Object.values(http.errors)[0] ??
                        'Check the reference image URLs and try again.';
                }
            }
        } catch (caught: unknown) {
            if (current === requestId) {
                estimate.value = null;
                error.value =
                    (
                        caught as {
                            response?: { data?: { message?: string } };
                        }
                    ).response?.data?.message ??
                    'Could not price this generation. Try again shortly.';
            }
        } finally {
            if (current === requestId) {
                estimating.value = false;
            }
        }
    }

    watch(
        () => [
            form.prompt,
            form.size,
            form.quality,
            form.reference_image_urls.join('|'),
        ],
        () => {
            if (debounce) {
                clearTimeout(debounce);
            }

            debounce = setTimeout(() => void refresh(), 300);
        },
        { immediate: true },
    );

    onBeforeUnmount(() => {
        if (debounce) {
            clearTimeout(debounce);
        }
    });

    return { estimate, error, estimating, http };
}
