<script setup lang="ts">
import { Search } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    searchShortcutLabel,
    useGlobalSearch,
} from '@/composables/useGlobalSearch';

withDefaults(
    defineProps<{
        /** Icon-only button, for narrow screens. */
        compact?: boolean;
    }>(),
    { compact: false },
);

const { open } = useGlobalSearch();

// Read after mount: the platform is only known in the browser.
const shortcut = ref('Ctrl K');

onMounted(() => (shortcut.value = searchShortcutLabel()));
</script>

<template>
    <Button
        v-if="compact"
        variant="ghost"
        size="icon"
        class="size-9"
        aria-label="Cari menu dan fitur"
        @click="open"
    >
        <Search class="size-5" />
    </Button>

    <button
        v-else
        type="button"
        class="group flex h-9 w-full items-center gap-2 rounded-lg border border-sidebar-border/70 bg-muted/40 px-3 text-sm text-muted-foreground shadow-xs transition-colors hover:border-foreground/20 hover:bg-muted/70 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-sidebar-border"
        aria-label="Cari menu dan fitur"
        @click="open"
    >
        <Search class="size-4 shrink-0" />
        <span class="flex-1 truncate text-left">
            Cari menu, fitur, pengaturan…
        </span>
        <kbd
            class="pointer-events-none hidden h-5 items-center gap-0.5 rounded border bg-background px-1.5 font-mono text-[10px] font-medium select-none sm:inline-flex"
        >
            {{ shortcut }}
        </kbd>
    </button>
</template>
