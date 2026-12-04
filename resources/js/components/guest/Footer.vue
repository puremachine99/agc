<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import AuthenticatedSessionController from '@/actions/App/Http/Controllers/Portal/AuthenticatedSessionController';
import { NAV_LINKS } from '@/lib/landing';

const page = usePage();
const year = new Date().getFullYear();
</script>

<template>
    <footer class="bg-net-ink text-white/70">
        <div
            class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-8 text-sm sm:px-6 md:flex-row md:items-center md:justify-between lg:px-8"
        >
            <p>&copy; {{ year }} {{ page.props.name }}</p>
            <nav
                aria-label="Navigasi footer"
                class="flex flex-wrap gap-x-5 gap-y-2"
            >
                <a
                    v-for="link in NAV_LINKS"
                    :key="link.href"
                    :href="link.href"
                    class="rounded hover:text-white focus-visible:ring-2 focus-visible:ring-net-lime focus-visible:outline-none"
                    >{{ link.label }}</a
                >
                <Link
                    :href="AuthenticatedSessionController.create()"
                    class="rounded hover:text-white focus-visible:ring-2 focus-visible:ring-net-lime focus-visible:outline-none"
                    >Portal Pelanggan</Link
                >
            </nav>
        </div>
    </footer>
</template>
