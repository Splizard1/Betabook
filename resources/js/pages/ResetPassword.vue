<script setup>
import { Link, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AuthField from "../components/AuthField.vue";
import AuthPanel from "../components/AuthPanel.vue";

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, required: true },
});
const form = useForm({
    token: props.token,
    email: props.email,
    password: "",
    password_confirmation: "",
});
const submissionError = ref("");

function showSubmissionError() {
    submissionError.value = "Could not reset your password. Please try again.";
    return false;
}

function resetPassword() {
    submissionError.value = "";
    form.clearErrors();
    form.transform((data) => ({
        ...data,
        email: data.email.trim().toLowerCase(),
    })).post("/reset-password", {
        onError: () => form.reset("password", "password_confirmation"),
        onHttpException: showSubmissionError,
        onNetworkError: showSubmissionError,
    });
}
</script>

<template>
    <AuthPanel title="Reset password">
        <form class="auth-form" @submit.prevent="resetPassword">
            <AuthField
                v-model="form.email"
                name="email"
                label="Email address"
                type="email"
                autocomplete="username"
                maxlength="255"
                :error="form.errors.email"
                :readonly="form.processing"
            />
            <AuthField
                v-model="form.password"
                name="password"
                label="New password"
                type="password"
                autocomplete="new-password"
                minlength="8"
                hint="Use at least 8 characters."
                :error="form.errors.password"
                :readonly="form.processing"
            />
            <AuthField
                v-model="form.password_confirmation"
                name="password_confirmation"
                label="Confirm new password"
                type="password"
                autocomplete="new-password"
                :error="form.errors.password_confirmation"
                :readonly="form.processing"
            />
            <p v-if="form.errors.token" class="auth-error" role="alert">
                {{ form.errors.token }}
            </p>
            <p v-if="submissionError" class="auth-error" role="alert">
                {{ submissionError }}
            </p>
            <button
                type="submit"
                class="auth-button"
                :disabled="form.processing"
            >
                {{ form.processing ? "Resetting…" : "Reset password" }}
            </button>
        </form>

        <p class="auth-footer">
            <Link href="/forgot-password">Request a new reset link</Link>
        </p>
    </AuthPanel>
</template>
