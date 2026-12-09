<script setup>
import { Head } from "@inertiajs/vue3";
import AppHeader from "../components/AppHeader.vue";
import PostList from "../components/PostList.vue";
</script>

<template>
    <Head title="Saved posts" />
    <AppHeader />

    <main class="page-width page-spacing">
        <PostList
            endpoint="/api/saved-posts"
            title="Saved posts"
            empty-message="Posts you bookmark will appear here."
            primary-heading
            saved-only
        />
    </main>
</template>
