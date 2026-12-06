<script setup>
import { Head, Link, useForm, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import AppHeader from "../components/AppHeader.vue";
import AuthField from "../components/AuthField.vue";

const props = defineProps({
    account: { type: Object, required: true },
});
const page = usePage();
const user = computed(() => page.props.auth.user);
const detailsForm = useForm({
    name: props.account.name,
    email: props.account.email,
    current_password: "",
});
const passwordForm = useForm({
    current_password: "",
    password: "",
    password_confirmation: "",
});
const detailsError = ref("");
const passwordError = ref("");
const name = computed(() => detailsForm.name.trim());
const email = computed(() => detailsForm.email.trim().toLowerCase());
const changingEmail = computed(() => email.value !== props.account.email);
const changingName = computed(() => name.value !== props.account.name);
const saving = computed(
    () => detailsForm.processing || passwordForm.processing,
);

function showDetailsError(response) {
    detailsError.value =
        response?.status === 429
            ? "Too many attempts. Try again in a minute."
            : "Could not save your account details. Please try again.";
    return false;
}

// Save the name and/or email address. If the email address is changed, the user will be logged out and will need to verify the new email before logging in again.
function saveDetails() {
    if (saving.value || (!changingName.value && !changingEmail.value)) return;

    detailsError.value = "";
    detailsForm.clearErrors();
    // A name change doesn't need a password or an email update.
    detailsForm
        .transform(({ current_password }) => ({
            ...(changingName.value ? { name: name.value } : {}),
            ...(changingEmail.value
                ? { email: email.value, current_password }
                : {}),
        }))
        .patch("/account/settings", {
            preserveScroll: true,
            onSuccess: ({ props: saved }) => {
                if (!saved.account) return;

                detailsForm.name = saved.account.name;
                detailsForm.email = saved.account.email;
                detailsForm.reset("current_password");
            },
            onError: () => detailsForm.reset("current_password"),
            onHttpException: showDetailsError,
            onNetworkError: () => showDetailsError(),
        });
}

function showPasswordError() {
    passwordError.value = "Could not change your password. Please try again.";
    return false;
}

function savePassword() {
    if (saving.value) return;

    passwordError.value = "";
    passwordForm.clearErrors();
    passwordForm.put("/password", {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
        onError: () => passwordForm.reset(),
        onHttpException: showPasswordError,
        onNetworkError: showPasswordError,
    });
}
</script>

<template>
    <Head title="Account settings" />
    <AppHeader />

    <main class="page-width settings-page">
        <Link :href="`/members/${user.id}`" class="profile-link profile-back"
            >Back to your profile</Link
        >
        <h1>Account settings</h1>

        <div class="settings-sections">
            <section
                class="settings-section"
                aria-labelledby="account-details-heading"
            >
                <h2 id="account-details-heading">Name and email</h2>
                <form class="settings-form" @submit.prevent="saveDetails">
                    <AuthField
                        v-model="detailsForm.name"
                        name="name"
                        label="Name"
                        autocomplete="name"
                        maxlength="255"
                        :readonly="detailsForm.processing"
                        :error="detailsForm.errors.name"
                    />
                    <AuthField
                        v-model="detailsForm.email"
                        name="email"
                        label="Email address"
                        type="email"
                        autocomplete="email"
                        maxlength="255"
                        hint="If you change your email, we’ll send a verification link to the new address."
                        :readonly="detailsForm.processing"
                        :error="detailsForm.errors.email"
                    />
                    <AuthField
                        v-if="changingEmail"
                        v-model="detailsForm.current_password"
                        name="email-current-password"
                        label="Current password"
                        type="password"
                        autocomplete="current-password"
                        hint="Confirm your password to change your email."
                        :readonly="detailsForm.processing"
                        :error="detailsForm.errors.current_password"
                    />
                    <Link
                        v-if="!user.emailVerified"
                        href="/verify-email"
                        class="profile-link verify-link"
                        >Verify email</Link
                    >
                    <button
                        type="submit"
                        class="auth-button"
                        :disabled="saving || (!changingName && !changingEmail)"
                    >
                        {{
                            detailsForm.processing ? "Saving…" : "Save details"
                        }}
                    </button>
                    <p v-if="detailsError" class="settings-error" role="alert">
                        {{ detailsError }}
                    </p>
                    <p
                        v-else-if="
                            !detailsForm.isDirty &&
                            page.flash?.accountStatus === 'email-changed'
                        "
                        role="status"
                    >
                        Email updated. Check your inbox for the verification
                        link.
                    </p>
                    <p
                        v-else-if="
                            !detailsForm.isDirty &&
                            page.flash?.accountStatus === 'details-saved'
                        "
                        role="status"
                    >
                        Account details saved.
                    </p>
                </form>
            </section>

            <section
                class="settings-section"
                aria-labelledby="change-password-heading"
            >
                <h2 id="change-password-heading">Change password</h2>
                <form class="settings-form" @submit.prevent="savePassword">
                    <input
                        type="hidden"
                        name="username"
                        :value="account.email"
                        autocomplete="username"
                    />
                    <AuthField
                        v-model="passwordForm.current_password"
                        name="current_password"
                        label="Current password"
                        type="password"
                        autocomplete="current-password"
                        :readonly="passwordForm.processing"
                        :error="passwordForm.errors.current_password"
                    />
                    <AuthField
                        v-model="passwordForm.password"
                        name="password"
                        label="New password"
                        type="password"
                        autocomplete="new-password"
                        minlength="8"
                        hint="Use at least 8 characters."
                        :readonly="passwordForm.processing"
                        :error="passwordForm.errors.password"
                    />
                    <AuthField
                        v-model="passwordForm.password_confirmation"
                        name="password_confirmation"
                        label="Confirm new password"
                        type="password"
                        autocomplete="new-password"
                        :readonly="passwordForm.processing"
                        :error="passwordForm.errors.password_confirmation"
                    />
                    <button
                        type="submit"
                        class="auth-button"
                        :disabled="saving"
                    >
                        {{
                            passwordForm.processing
                                ? "Changing password…"
                                : "Change password"
                        }}
                    </button>
                    <p v-if="passwordError" class="settings-error" role="alert">
                        {{ passwordError }}
                    </p>
                    <p
                        v-else-if="
                            !passwordForm.isDirty &&
                            page.flash?.passwordStatus === 'password-changed'
                        "
                        role="status"
                    >
                        Password changed.
                    </p>
                </form>
            </section>
        </div>
    </main>
</template>

<style scoped>
.settings-page {
    max-width: 880px;
    padding-block: 24px 48px;
}

.profile-back,
.verify-link {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    font-size: 14px;
}

.settings-page h1 {
    margin-block: 8px 24px;
    font-size: clamp(32px, 5vw, 40px);
    font-weight: 600;
    letter-spacing: -0.055em;
    line-height: 1.1;
}

.settings-sections {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 16px;
}

.settings-section {
    padding: 24px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.settings-section h2 {
    margin-bottom: 16px;
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.settings-form {
    display: grid;
    gap: 16px;
}

.settings-form .auth-button,
.verify-link {
    justify-self: start;
}

.settings-form > p {
    color: var(--weathered-ink);
    font-size: 14px;
    text-wrap: pretty;
}

.settings-form > .settings-error {
    color: var(--error-ink);
}

@media (max-width: 639px) {
    .settings-sections {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
