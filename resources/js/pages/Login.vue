<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthField from '../components/AuthField.vue';
import AuthPanel from '../components/AuthPanel.vue';

const form = useForm({ email: '', password: '' });
const submissionError = ref('');

function showSubmissionError() {
    submissionError.value = 'Could not sign in. Please try again.';
    return false;
}

function signIn() {
    submissionError.value = '';
    form.clearErrors();
    form.post('/login', {
        onError: () => form.reset('password'),
        onHttpException: showSubmissionError,
        onNetworkError: showSubmissionError,
    });
}
</script>

<template>
    <AuthPanel title="Sign in">
        <form action="/login" method="post" class="auth-form" @submit.prevent="signIn">
            <AuthField
                v-model="form.email"
                name="email"
                label="Email address"
                type="email"
                autocomplete="username"
                :error="form.errors.email"
            />
            <AuthField
                v-model="form.password"
                name="password"
                label="Password"
                type="password"
                autocomplete="current-password"
                :error="form.errors.password"
            />

            <p v-if="submissionError" class="auth-error" role="alert">{{ submissionError }}</p>

            <button type="submit" :disabled="form.processing" class="auth-button">
                {{ form.processing ? 'Signing in…' : 'Sign in' }}
            </button>
        </form>

        <p class="auth-footer">New to Betabook? <Link href="/register">Create account</Link></p>
    </AuthPanel>
</template>
