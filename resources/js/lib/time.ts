export interface TimeRemaining {
    expired: boolean;
    /** Under two hours left: worth nudging the user to save the file. */
    urgent: boolean;
    label: string;
}

const TWO_HOURS_MS = 2 * 60 * 60 * 1000;

/**
 * Human countdown to an ISO timestamp, e.g. "5h 12m" or "42m". `now` is
 * injectable so callers can drive it from a ticking ref (and tests from a
 * fixed instant).
 */
export function timeRemaining(
    iso: string | null | undefined,
    now: number = Date.now(),
): TimeRemaining | null {
    if (!iso) {
        return null;
    }

    const target = new Date(iso).getTime();

    if (Number.isNaN(target)) {
        return null;
    }

    const ms = target - now;

    if (ms <= 0) {
        return { expired: true, urgent: false, label: 'Expired' };
    }

    const totalMinutes = Math.ceil(ms / 60_000);
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    return {
        expired: false,
        urgent: ms < TWO_HOURS_MS,
        label: hours > 0 ? `${hours}h ${minutes}m` : `${minutes}m`,
    };
}
