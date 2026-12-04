<script setup lang="ts">
import { Check, ChevronDown, Search } from '@lucide/vue';
import {
    ListboxContent,
    ListboxFilter,
    ListboxItem,
    ListboxRoot,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { cn } from '@/lib/utils';

export type SearchableOption = { value: string; label: string };

/**
 * Select2-style picker: a select trigger whose dropdown has a search box
 * that filters the options as you type.
 */
const props = withDefaults(
    defineProps<{
        options: SearchableOption[];
        placeholder?: string;
        searchPlaceholder?: string;
        emptyText?: string;
        disabled?: boolean;
        loading?: boolean;
        class?: string;
    }>(),
    {
        placeholder: 'Pilih…',
        searchPlaceholder: 'Cari…',
        emptyText: 'Tidak ditemukan.',
    },
);

const model = defineModel<string>({ default: '' });

const open = ref(false);
const search = ref('');

watch(open, (isOpen) => {
    if (!isOpen) {
        search.value = '';
    }
});

const selectedLabel = computed(
    () => props.options.find((option) => option.value === model.value)?.label,
);

const filteredOptions = computed(() => {
    const needle = search.value.trim().toLowerCase();

    return needle
        ? props.options.filter((option) =>
              option.label.toLowerCase().includes(needle),
          )
        : props.options;
});

function select(value: unknown) {
    if (typeof value === 'string' && value !== '') {
        model.value = value;
    }

    open.value = false;
}
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger
            :disabled="disabled"
            :class="
                cn(
                    'flex h-9 w-full items-center justify-between gap-2 rounded-md border border-input bg-transparent px-3 py-2 text-left text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30 dark:hover:bg-input/50',
                    props.class,
                )
            "
        >
            <span
                class="truncate"
                :class="{ 'text-muted-foreground': !selectedLabel }"
            >
                {{ loading ? 'Memuat…' : (selectedLabel ?? placeholder) }}
            </span>
            <ChevronDown class="size-4 shrink-0 opacity-50" />
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                align="start"
                :side-offset="4"
                class="z-50 w-(--reka-popover-trigger-width) min-w-[12rem] rounded-md border bg-popover p-0 text-popover-foreground shadow-md data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            >
                <ListboxRoot
                    :model-value="model"
                    highlight-on-hover
                    @update:model-value="select"
                >
                    <div class="flex items-center gap-2 border-b px-3">
                        <Search class="size-4 shrink-0 opacity-50" />
                        <ListboxFilter
                            v-model="search"
                            auto-focus
                            :placeholder="searchPlaceholder"
                            class="h-9 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                        />
                    </div>
                    <ListboxContent class="max-h-64 overflow-y-auto p-1">
                        <p
                            v-if="filteredOptions.length === 0"
                            class="px-2 py-4 text-center text-sm text-muted-foreground"
                        >
                            {{ emptyText }}
                        </p>
                        <ListboxItem
                            v-for="option in filteredOptions"
                            :key="option.value"
                            :value="option.value"
                            class="relative flex w-full cursor-default items-center gap-2 rounded-sm py-1.5 pr-8 pl-2 text-sm outline-hidden select-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground"
                        >
                            {{ option.label }}
                            <Check
                                v-if="option.value === model"
                                class="absolute right-2 size-4"
                            />
                        </ListboxItem>
                    </ListboxContent>
                </ListboxRoot>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
