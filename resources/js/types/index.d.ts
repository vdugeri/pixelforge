import '@inertiajs/core';

export interface User {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    credit_balance_nano_usd: number;
    /** Balance minus credit reserved for queued generations. */
    available_credit_nano_usd: number;
}

export interface FlashData {
    success?: string;
    error?: string;
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            app: {
                name: string;
                version: string;
            };
            auth: {
                user: User | null;
            };
            flash?: FlashData;
            errors: Record<string, string>;
        };

        flashDataType: FlashData;
    }
}
