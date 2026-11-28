<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import FlashMessages from '@/components/FlashMessages.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);

const sections = [{ label: 'Report', href: '/admin/report' }];

const isActive = (href: string): boolean =>
    page.url === href || page.url.startsWith(`${href}?`);
</script>

<template>
    <div class="flex min-h-full flex-col">
        <!-- Distinct from the consumer shell so operators always know where they are. -->
        <header class="relative z-20 border-b border-amber-400/30 bg-zinc-950">
            <div
                class="mx-auto flex max-w-[1400px] items-center justify-between gap-4 px-4 py-3 sm:px-6"
            >
                <div class="flex items-center gap-4">
                    <span
                        class="rounded-md bg-amber-400/15 px-2 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-300"
                    >
                        Admin
                    </span>
                    <nav class="flex items-center gap-1" aria-label="Admin">
                        <Link
                            v-for="item in sections"
                            :key="item.href"
                            :href="item.href"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium"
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

                <div class="flex items-center gap-3 text-sm">
                    <span class="hidden text-zinc-500 sm:inline">{{ user?.email }}</span>
                    <Link
                        href="/studio"
                        class="rounded-lg border border-white/15 px-3 py-1.5 font-medium text-zinc-200 hover:bg-white/10"
                    >
                        ← Back to Studio
                    </Link>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-[1400px] flex-1 px-4 py-6 sm:px-6">
            <FlashMessages />
            <slot />
        </main>
    </div>
</template>
