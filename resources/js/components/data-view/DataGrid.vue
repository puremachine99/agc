<script setup lang="ts" generic="T extends Record<string, unknown>">
import { Search } from '@lucide/vue';
import { computed, watch } from 'vue';
import DataPagination from '@/components/data-view/DataPagination.vue';
import { Input } from '@/components/ui/input';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import {
    pageSizeFromServer,
    pageSizeToServer,
    SERVER_PAGE_SIZES,
} from '@/lib/pagination';
import {
    cachedSearchText,
    CLIENT_SEARCH_DELAY_MS,
    SERVER_SEARCH_DELAY_MS,
} from '@/lib/searchText';
import type { PaginationMeta, TableQueryChange } from '@/types';

const props = withDefaults(
    defineProps<{
        items: T[];
        rowKey: (item: T) => string | number;
        searchPlaceholder?: string;
        /** Custom text extractor used for search matching. Defaults to matching against every field on the item. */
        searchValue?: (item: T) => string;
        /**
         * Server-side mode: `items` is one page the server already searched
         * and paginated. The grid then only emits `query` changes.
         */
        paginator?: PaginationMeta;
        /** Server-side mode: the search the server applied. */
        search?: string | null;
        /** Server-side mode: dims the cards while the next page loads. */
        loading?: boolean;
    }>(),
    {
        searchPlaceholder: 'Cari...',
        searchValue: undefined,
        paginator: undefined,
        search: null,
        loading: false,
    },
);

defineSlots<{
    default: (props: { item: T }) => unknown;
    empty?: () => unknown;
}>();

const emit = defineEmits<{
    (e: 'item-click', item: T, event: MouseEvent): void;
    (e: 'visible-items', items: T[]): void;
    (e: 'query', change: TableQueryChange): void;
}>();

const isServer = computed(() => props.paginator !== undefined);

/** Same as DataTable: a client-side grid starts from `?search=` in the URL. */
function searchFromUrl(): string {
    if (props.paginator !== undefined || typeof window === 'undefined') {
        return '';
    }

    return new URLSearchParams(window.location.search).get('search') ?? '';
}

const { search, appliedSearch, applyNow, setSearch } = useDebouncedSearch(
    props.search ?? searchFromUrl(),
    () => (isServer.value ? SERVER_SEARCH_DELAY_MS : CLIENT_SEARCH_DELAY_MS),
);

const searchTextOf = cachedSearchText<T>(() => props.searchValue);

const filteredItems = computed(() => {
    const query = appliedSearch.value.toLowerCase();

    if (isServer.value || !query) {
        return props.items;
    }

    return props.items.filter((item) => searchTextOf(item).includes(query));
});

watch(filteredItems, (items) => emit('visible-items', items), {
    immediate: true,
});

/** The search this grid last asked the server for. */
let requestedSearch = props.search ?? '';

/** Server-side search reloads once typing pauses (or on Enter). */
watch(appliedSearch, (value) => {
    if (isServer.value && value !== requestedSearch) {
        requestedSearch = value;
        emit('query', { search: value });
    }
});

/**
 * A search applied from outside (e.g. a chart drill-down) shows in the box;
 * the answer to this grid's own request leaves what the user typed alone.
 */
watch(
    () => props.search,
    (value) => {
        if ((value ?? '') !== requestedSearch) {
            requestedSearch = value ?? '';
            setSearch(requestedSearch);
        }
    },
);

/** Deleting the last item of the last page leaves a page past the end; step back. */
watch(
    () => props.paginator,
    (meta) => {
        if (meta && meta.last_page >= 1 && meta.current_page > meta.last_page) {
            emit('query', { page: meta.last_page });
        }
    },
    { immediate: true },
);

const rangeLabel = computed(() => {
    const meta = props.paginator;

    return !meta || meta.total === 0 || meta.from === null || meta.to === null
        ? 'Menampilkan 0 dari 0 data'
        : `Menampilkan ${meta.from}-${meta.to} dari ${meta.total} data`;
});
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex justify-end">
            <div class="relative w-full sm:w-64">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    type="search"
                    :placeholder="searchPlaceholder"
                    class="pl-8"
                    @keydown.enter.prevent="applyNow"
                />
            </div>
        </div>

        <div
            v-if="filteredItems.length === 0"
            class="rounded-lg border border-dashed border-sidebar-border/70 p-8 text-center text-sm text-muted-foreground dark:border-sidebar-border"
        >
            <slot name="empty">Belum ada data.</slot>
        </div>
        <div
            v-else
            class="grid grid-cols-1 gap-4 transition-opacity sm:grid-cols-2 lg:grid-cols-3"
            :class="loading ? 'pointer-events-none opacity-60' : ''"
            :aria-busy="loading"
        >
            <div
                v-for="item in filteredItems"
                :key="rowKey(item)"
                class="rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                @click="emit('item-click', item, $event)"
            >
                <slot :item="item" />
            </div>
        </div>

        <DataPagination
            v-if="paginator"
            :page="paginator.current_page"
            :total-pages="Math.max(1, paginator.last_page)"
            :page-size="pageSizeFromServer(paginator.per_page)"
            :page-size-options="SERVER_PAGE_SIZES"
            :range-label="rangeLabel"
            @update:page="(page) => emit('query', { page })"
            @update:page-size="
                (size) => emit('query', { per_page: pageSizeToServer(size) })
            "
        />
    </div>
</template>
