<script setup lang="ts">
import GuestFooter from '@/components/guest/Footer.vue';
import GuestNavbar from '@/components/guest/Navbar.vue';
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background">
        <GuestNavbar />
        <main class="flex-1">
            <slot />
        </main>
        <GuestFooter />
    </div>
</template>
