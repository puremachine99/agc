<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import GlobalSearch from '@/components/GlobalSearch.vue';
import GlobalSearchTrigger from '@/components/GlobalSearchTrigger.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center justify-between gap-4 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:grid md:grid-cols-[minmax(0,1fr)_minmax(16rem,36rem)_minmax(0,1fr)] md:px-4"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger class="-ml-1 shrink-0" />
            <div
                v-if="breadcrumbs && breadcrumbs.length > 0"
                class="min-w-0 truncate"
            >
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </div>
        </div>

        <!-- Long centered search bar from md up; an icon on phones. -->
        <div class="hidden md:block">
            <GlobalSearchTrigger />
        </div>

        <div class="flex items-center justify-end gap-1">
            <GlobalSearchTrigger compact class="md:hidden" />
            <ThemeToggle />
            <NotificationBell />
        </div>

        <GlobalSearch />
    </header>
</template>
