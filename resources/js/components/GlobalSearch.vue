<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    Briefcase,
    CornerDownLeft,
    History,
    Network,
    Package,
    Search,
    SearchX,
    UserCog,
    Users,
    Wrench,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import CommissionClientDialog from '@/components/sales/CommissionClientDialog.vue';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useGlobalSearch } from '@/composables/useGlobalSearch';
import { useNavigation } from '@/composables/useNavigation';
import type { SearchEntry } from '@/composables/useNavigation';
import { highlightParts, rankEntries } from '@/lib/search';
import { index as searchData } from '@/routes/search';

const RECENT_KEY = 'global-search:recent';
const RECENT_LIMIT = 5;
const DATA_MIN_LENGTH = 2;
const DATA_DEBOUNCE_MS = 250;

type DataKind =
    'client' | 'user' | 'sales' | 'teknisi' | 'olt' | 'odc' | 'odp' | 'package';

/** One record from the server: a client, staff member, network node… */
type DataResult = {
    key: string;
    kind: DataKind;
    id: number;
    title: string;
    subtitle: string;
    badge: string | null;
    /** Page to open; null for a client, which opens its detail popup. */
    url: string | null;
};

/** A row of the results list, whether a menu entry or a record. */
type ResultItem = {
    key: string;
    title: string;
    subtitle: string;
    badge?: string | null;
    icon: LucideIcon;
    select: () => void;
};

type Group = { label: string; items: ResultItem[] };

const dataGroups: { label: string; kinds: DataKind[]; icon: LucideIcon }[] = [
    { label: 'Client', kinds: ['client'], icon: Users },
    { label: 'Sales', kinds: ['sales'], icon: Briefcase },
    { label: 'Teknisi', kinds: ['teknisi'], icon: Wrench },
    { label: 'Pengguna', kinds: ['user'], icon: UserCog },
    { label: 'Jaringan', kinds: ['olt', 'odc', 'odp'], icon: Network },
    { label: 'Paket', kinds: ['package'], icon: Package },
];

const { isOpen, toggle, close } = useGlobalSearch();
const { searchEntries } = useNavigation();

const query = ref('');
const activeIndex = ref(0);
const input = ref<HTMLInputElement | null>(null);
const list = ref<HTMLElement | null>(null);
const recentIds = ref<string[]>([]);

const detailOpen = ref(false);
const detailClientId = ref<number | null>(null);

// ─── Recents ────────────────────────────────────────────────────────────

function loadRecent() {
    try {
        const stored = JSON.parse(localStorage.getItem(RECENT_KEY) ?? '[]');
        recentIds.value = Array.isArray(stored) ? stored : [];
    } catch {
        recentIds.value = [];
    }
}

function remember(entry: SearchEntry) {
    recentIds.value = [
        entry.id,
        ...recentIds.value.filter((id) => id !== entry.id),
    ].slice(0, RECENT_LIMIT);

    try {
        localStorage.setItem(RECENT_KEY, JSON.stringify(recentIds.value));
    } catch {
        // Private mode / storage full: recents are a nicety, skip them.
    }
}

// ─── Records from the server ─────────────────────────────────────────────

const http = useHttp();
const dataResults = ref<DataResult[]>([]);
const isFetching = ref(false);
/** The query the current `dataResults` answer, so stale ones are hidden. */
const answeredQuery = ref('');
let fetchTimer: ReturnType<typeof setTimeout> | undefined;
let latestRequest = 0;

function wantsData(term: string): boolean {
    return term.length >= DATA_MIN_LENGTH || /^\d+$/.test(term);
}

async function fetchData(term: string) {
    const request = ++latestRequest;
    isFetching.value = true;

    try {
        const response = (await http.submit(
            searchData({ query: { q: term } }),
        )) as { results: DataResult[] };

        // Typing fast fires several requests; only the newest one counts.
        if (request === latestRequest) {
            dataResults.value = response.results;
            answeredQuery.value = term;
        }
    } catch {
        if (request === latestRequest) {
            dataResults.value = [];
            answeredQuery.value = term;
        }
    } finally {
        if (request === latestRequest) {
            isFetching.value = false;
        }
    }
}

watch(query, (value) => {
    activeIndex.value = 0;
    clearTimeout(fetchTimer);

    const term = value.trim();

    if (!wantsData(term)) {
        latestRequest++;
        dataResults.value = [];
        answeredQuery.value = '';
        isFetching.value = false;

        return;
    }

    isFetching.value = true;
    fetchTimer = setTimeout(() => fetchData(term), DATA_DEBOUNCE_MS);
});

onBeforeUnmount(() => clearTimeout(fetchTimer));

// ─── Building the list ───────────────────────────────────────────────────

function hrefOf(entry: SearchEntry): string {
    return typeof entry.href === 'string' ? entry.href : entry.href.url;
}

function menuItem(entry: SearchEntry): ResultItem {
    return {
        key: `menu-${entry.id}`,
        title: entry.title,
        subtitle: entry.description
            ? `${entry.trail} · ${entry.description}`
            : entry.trail,
        icon: entry.icon ?? Search,
        select: () => {
            remember(entry);
            close();
            router.visit(hrefOf(entry));
        },
    };
}

function dataItem(result: DataResult, icon: LucideIcon): ResultItem {
    return {
        key: `data-${result.key}`,
        title: result.title,
        subtitle: result.subtitle,
        badge: result.badge,
        icon,
        select: () => {
            close();

            if (result.url === null) {
                detailClientId.value = result.id;
                detailOpen.value = true;
            } else {
                router.visit(result.url);
            }
        },
    };
}

/**
 * With no query: recently opened entries, then the whole menu. With a
 * query: matching menus, features and settings first, then the records.
 */
const groups = computed<Group[]>(() => {
    const entries = searchEntries.value;
    const term = query.value.trim();

    if (term === '') {
        const byId = new Map(entries.map((entry) => [entry.id, entry]));
        const recent = recentIds.value
            .map((id) => byId.get(id))
            .filter((entry): entry is SearchEntry => entry !== undefined);

        return [
            { label: 'Terakhir dibuka', items: recent.map(menuItem) },
            {
                label: 'Menu',
                items: entries
                    .filter((entry) => entry.group === 'Menu')
                    .map(menuItem),
            },
        ].filter((group) => group.items.length > 0);
    }

    const result: Group[] = [];
    const byGroup = new Map<string, ResultItem[]>();

    for (const entry of rankEntries(entries, term, 8)) {
        if (!byGroup.has(entry.group)) {
            byGroup.set(entry.group, []);
            result.push({
                label: entry.group,
                items: byGroup.get(entry.group)!,
            });
        }

        byGroup.get(entry.group)!.push(menuItem(entry));
    }

    if (answeredQuery.value === term) {
        for (const group of dataGroups) {
            const items = dataResults.value
                .filter((record) => group.kinds.includes(record.kind))
                .map((record) => dataItem(record, group.icon));

            if (items.length > 0) {
                result.push({ label: group.label, items });
            }
        }
    }

    return result;
});

/** Results in display order, for keyboard navigation across groups. */
const flatResults = computed(() =>
    groups.value.flatMap((group) => group.items),
);

const indexByKey = computed(
    () => new Map(flatResults.value.map((item, index) => [item.key, index])),
);

const showEmpty = computed(
    () =>
        flatResults.value.length === 0 &&
        query.value.trim() !== '' &&
        !isFetching.value,
);

// ─── Interaction ─────────────────────────────────────────────────────────

watch(isOpen, async (open) => {
    if (open) {
        loadRecent();
        query.value = '';
        activeIndex.value = 0;
        await nextTick();
        input.value?.focus();
    }
});

function scrollActiveIntoView() {
    nextTick(() =>
        list.value
            ?.querySelector<HTMLElement>(`[data-index="${activeIndex.value}"]`)
            ?.scrollIntoView({ block: 'nearest' }),
    );
}

function onInputKeydown(event: KeyboardEvent) {
    const count = flatResults.value.length;

    if (event.key === 'ArrowDown' && count > 0) {
        event.preventDefault();
        activeIndex.value = (activeIndex.value + 1) % count;
        scrollActiveIntoView();
    } else if (event.key === 'ArrowUp' && count > 0) {
        event.preventDefault();
        activeIndex.value = (activeIndex.value - 1 + count) % count;
        scrollActiveIntoView();
    } else if (event.key === 'Enter') {
        event.preventDefault();
        flatResults.value[activeIndex.value]?.select();
    }
}

function isTypingTarget(target: EventTarget | null): boolean {
    return (
        target instanceof HTMLElement &&
        (target.isContentEditable ||
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))
    );
}

/** Ctrl/⌘+K anywhere toggles the search; "/" opens it outside text fields. */
function onGlobalKeydown(event: KeyboardEvent) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        toggle();
    } else if (
        event.key === '/' &&
        !isOpen.value &&
        !isTypingTarget(event.target)
    ) {
        event.preventDefault();
        toggle();
    }
}

onMounted(() => window.addEventListener('keydown', onGlobalKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onGlobalKeydown));

const suggestions = ['profit', 'nunggak', 'setoran', 'komisi', 'ODP'];
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogContent
            :show-close-button="false"
            class="top-[12vh] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-2xl"
        >
            <DialogTitle class="sr-only">Pencarian global</DialogTitle>
            <DialogDescription class="sr-only">
                Cari menu, fitur, pengaturan, client, sales, teknisi dan
                perangkat jaringan
            </DialogDescription>

            <div class="flex items-center gap-3 border-b px-4">
                <Search class="size-5 shrink-0 text-muted-foreground" />
                <input
                    ref="input"
                    v-model="query"
                    type="text"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-controls="global-search-results"
                    :aria-expanded="flatResults.length > 0"
                    :aria-activedescendant="
                        flatResults.length > 0
                            ? `global-search-option-${activeIndex}`
                            : undefined
                    "
                    placeholder="Cari menu, client, sales, ODP… mis. profit, Dinda, ODP-01"
                    class="h-14 w-full bg-transparent text-base outline-none placeholder:text-muted-foreground"
                    autocomplete="off"
                    spellcheck="false"
                    @keydown="onInputKeydown"
                />
                <Spinner
                    v-if="isFetching"
                    class="size-4 shrink-0 text-muted-foreground"
                />
                <kbd
                    class="hidden rounded border bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground sm:inline"
                >
                    Esc
                </kbd>
            </div>

            <div
                id="global-search-results"
                ref="list"
                role="listbox"
                aria-label="Hasil pencarian"
                class="max-h-[60vh] overflow-y-auto p-2"
            >
                <div
                    v-if="showEmpty"
                    class="flex flex-col items-center gap-3 px-4 py-10 text-center"
                >
                    <SearchX class="size-8 text-muted-foreground" />
                    <div>
                        <p class="font-medium">
                            Tidak ada yang cocok dengan "{{ query }}"
                        </p>
                        <p class="text-sm text-muted-foreground">
                            Coba kata lain, misalnya:
                        </p>
                    </div>
                    <div class="flex flex-wrap justify-center gap-1.5">
                        <button
                            v-for="suggestion in suggestions"
                            :key="suggestion"
                            type="button"
                            class="rounded-full border px-2.5 py-1 text-xs hover:bg-muted"
                            @click="
                                query = suggestion;
                                input?.focus();
                            "
                        >
                            {{ suggestion }}
                        </button>
                    </div>
                </div>

                <div
                    v-for="group in groups"
                    :key="group.label"
                    role="group"
                    :aria-label="group.label"
                    class="mb-1 last:mb-0"
                >
                    <p
                        class="flex items-center gap-1.5 px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                    >
                        <History
                            v-if="group.label === 'Terakhir dibuka'"
                            class="size-3.5"
                        />
                        {{ group.label }}
                    </p>

                    <button
                        v-for="item in group.items"
                        :id="`global-search-option-${indexByKey.get(item.key)}`"
                        :key="item.key"
                        type="button"
                        role="option"
                        :data-index="indexByKey.get(item.key)"
                        :aria-selected="
                            indexByKey.get(item.key) === activeIndex
                        "
                        class="flex w-full items-center gap-3 rounded-md px-2 py-2 text-left"
                        :class="
                            indexByKey.get(item.key) === activeIndex
                                ? 'bg-accent text-accent-foreground'
                                : ''
                        "
                        @mousemove="activeIndex = indexByKey.get(item.key) ?? 0"
                        @click="item.select()"
                    >
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-md border bg-background text-muted-foreground"
                        >
                            <component :is="item.icon" class="size-4" />
                        </span>

                        <span class="min-w-0 flex-1">
                            <span
                                class="flex items-center gap-2 truncate text-sm"
                            >
                                <span class="truncate">
                                    <template
                                        v-for="(
                                            part, partIndex
                                        ) in highlightParts(item.title, query)"
                                        :key="partIndex"
                                    >
                                        <mark
                                            v-if="part.match"
                                            class="rounded-sm bg-primary/15 font-semibold text-foreground"
                                            >{{ part.text }}</mark
                                        >
                                        <template v-else>{{
                                            part.text
                                        }}</template>
                                    </template>
                                </span>
                                <Badge
                                    v-if="item.badge"
                                    variant="outline"
                                    class="shrink-0 text-[10px]"
                                >
                                    {{ item.badge }}
                                </Badge>
                            </span>
                            <span
                                class="block truncate text-xs text-muted-foreground"
                            >
                                {{ item.subtitle }}
                            </span>
                        </span>

                        <CornerDownLeft
                            v-if="indexByKey.get(item.key) === activeIndex"
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                    </button>
                </div>

                <p
                    v-if="isFetching && flatResults.length === 0"
                    class="px-2 py-6 text-center text-sm text-muted-foreground"
                >
                    Mencari data…
                </p>
            </div>

            <div
                class="flex items-center gap-4 border-t bg-muted/30 px-4 py-2 text-[11px] text-muted-foreground"
            >
                <span class="flex items-center gap-1">
                    <kbd class="rounded border bg-background px-1 font-mono"
                        >↑</kbd
                    >
                    <kbd class="rounded border bg-background px-1 font-mono"
                        >↓</kbd
                    >
                    pilih
                </span>
                <span class="flex items-center gap-1">
                    <kbd class="rounded border bg-background px-1 font-mono"
                        >Enter</kbd
                    >
                    buka
                </span>
                <span class="flex items-center gap-1">
                    <kbd class="rounded border bg-background px-1 font-mono"
                        >Esc</kbd
                    >
                    tutup
                </span>
                <span class="ml-auto hidden sm:inline">
                    Cari nama, no. HP, ID client, IP router, SN modem, kode ODP
                </span>
            </div>
        </DialogContent>
    </Dialog>

    <CommissionClientDialog
        v-model:open="detailOpen"
        :client-id="detailClientId"
        source="search"
    />
</template>
