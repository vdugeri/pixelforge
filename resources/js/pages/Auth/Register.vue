<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/layouts/AuthLayout.vue';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = (): void => {
    form.post('/register', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Create an account" />

    <AuthLayout>
        <h2 class="page-title">Create an account</h2>
        <p class="muted mt-1">New accounts start with $5.00 of demo credit.</p>

        <form class="mt-6 space-y-4" @submit.prevent="submit">
            <div>
                <label for="name" class="field-label">Name</label>
                <input
                    id="name"
                    v-model="form.name"
                    type="text"
                    autocomplete="name"
                    required
                    autofocus
                    class="field"
                />
                <p v-if="form.errors.name" class="field-error">
                    {{ form.errors.name }}
                </p>
            </div>

            <div>
                <label for="email" class="field-label">Email</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="email"
                    required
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
                    autocomplete="new-password"
                    required
                    class="field"
                />
                <p v-if="form.errors.password" class="field-error">
                    {{ form.errors.password }}
                </p>
            </div>

            <div>
                <label for="password_confirmation" class="field-label">
                    Confirm password
                </label>
                <input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    required
                    class="field"
                />
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="btn btn-primary w-full"
            >
                {{ form.processing ? 'Creating account…' : 'Create account' }}
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-zinc-400">
            Already registered?
            <Link href="/login" class="link">Sign in</Link>
        </p>
    </AuthLayout>
</template>
