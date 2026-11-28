export interface MoneyFormatOptions {
    minDecimals?: number;
    maxDecimals?: number;
    signed?: boolean;
}

const NANO_PER_USD = 1_000_000_000;

export function formatNanoUsd(
    nano: number | null | undefined,
    options: MoneyFormatOptions = {},
): string {
    if (nano === null || nano === undefined || Number.isNaN(nano)) {
        return '—';
    }

    const minDecimals = options.minDecimals ?? 2;
    const maxDecimals = options.maxDecimals ?? 9;
    const negative = nano < 0;
    const absolute = Math.abs(Math.trunc(nano));
    const whole = Math.floor(absolute / NANO_PER_USD);
    let fraction = String(absolute % NANO_PER_USD).padStart(9, '0');

    fraction = fraction.slice(0, maxDecimals).replace(/0+$/, '');
    fraction = fraction.padEnd(minDecimals, '0');

    const sign = negative ? '-' : options.signed ? '+' : '';
    const body = fraction === '' ? String(whole) : `${whole}.${fraction}`;

    return `${sign}$${body}`;
}

export function formatTokens(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat('en-US').format(value);
}

export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-US', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-US', { dateStyle: 'medium' }).format(
        new Date(value),
    );
}

/**
 * Friendly money for display: rounds (never truncates) to `maxDecimals`, so a
 * charge of $0.3818875 reads $0.3819. Keep `formatNanoUsd` for exact figures
 * (tooltips, ledger detail).
 */
export function formatUsd(
    nano: number | null | undefined,
    options: { minDecimals?: number; maxDecimals?: number } = {},
): string {
    if (nano === null || nano === undefined || Number.isNaN(nano)) {
        return '—';
    }

    const maxDecimals = options.maxDecimals ?? 4;
    const unit = 10 ** (9 - maxDecimals);
    const rounded = Math.sign(nano) * Math.round(Math.abs(nano) / unit) * unit;

    return formatNanoUsd(rounded, {
        minDecimals: options.minDecimals ?? 2,
        maxDecimals,
    });
}

/**
 * "$0.058–0.086": a compact estimate range at three decimals, collapsing to one
 * figure when both ends round the same.
 */
export function formatUsdRange(min: number, max: number): string {
    const low = formatUsd(min, { maxDecimals: 3 });
    const high = formatUsd(max, { maxDecimals: 3 });

    return low === high ? high : `${low}–${high.replace('$', '')}`;
}
