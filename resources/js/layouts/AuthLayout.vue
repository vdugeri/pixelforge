<script setup lang="ts">
</script>

<template>
    <div
        class="flex min-h-full flex-col items-center justify-center px-4 py-12"
    >
        <div class="mb-8 text-center">
            <div
                class="mx-auto mb-3 grid h-11 w-11 place-items-center rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 text-lg font-black text-white shadow-lg shadow-indigo-200"
            >
                P
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                Prompt Edit
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Generate images with Pixelforge
            </p>
        </div>

        <div
            class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8"
        >
            <slot />
        </div>
    </div>
</template>
