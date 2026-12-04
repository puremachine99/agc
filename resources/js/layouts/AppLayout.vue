<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import { useSyncColorTheme } from '@/composables/useColorTheme';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';

useSyncColorTheme();

const { breadcrumbs = [] } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();

/**
 * Pages where a background reload would fight the user (dragging diagram
 * nodes), or that poll on their own at a gentler pace (the dashboard's
 * company figures are heavy), so they are left out of the auto refresh.
 */
const NO_AUTO_REFRESH_COMPONENTS = ['network/Topology', 'Dashboard'];

const REFRESH_INTERVAL_MS = 10000;

const page = usePage();

let timer: ReturnType<typeof setInterval> | null = null;
let isReloading = false;

/**
 * Skip a tick while the user is busy or nobody is looking: tab in the
 * background, a dialog/sheet open (filling a form), or a reload still in
 * flight.
 */
function shouldSkipRefresh(): boolean {
    return (
        isReloading ||
        document.hidden ||
        NO_AUTO_REFRESH_COMPONENTS.includes(page.component) ||
        document.querySelector('[role="dialog"][data-state="open"]') !== null
    );
}

// Near real-time: re-fetch the current page's data (lists, notifications)
// so changes made by other users show up without a manual refresh.
onMounted(() => {
    timer = setInterval(() => {
        if (shouldSkipRefresh()) {
            return;
        }

        isReloading = true;
        router.reload({
            async: true,
            showProgress: false,
            preserveErrors: true,
            onFinish: () => {
                isReloading = false;
            },
        });
    }, REFRESH_INTERVAL_MS);
});

onBeforeUnmount(() => {
    if (timer) {
        clearInterval(timer);
    }
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <slot />
    </AppLayout>
</template>
