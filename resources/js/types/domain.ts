export type GenerationStatus = 'queued' | 'processing' | 'succeeded' | 'failed';

export interface GenerationTokens {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
    total_tokens: number;
}

export interface Generation {
    id: number;
    reference: string;
    prompt: string;
    size: string;
    quality: string;
    status: GenerationStatus;
    /** False while we are still trying to hand the request to the provider. */
    accepted_by_provider: boolean;
    reference_image_urls: string[];
    estimated_provider_cost_nano_usd: number;
    estimated_user_cost_nano_usd: number;
    actual_provider_cost_nano_usd: number | null;
    actual_user_cost_nano_usd: number | null;
    tokens: GenerationTokens | null;
    image_url: string | null;
    image_url_expires_at: string | null;
    failure_code: string | null;
    failure_message: string | null;
    created_at: string | null;
    completed_at: string | null;
}

export interface PaginatorLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface GenerationPaginator {
    data: Generation[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
}

export interface Balance {
    balance_nano_usd: number;
    available_nano_usd: number;
}

export interface EstimateTokenBreakdown {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
    total_tokens: number;
}

export interface PriceRange {
    min_user_cost_nano_usd: number;
    max_user_cost_nano_usd: number;
}

export interface EstimateResponse {
    /** Range for the selected quality (null if the rate card lacks it). */
    range: PriceRange | null;
    /** Range for every quality at the current prompt, size and references. */
    quality_options: Record<string, PriceRange>;
    data: {
        tokens: EstimateTokenBreakdown;
        estimated_provider_cost_nano_usd: number;
        estimated_user_cost_nano_usd: number;
        estimated_provider_cost_usd: string;
        estimated_user_cost_usd: string;
    };
    markup_percent: number;
    disclaimer: string;
}

export interface GenerationOptions {
    sizes: string[];
    qualities: string[];
    default_size: string;
    default_quality: string;
    prompt_max_length: number;
    max_reference_images: number;
    markup_percent: number;
}

export interface LedgerEntry {
    id: number;
    type: 'generation_charge' | 'credit_purchase' | 'adjustment';
    amount_nano_usd: number;
    description: string;
    created_at: string | null;
}

export interface ReportDay {
    date: string;
    is_current_day: boolean;
    has_usage: boolean;
    revenue_nano_usd: number;
    provider_cost_usage_nano_usd: number;
    provider_cost_local_nano_usd: number;
    provider_cost_local_current_key_nano_usd: number;
    provider_cost_other_keys_nano_usd: number;
    profit_nano_usd: number;
    provider_cost_delta_nano_usd: number;
    generations_usage: number;
    generations_local: number;
    generations_local_current_key: number;
    generations_other_keys: number;
    tokens_usage: GenerationTokens;
    tokens_local_current_key: GenerationTokens;
    tokens_local_all_keys: GenerationTokens;
}

export interface ReportUserRow {
    user_id: number;
    name: string;
    email: string | null;
    revenue_nano_usd: number;
    provider_cost_nano_usd: number;
    profit_nano_usd: number;
    generations: number;
}

export interface IntegrationHealth {
    key_fingerprint: string | null;
    webhook_secret_fingerprint: string | null;
    expected_webhook_url: string | null;
    events_last_24h: number;
    last_event_received_at: string | null;
    latest_generation_at: string | null;
    generations_last_24h: number;
    generations_with_events_last_24h: number;
    webhook_stale: boolean;
    webhook_healthy: boolean;
    last_usage_sync_at: string | null;
    checked_at: string;
}

export interface AdminReport {
    range: { from: string; to: string };
    days: ReportDay[];
    per_user: ReportUserRow[];
    totals: {
        revenue_nano_usd: number;
        provider_cost_usage_nano_usd: number;
        provider_cost_local_nano_usd: number;
        provider_cost_local_current_key_nano_usd: number;
        provider_cost_other_keys_nano_usd: number;
        profit_nano_usd: number;
        generations_usage: number;
        generations_local: number;
        generations_local_current_key: number;
        generations_other_keys: number;
        provider_cost_delta_nano_usd: number;
        margin_percent: number | null;
    };
    tokens: {
        usage: GenerationTokens;
        local: GenerationTokens;
        local_all_keys: GenerationTokens;
    };
    reconciliation: {
        provider_cost_delta_nano_usd: number;
        tokens_match: boolean;
        missing_usage_days: string[];
        current_key_fingerprint: string | null;
        other_keys: {
            generations: number;
            provider_cost_nano_usd: number;
            tokens: GenerationTokens;
        };
    };
    integration: IntegrationHealth;
    last_synced_at: string | null;
}
