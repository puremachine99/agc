<script setup lang="ts">
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="relative flex min-h-[60vh] flex-1 flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-sidebar-border/70 p-8 text-center dark:border-sidebar-border"
    >
        <h2 class="text-lg font-semibold">{{ title }}</h2>
        <p v-if="description" class="max-w-md text-sm text-muted-foreground">
            {{ description }}
        </p>
        <p class="text-xs text-muted-foreground">Halaman ini belum dibangun.</p>
    </div>
</template>
