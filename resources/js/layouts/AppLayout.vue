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
const availableCredit = computed(
    () => user.value?.available_credit_nano_usd ?? 0,
);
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
        { label: 'Credits', href: '/credits' },
    ];

    if (user.value?.is_admin) {
        items.push({ label: 'Admin', href: '/admin/report' });
    }

    return items;
});

const isActive = (href: string): boolean =>
    page.url === href ||
    page.url.startsWith(`${href}?`) ||
    (href === '/admin/report' && page.url.startsWith('/admin'));
</script>

<template>
    <div class="flex min-h-full flex-col">
        <header
            class="relative z-20 border-b border-white/10 bg-zinc-950/80 backdrop-blur"
        >
            <div
                class="mx-auto flex items-center justify-between gap-4 px-4 py-3 sm:px-6"
                :class="wide ? 'max-w-[1600px]' : 'max-w-6xl'"
            >
                <div class="flex items-center gap-6">
                    <Link
                        href="/studio"
                        class="flex items-center gap-2 text-sm font-semibold tracking-tight text-white"
                    >
                        <span
                            class="grid h-7 w-7 place-items-center rounded-md bg-white text-xs font-black text-zinc-900"
                        >
                            P
                        </span>
                        <span class="hidden whitespace-nowrap sm:inline">
                            Prompt Edit
                        </span>
                    </Link>

                    <nav class="hidden items-center gap-1 md:flex" aria-label="Main">
                        <Link
                            v-for="item in nav"
                            :key="item.href"
                            :href="item.href"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium transition"
                            :class="
                                isActive(item.href)
                                    ? 'bg-white/10 text-white'
                                    : 'text-zinc-400 hover:bg-white/5 hover:text-white'
                            "
                            :aria-current="isActive(item.href) ? 'page' : undefined"
                        >
                            {{ item.label }}
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <div ref="creditRoot" class="relative">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-zinc-900 px-3 py-1.5 text-sm font-semibold text-zinc-100 hover:border-white/30"
                            aria-haspopup="true"
                            :aria-expanded="creditOpen"
                            :aria-label="`Available credit ${balance}`"
                            @click="creditOpen = !creditOpen"
                        >
                            {{ balance }}
                            <span class="text-zinc-500" aria-hidden="true">▾</span>
                        </button>

                        <div
                            v-if="creditOpen"
                            class="surface absolute right-0 top-full z-30 mt-2 w-72 p-4 text-sm shadow-2xl"
                        >
                            <dl class="space-y-2">
                                <div class="flex justify-between gap-3">
                                    <dt class="text-zinc-400">Balance</dt>
                                    <dd class="tabular-nums text-zinc-100">
                                        {{ formatUsd(rawBalance) }}
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-zinc-400">Reserved for queued work</dt>
                                    <dd class="tabular-nums text-zinc-100">
                                        −{{ formatUsd(reserved) }}
                                    </dd>
                                </div>
                                <div
                                    class="flex justify-between gap-3 border-t border-white/10 pt-2 font-semibold"
                                >
                                    <dt class="text-white">Available</dt>
                                    <dd class="tabular-nums text-white">
                                        {{ formatUsd(availableCredit) }}
                                    </dd>
                                </div>
                            </dl>
                            <p class="mt-2 text-xs text-zinc-500">
                                Reserved credit is released if a generation fails.
                            </p>
                            <Link
                                href="/credits"
                                class="btn btn-primary mt-3 w-full"
                                @click="creditOpen = false"
                            >
                                Credits and ledger
                            </Link>
                        </div>
                    </div>

                    <span class="hidden text-sm text-zinc-400 lg:inline">
                        {{ user?.name }}
                    </span>

                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        class="whitespace-nowrap rounded-lg px-2.5 py-1.5 text-sm font-medium text-zinc-400 hover:bg-white/5 hover:text-white"
                    >
                        Log out
                    </Link>

                    <button
                        type="button"
                        class="rounded-lg p-2 text-zinc-400 hover:bg-white/5 hover:text-white md:hidden"
                        aria-label="Toggle navigation"
                        :aria-expanded="mobileOpen"
                        @click="mobileOpen = !mobileOpen"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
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
                class="border-t border-white/10 px-4 py-3 md:hidden"
                aria-label="Main"
            >
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="block rounded-lg px-3 py-2 text-sm font-medium text-zinc-300 hover:bg-white/5 hover:text-white"
                    @click="mobileOpen = false"
                >
                    {{ item.label }}
                </Link>
            </nav>
        </header>

        <main
            class="mx-auto w-full flex-1 px-4 py-6 sm:px-6"
            :class="wide ? 'max-w-[1600px]' : 'max-w-6xl'"
        >
            <FlashMessages />
            <slot />
        </main>

        <footer class="border-t border-white/10 py-5 text-center text-xs text-zinc-600">
            Images generated with Pixelforge · prices in USD · demo credits only
        </footer>
    </div>
</template>
