<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/layouts/AuthLayout.vue';

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = (): void => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Sign in" />

    <AuthLayout>
        <h2 class="text-lg font-semibold text-slate-900">Sign in</h2>
        <p class="mt-1 text-sm text-slate-500">
            Use the demo account or one you registered.
        </p>

        <form class="mt-6 space-y-4" @submit.prevent="submit">
            <div>
                <label
                    for="email"
                    class="mb-1 block text-sm font-medium text-slate-700"
                >
                    Email
                </label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="email"
                    required
                    autofocus
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                />
                <p v-if="form.errors.email" class="mt-1 text-sm text-rose-600">
                    {{ form.errors.email }}
                </p>
            </div>

            <div>
                <label
                    for="password"
                    class="mb-1 block text-sm font-medium text-slate-700"
                >
                    Password
                </label>
                <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                />
                <p v-if="form.errors.password" class="mt-1 text-sm text-rose-600">
                    {{ form.errors.password }}
                </p>
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input
                    v-model="form.remember"
                    type="checkbox"
                    class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                />
                Remember me
            </label>

            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-60"
            >
                {{ form.processing ? 'Signing in…' : 'Sign in' }}
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-500">
            No account?
            <Link
                href="/register"
                class="font-semibold text-indigo-600 hover:text-indigo-500"
            >
                Create one
            </Link>
        </p>

        <div class="mt-6 rounded-lg bg-slate-50 p-3 text-xs text-slate-500">
            <p class="font-medium text-slate-600">Demo accounts (after seeding)</p>
            <p>demo@example.com / password · admin@example.com / password</p>
        </div>
    </AuthLayout>
</template>
