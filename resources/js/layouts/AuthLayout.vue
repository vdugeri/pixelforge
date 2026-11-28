<script setup lang="ts"></script>

<template>
    <div class="flex min-h-full flex-col items-center justify-center px-4 py-12">
        <div class="mb-8 text-center">
            <div
                class="mx-auto mb-3 grid h-10 w-10 place-items-center rounded-lg bg-white text-base font-black text-zinc-900"
            >
                P
            </div>
            <h1 class="text-xl font-semibold tracking-tight text-white">
                Prompt Edit
            </h1>
            <p class="mt-1 text-sm text-zinc-400">
                Generate images with Pixelforge
            </p>
        </div>

        <div class="surface w-full max-w-md p-6 sm:p-8">
            <slot />
        </div>
    </div>
</template>
