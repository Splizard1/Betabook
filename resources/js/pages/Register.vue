<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthField from '../components/AuthField.vue';
import AuthPanel from '../components/AuthPanel.vue';

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
const submissionError = ref('');

function showSubmissionError() {
    submissionError.value = 'Could not create your account. Please try again.';
    return false;
}

function register() {
    submissionError.value = '';
    form.clearErrors();
    form.transform((data) => ({ ...data, email: data.email.trim().toLowerCase() })).post('/register', {
        onError: () => form.reset('password', 'password_confirmation'),
        onHttpException: showSubmissionError,
        onNetworkError: showSubmissionError,
    });
}
</script>

<template>
    <AuthPanel title="Create account">
        <form action="/register" method="post" class="auth-form" @submit.prevent="register">
            <AuthField
                v-model="form.name"
                name="name"
                label="Name"
                autocomplete="name"
                maxlength="255"
                :error="form.errors.name"
            />
            <AuthField
                v-model="form.email"
                name="email"
                label="Email address"
                type="email"
                autocomplete="username"
                maxlength="255"
                :error="form.errors.email"
            />
            <AuthField
                v-model="form.password"
                name="password"
                label="Password"
                type="password"
                autocomplete="new-password"
                minlength="8"
                hint="Use at least 8 characters."
                :error="form.errors.password"
            />
            <AuthField
                v-model="form.password_confirmation"
                name="password_confirmation"
                label="Confirm password"
                type="password"
                autocomplete="new-password"
                :error="form.errors.password_confirmation"
            />

            <p v-if="submissionError" class="auth-error" role="alert">{{ submissionError }}</p>

            <button type="submit" :disabled="form.processing" class="auth-button">
                {{ form.processing ? 'Creating account…' : 'Create account' }}
            </button>
        </form>

        <p class="auth-footer">Already have an account? <Link href="/login">Sign in</Link></p>
    </AuthPanel>
</template>
