<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-700 dark:text-emerald-400">Make yourself at home</p>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-ink dark:text-gray-100">Account settings</h1>
        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Your climbing profile, account details, and security.</p>
    </x-slot>
    <div class="mx-auto max-w-4xl space-y-6 px-4 py-7 sm:px-6">
        <div class="rounded-2xl border border-gray-200/80 bg-white p-5 sm:p-8 dark:border-gray-700 dark:bg-gray-800">@include('profile.partials.update-climbing-profile-form')</div>
        <div class="rounded-2xl border border-gray-200/80 bg-white p-5 sm:p-8 dark:border-gray-700 dark:bg-gray-800">@include('profile.partials.update-profile-information-form')</div>
        <div class="rounded-2xl border border-gray-200/80 bg-white p-5 sm:p-8 dark:border-gray-700 dark:bg-gray-800">@include('profile.partials.update-password-form')</div>
        <div class="rounded-2xl border border-red-100 bg-white p-5 sm:p-8 dark:border-red-950 dark:bg-gray-800">@include('profile.partials.delete-user-form')</div>
    </div>
</x-app-layout>
