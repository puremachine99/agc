<script setup lang="ts" generic="T extends Record<string, unknown>">
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronRight,
    Search,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DataPagination from '@/components/data-view/DataPagination.vue';
import { Input } from '@/components/ui/input';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import {
    pageSizeFromServer,
    pageSizeToServer,
    SERVER_PAGE_SIZES,
} from '@/lib/pagination';
import type { PageSize } from '@/lib/pagination';
import {
    cachedSearchText,
    CLIENT_SEARCH_DELAY_MS,
    SERVER_SEARCH_DELAY_MS,
    sortCollator,
} from '@/lib/searchText';
import type { PaginationMeta, SortDirection, TableQueryChange } from '@/types';

type Column<T> = {
    key: string;
    label: string;
    class?: string;
    sortable?: boolean;
    sortValue?: (row: T) => string | number | null;
};

const props = withDefaults(
    defineProps<{
        columns: Column<T>[];
        rows: T[];
        rowKey: (row: T) => string | number;
        searchPlaceholder?: string;
        /** Custom text extractor used for search matching. Defaults to matching against every field on the row. */
        searchValue?: (row: T) => string;
        /** Extra classes for a row, e.g. to flag rows that need attention. */
        rowClass?: (row: T) => string | undefined;
        /**
         * Server-side mode: `rows` is one page the server already searched,
         * sorted and paginated. The table then only emits `query` changes.
         */
        paginator?: PaginationMeta;
        /** Server-side mode: the sort, direction and search the server applied. */
        sort?: string | null;
        direction?: SortDirection;
        search?: string | null;
        /** Server-side mode: dims the rows while the next page loads. */
        loading?: boolean;
        /**
         * Sub-rows shown under a row behind an expand toggle (accordion),
         * e.g. the referrals of a kepala. `rows` should then hold only the
         * top-level rows: sorting and paging apply to those, and a search
         * also matches the sub-rows (opening their parent).
         */
        childRows?: (row: T) => T[];
        /** Start with every row that has sub-rows opened. */
        defaultExpanded?: boolean;
    }>(),
    {
        searchPlaceholder: 'Cari...',
        searchValue: undefined,
        rowClass: undefined,
        paginator: undefined,
        sort: null,
        direction: 'asc',
        search: null,
        loading: false,
        childRows: undefined,
        defaultExpanded: false,
    },
);

defineSlots<{
    [key: `cell-${string}`]: (props: { row: T }) => unknown;
    [key: `header-${string}`]: () => unknown;
    actions?: (props: { row: T }) => unknown;
    empty?: () => unknown;
}>();

const emit = defineEmits<{
    (e: 'row-click', row: T, event: MouseEvent): void;
    (e: 'visible-rows', rows: T[]): void;
    (e: 'query', change: TableQueryChange): void;
}>();

const isServer = computed(() => props.paginator !== undefined);

/**
 * A client-side table starts from `?search=` in the URL, so a link (e.g. a
 * global search result) can open a list already filtered to one row.
 */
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
const pageSize = ref<PageSize>(
    props.paginator ? pageSizeFromServer(props.paginator.per_page) : 10,
);
const currentPage = ref(1);

const sortKey = ref<string | null>(props.sort);
const sortDir = ref<SortDirection>(props.direction);

function toggleSort(column: Column<T>) {
    if (!column.sortable) {
        return;
    }

    if (sortKey.value === column.key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey.value = column.key;
        sortDir.value = 'asc';
    }

    if (isServer.value) {
        emit('query', { sort: column.key, direction: sortDir.value });
    }
}

function resolveSortValue(row: T, column: Column<T>): string | number | null {
    if (column.sortValue) {
        return column.sortValue(row);
    }

    const value = row[column.key];

    return typeof value === 'string' || typeof value === 'number'
        ? value
        : null;
}

const searchTextOf = cachedSearchText<T>(() => props.searchValue);

const hasChildRows = computed(() => props.childRows !== undefined);

function childrenOf(row: T): T[] {
    return props.childRows?.(row) ?? [];
}

const searchQuery = computed(() => appliedSearch.value.toLowerCase());

function matchesSearch(row: T): boolean {
    return searchTextOf(row).includes(searchQuery.value);
}

/** Sub-rows that match the current search, so only those show under a parent. */
function visibleChildrenOf(row: T): T[] {
    const children = childrenOf(row);

    if (isServer.value || !searchQuery.value || matchesSearch(row)) {
        return children;
    }

    return children.filter(matchesSearch);
}

const filteredRows = computed(() => {
    if (isServer.value || !searchQuery.value) {
        return props.rows;
    }

    return props.rows.filter(
        (row) => matchesSearch(row) || childrenOf(row).some(matchesSearch),
    );
});

/** Keys of the rows whose sub-rows are open. */
const expandedKeys = ref<Set<string | number>>(new Set());

watch(
    () => props.rows,
    (rows) => {
        if (props.defaultExpanded && expandedKeys.value.size === 0) {
            expandedKeys.value = new Set(
                rows
                    .filter((row) => childrenOf(row).length > 0)
                    .map(props.rowKey),
            );
        }
    },
    { immediate: true },
);

function isExpanded(row: T): boolean {
    // A search that hits a sub-row opens its parent so the hit is visible.
    return (
        expandedKeys.value.has(props.rowKey(row)) ||
        (!!searchQuery.value && !matchesSearch(row))
    );
}

function toggleExpanded(row: T) {
    const key = props.rowKey(row);
    const next = new Set(expandedKeys.value);

    if (next.has(key)) {
        next.delete(key);
    } else {
        next.add(key);
    }

    expandedKeys.value = next;
}

const expandableRows = computed(() =>
    props.rows.filter((row) => childrenOf(row).length > 0),
);

const allExpanded = computed(
    () =>
        expandableRows.value.length > 0 &&
        expandableRows.value.every((row) =>
            expandedKeys.value.has(props.rowKey(row)),
        ),
);

function toggleAll() {
    expandedKeys.value = allExpanded.value
        ? new Set()
        : new Set(expandableRows.value.map(props.rowKey));
}

const sortedRows = computed(() => {
    const column = props.columns.find((c) => c.key === sortKey.value);

    if (isServer.value || !column) {
        return filteredRows.value;
    }

    const dir = sortDir.value === 'asc' ? 1 : -1;

    return [...filteredRows.value].sort((a, b) => {
        const aValue = resolveSortValue(a, column);
        const bValue = resolveSortValue(b, column);

        if (aValue === null && bValue === null) {
            return 0;
        }

        if (aValue === null) {
            return 1;
        }

        if (bValue === null) {
            return -1;
        }

        if (typeof aValue === 'number' && typeof bValue === 'number') {
            return (aValue - bValue) * dir;
        }

        return sortCollator.compare(String(aValue), String(bValue)) * dir;
    });
});

const totalPages = computed(() => {
    if (props.paginator) {
        return Math.max(1, props.paginator.last_page);
    }

    if (pageSize.value === 'all') {
        return 1;
    }

    return Math.max(1, Math.ceil(sortedRows.value.length / pageSize.value));
});

const displayPage = computed(() =>
    props.paginator ? props.paginator.current_page : currentPage.value,
);

const paginatedRows = computed(() => {
    if (isServer.value || pageSize.value === 'all') {
        return sortedRows.value;
    }

    const start = (currentPage.value - 1) * pageSize.value;

    return sortedRows.value.slice(start, start + pageSize.value);
});

watch(paginatedRows, (rows) => emit('visible-rows', rows), { immediate: true });

const rangeLabel = computed(() => {
    if (props.paginator) {
        const { from, to, total } = props.paginator;

        return total === 0 || from === null || to === null
            ? 'Menampilkan 0 dari 0 data'
            : `Menampilkan ${from}-${to} dari ${total} data`;
    }

    const total = sortedRows.value.length;

    if (total === 0) {
        return 'Menampilkan 0 dari 0 data';
    }

    if (pageSize.value === 'all') {
        return `Menampilkan semua ${total} data`;
    }

    const start = (currentPage.value - 1) * pageSize.value + 1;
    const end = Math.min(start + pageSize.value - 1, total);

    return `Menampilkan ${start}-${end} dari ${total} data`;
});

const pageSizeOptions = computed<PageSize[]>(() =>
    isServer.value ? SERVER_PAGE_SIZES : [10, 50, 100, 'all'],
);

watch([appliedSearch, pageSize, sortKey, sortDir], () => {
    currentPage.value = 1;
});

watch(totalPages, (pages) => {
    if (currentPage.value > pages) {
        currentPage.value = pages;
    }
});

/** The search this table last asked the server for. */
let requestedSearch = props.search ?? '';

/** Server-side search reloads once typing pauses (or on Enter). */
watch(appliedSearch, (value) => {
    if (isServer.value && value !== requestedSearch) {
        requestedSearch = value;
        emit('query', { search: value });
    }
});

/**
 * A search applied from outside (e.g. a chart drill-down) shows in the box.
 * The answer to this table's own request is not one: overwriting the box
 * then would wipe what the user typed while it loaded.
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

watch(
    () => props.paginator?.per_page,
    (perPage) => {
        if (perPage !== undefined) {
            pageSize.value = pageSizeFromServer(perPage);
        }
    },
);

/** Deleting the last row of the last page leaves a page past the end; step back. */
watch(
    () => props.paginator,
    (meta) => {
        if (meta && meta.last_page >= 1 && meta.current_page > meta.last_page) {
            emit('query', { page: meta.last_page });
        }
    },
    { immediate: true },
);

function goToPage(page: number) {
    if (isServer.value) {
        emit('query', { page });

        return;
    }

    currentPage.value = Math.min(Math.max(page, 1), totalPages.value);
}

function changePageSize(size: PageSize) {
    pageSize.value = size;

    if (isServer.value) {
        emit('query', { per_page: pageSizeToServer(size) });
    }
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-end gap-2">
            <button
                v-if="hasChildRows && expandableRows.length > 0"
                type="button"
                class="text-xs text-muted-foreground hover:text-foreground hover:underline"
                @click="toggleAll"
            >
                {{ allExpanded ? 'Tutup semua' : 'Buka semua' }}
            </button>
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
            class="overflow-x-auto rounded-lg border border-sidebar-border/70 transition-opacity dark:border-sidebar-border"
            :class="loading ? 'pointer-events-none opacity-60' : ''"
            :aria-busy="loading"
        >
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            class="px-4 py-2 font-medium"
                            :class="[
                                column.class,
                                column.sortable
                                    ? 'cursor-pointer transition-colors select-none hover:bg-muted/40'
                                    : '',
                            ]"
                            @click="toggleSort(column)"
                        >
                            <span class="inline-flex items-center gap-1">
                                <slot :name="`header-${column.key}`">{{
                                    column.label
                                }}</slot>
                                <template v-if="column.sortable">
                                    <ArrowUp
                                        v-if="
                                            sortKey === column.key &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortKey === column.key &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3.5 text-muted-foreground/50"
                                    />
                                </template>
                            </span>
                        </th>
                        <th
                            v-if="$slots.actions"
                            class="px-4 py-2 text-right font-medium"
                        >
                            Aksi
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="paginatedRows.length === 0">
                        <td
                            :colspan="columns.length + ($slots.actions ? 1 : 0)"
                            class="px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            <slot name="empty">Belum ada data.</slot>
                        </td>
                    </tr>
                    <template v-for="row in paginatedRows" :key="rowKey(row)">
                        <tr
                            class="border-t border-sidebar-border/70 transition-colors hover:bg-muted/40 dark:border-sidebar-border"
                            :class="rowClass?.(row)"
                            @click="emit('row-click', row, $event)"
                        >
                            <td
                                v-for="(column, columnIndex) in columns"
                                :key="column.key"
                                class="px-4 py-2 align-middle"
                                :class="column.class"
                            >
                                <span
                                    v-if="hasChildRows && columnIndex === 0"
                                    class="inline-flex items-center gap-1.5"
                                >
                                    <button
                                        v-if="childrenOf(row).length > 0"
                                        type="button"
                                        class="-ml-1 inline-flex items-center gap-0.5 rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                        :aria-expanded="isExpanded(row)"
                                        :aria-label="
                                            isExpanded(row)
                                                ? 'Tutup sub-baris'
                                                : 'Buka sub-baris'
                                        "
                                        @click.stop="toggleExpanded(row)"
                                    >
                                        <ChevronRight
                                            class="size-4 transition-transform"
                                            :class="
                                                isExpanded(row)
                                                    ? 'rotate-90'
                                                    : ''
                                            "
                                        />
                                        <span
                                            class="rounded-full bg-muted px-1.5 text-[10px] font-medium tabular-nums"
                                        >
                                            {{ childrenOf(row).length }}
                                        </span>
                                    </button>
                                    <span v-else class="inline-block w-4" />
                                    <slot
                                        :name="`cell-${column.key}`"
                                        :row="row"
                                        >{{ row[column.key] }}</slot
                                    >
                                </span>
                                <slot
                                    v-else
                                    :name="`cell-${column.key}`"
                                    :row="row"
                                    >{{ row[column.key] }}</slot
                                >
                            </td>
                            <td
                                v-if="$slots.actions"
                                class="px-4 py-2 text-right align-middle"
                            >
                                <slot name="actions" :row="row" />
                            </td>
                        </tr>
                        <template v-if="hasChildRows && isExpanded(row)">
                            <tr
                                v-for="child in visibleChildrenOf(row)"
                                :key="`child-${rowKey(child)}`"
                                class="border-t border-dashed border-sidebar-border/50 bg-muted/20 transition-colors hover:bg-muted/40 dark:border-sidebar-border"
                                :class="rowClass?.(child)"
                                @click="emit('row-click', child, $event)"
                            >
                                <td
                                    v-for="(column, columnIndex) in columns"
                                    :key="column.key"
                                    class="py-2 align-middle"
                                    :class="[
                                        column.class,
                                        columnIndex === 0
                                            ? 'pr-4 pl-10'
                                            : 'px-4',
                                    ]"
                                >
                                    <span
                                        v-if="columnIndex === 0"
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <span
                                            class="text-muted-foreground"
                                            aria-hidden="true"
                                            >└</span
                                        >
                                        <slot
                                            :name="`cell-${column.key}`"
                                            :row="child"
                                            >{{ child[column.key] }}</slot
                                        >
                                    </span>
                                    <slot
                                        v-else
                                        :name="`cell-${column.key}`"
                                        :row="child"
                                        >{{ child[column.key] }}</slot
                                    >
                                </td>
                                <td
                                    v-if="$slots.actions"
                                    class="px-4 py-2 text-right align-middle"
                                >
                                    <slot name="actions" :row="child" />
                                </td>
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>

        <DataPagination
            :page="displayPage"
            :total-pages="totalPages"
            :page-size="pageSize"
            :page-size-options="pageSizeOptions"
            :range-label="rangeLabel"
            @update:page="goToPage"
            @update:page-size="changePageSize"
        />
    </div>
</template>
