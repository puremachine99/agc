<script setup lang="ts">
withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        hint?: string;
    }>(),
    {
        hint: undefined,
    },
);
</script>

<template>
    <div
        class="rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
    >
        <p class="text-sm text-muted-foreground">{{ label }}</p>
        <p class="mt-1 text-2xl font-semibold">{{ value }}</p>
        <p v-if="hint" class="mt-1 text-xs text-muted-foreground">{{ hint }}</p>
    </div>
</template>
