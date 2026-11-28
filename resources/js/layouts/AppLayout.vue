<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import FlashMessages from '@/components/FlashMessages.vue';
import { formatUsd } from '@/lib/money';

defineProps<{ wide?: boolean }>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const balance = computed(() =>
    formatUsd(user.value?.available_credit_nano_usd ?? 0),
);
const mobileOpen = ref(false);

// Credit popover: balance, what queued work has reserved, and what is spendable.
const creditOpen = ref(false);
const creditRoot = ref<HTMLElement | null>(null);
const rawBalance = computed(() => user.value?.credit_balance_nano_usd ?? 0);
const availableCredit = computed(() => user.value?.available_credit_nano_usd ?? 0);
const reserved = computed(() => rawBalance.value - availableCredit.value);

function onDocumentClick(event: MouseEvent): void {
    if (creditRoot.value && !creditRoot.value.contains(event.target as Node)) {
        creditOpen.value = false;
    }
}

function onEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        creditOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onEscape);
});

const nav = computed(() => {
    const items = [
        { label: 'Studio', href: '/studio' },
        { label: 'History', href: '/generations' },
        { label: 'Create', href: '/generations/create' },
        { label: 'Credits', href: '/credits' },
    ];

    if (user.value?.is_admin) {
        items.push({ label: 'Admin report', href: '/admin/report' });
    }

    return items;
});

const isActive = (href: string): boolean =>
    page.url === href || page.url.startsWith(`${href}?`);
</script>

<template>
    <div class="flex min-h-full flex-col">
        <header class="relative z-20 border-b border-slate-200 bg-white/90 backdrop-blur">
            <div
                class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 sm:px-6"
            >
                <div class="flex items-center gap-8">
                    <Link
                        href="/generations"
                        class="flex items-center gap-2 text-base font-bold tracking-tight text-slate-900"
                    >
                        <span
                            class="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600 text-sm font-black text-white"
                        >
                            P
                        </span>
                        <span class="hidden whitespace-nowrap sm:inline">Prompt Edit</span>
                    </Link>

                    <nav class="hidden items-center gap-1 md:flex">
                        <Link
                            v-for="item in nav"
                            :key="item.href"
                            :href="item.href"
                            class="rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="
                                isActive(item.href)
                                    ? 'bg-indigo-50 text-indigo-700'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                            "
                        >
                            {{ item.label }}
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <div ref="creditRoot" class="relative">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 shadow-xs hover:border-indigo-200 hover:text-indigo-700"
                            aria-haspopup="true"
                            :aria-expanded="creditOpen"
                            :aria-label="`Available credit ${balance}`"
                            @click="creditOpen = !creditOpen"
                        >
                            {{ balance }}
                            <span class="text-slate-400" aria-hidden="true">▾</span>
                        </button>

                        <div
                            v-if="creditOpen"
                            class="absolute right-0 top-full z-30 mt-2 w-72 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-lg"
                        >
                            <dl class="space-y-2">
                                <div class="flex justify-between gap-3">
                                    <dt class="text-slate-500">Balance</dt>
                                    <dd class="tabular-nums text-slate-900">{{ formatUsd(rawBalance) }}</dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-slate-500">Reserved for queued work</dt>
                                    <dd class="tabular-nums text-slate-900">−{{ formatUsd(reserved) }}</dd>
                                </div>
                                <div class="flex justify-between gap-3 border-t border-slate-100 pt-2 font-semibold">
                                    <dt class="text-slate-900">Available</dt>
                                    <dd class="tabular-nums text-slate-900">{{ formatUsd(availableCredit) }}</dd>
                                </div>
                            </dl>
                            <p class="mt-2 text-xs text-slate-400">
                                Reserved credit is released if a generation fails.
                            </p>
                            <Link
                                href="/credits"
                                class="mt-3 block rounded-lg bg-slate-900 px-3 py-2 text-center text-sm font-semibold text-white hover:bg-slate-800"
                                @click="creditOpen = false"
                            >
                                Credits and ledger
                            </Link>
                        </div>
                    </div>

                    <span class="hidden text-sm text-slate-600 sm:inline">
                        {{ user?.name }}
                    </span>

                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                    >
                        Log out
                    </Link>

                    <button
                        type="button"
                        class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 md:hidden"
                        aria-label="Toggle navigation"
                        @click="mobileOpen = !mobileOpen"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                            <path
                                fill-rule="evenodd"
                                d="M3 5.75A.75.75 0 013.75 5h12.5a.75.75 0 010 1.5H3.75A.75.75 0 013 5.75zm0 4.25a.75.75 0 01.75-.75h12.5a.75.75 0 010 1.5H3.75A.75.75 0 013 10zm0 4.25a.75.75 0 01.75-.75h12.5a.75.75 0 010 1.5H3.75a.75.75 0 01-.75-.75z"
                                clip-rule="evenodd"
                            />
                        </svg>
                    </button>
                </div>
            </div>

            <nav
                v-if="mobileOpen"
                class="border-t border-slate-200 px-4 py-3 md:hidden"
            >
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="block rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    @click="mobileOpen = false"
                >
                    {{ item.label }}
                </Link>
            </nav>
        </header>

        <main
            class="mx-auto w-full flex-1 px-4 py-8 sm:px-6"
            :class="wide ? 'max-w-[1600px]' : 'max-w-6xl'"
        >
            <FlashMessages />
            <slot />
        </main>

        <footer
            class="border-t border-slate-200 py-6 text-center text-xs text-slate-400"
        >
            Images generated with Pixelforge · prices in USD · demo credits only
        </footer>
    </div>
</template>
