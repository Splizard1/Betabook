<script setup>
import { Link, useForm, usePage } from "@inertiajs/vue3";
import { ref } from "vue";
import AuthPanel from "../components/AuthPanel.vue";

defineProps({ email: { type: String, required: true } });

const page = usePage();
const form = useForm({});
const resendError = ref("");

function showResendError(
    message = "Could not send the email. Please try again.",
) {
    resendError.value = message;
    return false;
}

function resend() {
    resendError.value = "";
    form.post("/email/verification-notification", {
        preserveScroll: true,
        onHttpException: (response) =>
            response.status === 429
                ? showResendError("Too many requests. Try again in a minute.")
                : showResendError(),
        onNetworkError: () => showResendError(),
    });
}
</script>

<template>
    <AuthPanel title="Check your email">
        <p class="verification-copy">
            Open the verification link sent to
            <strong>{{ email }}</strong> to get started on Betabook.
        </p>

        <form
            action="/email/verification-notification"
            method="post"
            class="auth-form"
            @submit.prevent="resend"
        >
            <button
                type="submit"
                :disabled="form.processing"
                class="auth-button"
            >
                {{ form.processing ? "Sending…" : "Resend verification email" }}
            </button>
            <p v-if="resendError" class="auth-error" role="alert">
                {{ resendError }}
            </p>
            <p
                v-else-if="page.flash?.verificationStatus === 'link-sent'"
                class="verification-copy"
                role="status"
            >
                A new verification link is on its way.
            </p>
        </form>

        <p class="auth-footer"><Link href="/">Browse the feed</Link></p>
    </AuthPanel>
</template>

<style scoped>
.verification-copy {
    color: var(--weathered-ink);
    line-height: 1.5;
    overflow-wrap: anywhere;
    text-wrap: pretty;
}

.verification-copy + .auth-form {
    margin-top: 16px;
}
</style>
