<script setup lang="ts">
import { LayoutGrid, List } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { ViewMode } from '@/composables/useViewMode';

defineProps<{
    modelValue: ViewMode;
}>();

const emit = defineEmits<{
    'update:modelValue': [ViewMode];
}>();
</script>

<template>
    <div
        class="inline-flex items-center rounded-lg border border-sidebar-border/70 p-0.5 dark:border-sidebar-border"
    >
        <Button
            type="button"
            size="icon-sm"
            :variant="modelValue === 'table' ? 'secondary' : 'ghost'"
            aria-label="Tampilan tabel"
            @click="emit('update:modelValue', 'table')"
        >
            <List class="size-4" />
        </Button>
        <Button
            type="button"
            size="icon-sm"
            :variant="modelValue === 'grid' ? 'secondary' : 'ghost'"
            aria-label="Tampilan grid"
            @click="emit('update:modelValue', 'grid')"
        >
            <LayoutGrid class="size-4" />
        </Button>
    </div>
</template>
