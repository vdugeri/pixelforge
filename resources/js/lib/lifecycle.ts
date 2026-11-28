import type { Generation } from '@/types/domain';

export type Stage = 'submitting' | 'queued' | 'generating' | 'done' | 'failed';

/** Past this, tell the user it is taking longer than usual (before the 15 min watchdog). */
export const SLOW_AFTER_MS = 10 * 60 * 1000;

export function stageOf(generation: Generation): Stage {
    switch (generation.status) {
        case 'succeeded':
            return 'done';
        case 'failed':
            return 'failed';
        case 'processing':
            return 'generating';
        default:
            return generation.accepted_by_provider ? 'queued' : 'submitting';
    }
}

export const STAGE_LABEL: Record<Stage, string> = {
    submitting: 'Submitting',
    queued: 'Queued',
    generating: 'Generating',
    done: 'Done',
    failed: 'Failed',
};

/** Progress segments filled for an in-flight stage (of 3). */
export function stageProgress(stage: Stage): number {
    return { submitting: 1, queued: 2, generating: 3, done: 3, failed: 0 }[stage];
}

export function elapsedMs(generation: Generation, now: number): number {
    const started = generation.created_at
        ? new Date(generation.created_at).getTime()
        : now;

    return Math.max(0, now - started);
}

/** 42s -> "0:42", 12m05s -> "12:05" */
export function formatElapsed(ms: number): string {
    const totalSeconds = Math.floor(ms / 1000);
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = String(totalSeconds % 60).padStart(2, '0');

    return `${minutes}:${seconds}`;
}
