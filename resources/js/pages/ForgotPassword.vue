<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthField from '../components/AuthField.vue';
import AuthPanel from '../components/AuthPanel.vue';

const page = usePage();
const form = useForm({ email: '' });
const submissionError = ref('');

function showSubmissionError() {
    submissionError.value = 'Could not request a reset link. Please try again.';
    return false;
}

function sendResetLink() {
    submissionError.value = '';
    form.clearErrors();
    form.transform(({ email }) => ({ email: email.trim().toLowerCase() }))
        .post('/forgot-password', {
            onHttpException: showSubmissionError,
            onNetworkError: showSubmissionError,
        });
}
</script>

<template>
    <AuthPanel title="Forgot password?">
        <p class="auth-copy">Enter the email address you use to sign in.</p>

        <form class="auth-form" @submit.prevent="sendResetLink">
            <AuthField
                v-model="form.email"
                name="email"
                label="Email address"
                type="email"
                autocomplete="email"
                maxlength="255"
                :error="form.errors.email"
                :readonly="form.processing"
            />
            <button type="submit" class="auth-button" :disabled="form.processing">
                {{ form.processing ? 'Sending…' : 'Send reset link' }}
            </button>
            <p v-if="submissionError" class="auth-error" role="alert">{{ submissionError }}</p>
            <p v-else-if="page.flash?.resetLinkStatus === 'requested' && !form.isDirty" role="status">
                If there’s a Betabook account for that address, a password reset link is on its way.
            </p>
        </form>

        <p class="auth-footer"><Link href="/login">Back to sign in</Link></p>
    </AuthPanel>
</template>
