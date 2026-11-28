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

export interface EstimateResponse {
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
    profit_nano_usd: number;
    provider_cost_delta_nano_usd: number;
    generations_usage: number;
    generations_local: number;
    tokens_usage: GenerationTokens;
    tokens_local: GenerationTokens;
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

export interface AdminReport {
    range: { from: string; to: string };
    days: ReportDay[];
    per_user: ReportUserRow[];
    totals: {
        revenue_nano_usd: number;
        provider_cost_usage_nano_usd: number;
        provider_cost_local_nano_usd: number;
        profit_nano_usd: number;
        generations_usage: number;
        generations_local: number;
        provider_cost_delta_nano_usd: number;
        margin_percent: number | null;
    };
    tokens: {
        usage: GenerationTokens;
        local: GenerationTokens;
    };
    reconciliation: {
        provider_cost_delta_nano_usd: number;
        tokens_match: boolean;
        missing_usage_days: string[];
    };
    last_synced_at: string | null;
}
