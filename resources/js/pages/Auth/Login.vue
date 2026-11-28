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
        <h2 class="page-title">Sign in</h2>
        <p class="muted mt-1">Use the demo account or one you registered.</p>

        <form class="mt-6 space-y-4" @submit.prevent="submit">
            <div>
                <label for="email" class="field-label">Email</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="email"
                    required
                    autofocus
                    class="field"
                />
                <p v-if="form.errors.email" class="field-error">
                    {{ form.errors.email }}
                </p>
            </div>

            <div>
                <label for="password" class="field-label">Password</label>
                <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="field"
                />
                <p v-if="form.errors.password" class="field-error">
                    {{ form.errors.password }}
                </p>
            </div>

            <label class="flex items-center gap-2 text-sm text-zinc-400">
                <input
                    v-model="form.remember"
                    type="checkbox"
                    class="h-4 w-4 rounded border-white/20 bg-zinc-950 accent-white"
                />
                Remember me
            </label>

            <button
                type="submit"
                :disabled="form.processing"
                class="btn btn-primary w-full"
            >
                {{ form.processing ? 'Signing in…' : 'Sign in' }}
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-zinc-400">
            No account?
            <Link href="/register" class="link">Create one</Link>
        </p>

        <div class="mt-6 rounded-lg border border-white/10 bg-zinc-950 p-3 text-xs text-zinc-500">
            <p class="font-medium text-zinc-300">Demo accounts (after seeding)</p>
            <p>demo@example.com / password · admin@example.com / password</p>
        </div>
    </AuthLayout>
</template>
