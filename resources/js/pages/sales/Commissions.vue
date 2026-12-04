<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CircleDollarSign,
    Hourglass,
    Landmark,
    Search,
    TrendingUp,
    Wallet,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import CommissionController from '@/actions/App/Http/Controllers/CommissionController';
import ComparisonBars from '@/components/charts/ComparisonBars.vue';
import MonthlyTrendChart from '@/components/charts/MonthlyTrendChart.vue';
import ProportionBar from '@/components/charts/ProportionBar.vue';
import DataPagination from '@/components/data-view/DataPagination.vue';
import KpiCard from '@/components/data-view/KpiCard.vue';
import CommissionClientDialog from '@/components/sales/CommissionClientDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import { formatPeriod, formatRupiah } from '@/lib/format';
import { commissions as index } from '@/routes/sales';
import type { Paginated } from '@/types';

type Commission = {
    id: number;
    /** "YYYY-MM" of the month it was earned, set by the server. */
    month_key: string;
    type: 'first_join' | 'monthly';
    amount: number;
    status: 'pending' | 'paid';
    is_history: boolean;
    paid_at: string | null;
    created_at: string;
    sales: { id: number; name: string };
    client: {
        id: number;
        name: string;
        village: string | null;
        sales: { id: number; name: string } | null;
    };
    /** The bill a monthly commission was earned on; none for a first join. */
    invoice: { id: number; period_month: number; period_year: number } | null;
};

type TrendPoint = {
    label: string;
    /** "YYYY-MM" */
    period: string;
    paid: number;
    pending: number;
};

type Filters = {
    search: string | null;
    status: 'pending' | 'paid' | null;
    type: 'first_join' | 'monthly' | 'first_join_monthly' | null;
    sales_id: number | null;
    month: string | null;
    history: 'history' | 'live' | null;
    per_page: number;
};

const props = defineProps<{
    commissions: Paginated<Commission>;
    filters: Filters;
    /** Count and paid/pending sums of every row the filters match. */
    filteredTotals: { count: number; paid: number; pending: number };
    /** Sales the viewer can filter by; null when there is only themselves. */
    salesOptions: { id: number; name: string }[] | null;
    /** "YYYY-MM" months that have commissions, newest first. */
    monthOptions: string[];
    /** Whole-month paid/pending totals for the months shown on this page. */
    monthTotals: Record<string, { paid: number; pending: number }>;
    pendingTotal: number;
    monthlyTrend: TrendPoint[];
    /** First join vs monthly over every filter but the type one. */
    typeBreakdown: {
        first_join: number;
        monthly: number;
        first_join_pending: number;
        monthly_pending: number;
        first_join_count: number;
        monthly_count: number;
    };
    /** Commission per sales over every filter but the sales one. */
    salesBreakdown:
        | {
              id: number;
              name: string;
              count: number;
              total: number;
              pending: number;
          }[]
        | null;
    potentialThisMonth: number;
    leaderboard: { name: string; total: number }[] | null;
    teamBreakdown: { name: string; total: number }[] | null;
    setoranThisMonth: {
        revenue: number;
        commission: number;
        setoran: number;
    } | null;
    viewerSalesId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Riwayat Komisi', href: index() }],
    },
});

const { can } = usePermissions();

/** Sees every sales' commissions instead of just their own team. */
const isAdmin = computed(() => can('commissions.view_all'));

function formatCommissionDate(value: string): string {
    return new Date(value).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function sourceLabel(commission: Commission): string | null {
    if (commission.client.sales?.id === commission.sales.id) {
        return null;
    }

    return commission.client.sales?.name ?? null;
}

function earnerLabel(commission: Commission): string | null {
    if (
        props.viewerSalesId !== null &&
        commission.sales.id === props.viewerSalesId
    ) {
        return null;
    }

    return commission.sales.name;
}

/**
 * Who earned it and, for a kepala's share of a referral's client, whose
 * client it was — so a passive commission doesn't pass for the kepala's own.
 */
function rowLabel(commission: Commission): string | null {
    const earner = earnerLabel(commission);
    const via = sourceLabel(commission);
    const passive = via ? `pasif dari client ${via}` : null;

    if (earner) {
        return passive ? `Sales: ${earner} · ${passive}` : `Sales: ${earner}`;
    }

    return passive;
}

const thisMonth = computed(
    () =>
        props.monthlyTrend[props.monthlyTrend.length - 1] ?? {
            paid: 0,
            pending: 0,
        },
);
const thisMonthTotal = computed(
    () => thisMonth.value.paid + thisMonth.value.pending,
);

const averageMonthly = computed(() => {
    if (props.monthlyTrend.length === 0) {
        return 0;
    }

    const total = props.monthlyTrend.reduce(
        (sum, point) => sum + point.paid + point.pending,
        0,
    );

    return total / props.monthlyTrend.length;
});

/** A click on a chart narrows the list; a second click clears it. */
function toggleMonth(position: number) {
    const point = props.monthlyTrend[position];

    if (point) {
        table.update({
            month: table.query.month === point.period ? null : point.period,
        });
    }
}

const activeTrendIndex = computed(() => {
    const position = props.monthlyTrend.findIndex(
        (point) => point.period === table.query.month,
    );

    return position === -1 ? null : position;
});

const typeItems = computed(() => [
    {
        key: 'monthly',
        label: 'Bulanan (recurring)',
        value: props.typeBreakdown.monthly,
        hint: `${props.typeBreakdown.monthly_count} komisi · belum dibayar ${formatRupiah(props.typeBreakdown.monthly_pending)}`,
        tone: 'blue' as const,
    },
    {
        key: 'first_join',
        label: 'First Join (closing baru)',
        value: props.typeBreakdown.first_join,
        hint: `${props.typeBreakdown.first_join_count} komisi · belum dibayar ${formatRupiah(props.typeBreakdown.first_join_pending)}`,
        tone: 'amber' as const,
    },
]);

function toggleType(key: string) {
    table.update({
        type:
            table.query.type === key ? null : (key as 'first_join' | 'monthly'),
    });
}

function toggleSales(salesId: number) {
    table.update({
        sales_id: table.query.sales_id === salesId ? null : salesId,
    });
}

const maxSalesTotal = computed(() =>
    Math.max(1, ...(props.salesBreakdown ?? []).map((row) => row.total)),
);

const hasTrendActivity = computed(() =>
    props.monthlyTrend.some((point) => point.paid + point.pending > 0),
);

/**
 * One line of the list: usually a single commission, but a client's first
 * payment that earned both a first-join fee and that month's commission is
 * shown as one line with both parts, since together they are what the sales
 * earned from that payment.
 */
type Entry = {
    key: string;
    main: Commission;
    parts: Commission[];
    amount: number;
    status: 'pending' | 'paid' | 'partial';
    pendingIds: number[];
};

function toEntry(parts: Commission[]): Entry {
    const pendingIds = parts
        .filter((part) => part.status === 'pending')
        .map((part) => part.id);

    return {
        key: parts.map((part) => part.id).join('-'),
        main: parts[0],
        parts,
        amount: parts.reduce((sum, part) => sum + part.amount, 0),
        status:
            pendingIds.length === 0
                ? 'paid'
                : pendingIds.length === parts.length
                  ? 'pending'
                  : 'partial',
        pendingIds,
    };
}

/**
 * Pairs a first-join commission with the monthly one credited for the same
 * payment (same client, same earner, same date); every other row stays on
 * its own line.
 */
function toEntries(rows: Commission[]): Entry[] {
    const buckets = new Map<string, Commission[]>();

    for (const row of rows) {
        const key = `${row.client.id}|${row.sales.id}|${row.created_at}`;

        buckets.set(key, [...(buckets.get(key) ?? []), row]);
    }

    const entries: Entry[] = [];

    for (const bucket of buckets.values()) {
        const firstJoins = bucket.filter((row) => row.type === 'first_join');
        const monthlies = bucket.filter((row) => row.type === 'monthly');

        if (firstJoins.length === 1 && monthlies.length === 1) {
            entries.push(toEntry([firstJoins[0], monthlies[0]]));
        } else {
            entries.push(...bucket.map((row) => toEntry([row])));
        }
    }

    return entries;
}

function typeLabel(commission: Commission): string {
    return commission.type === 'first_join' ? 'First Join' : 'Bulanan';
}

function typeBadgeClass(commission: Commission): string {
    return commission.type === 'first_join'
        ? 'border-amber-500/50 bg-amber-500/15 text-amber-700 dark:text-amber-300'
        : 'border-sky-500/50 bg-sky-500/15 text-sky-700 dark:text-sky-300';
}

const statusLabels: Record<Entry['status'], string> = {
    pending: 'Pending',
    paid: 'Lunas',
    partial: 'Sebagian lunas',
};

const detailOpen = ref(false);
const detailClientId = ref<number | null>(null);

function showClient(clientId: number) {
    detailClientId.value = clientId;
    detailOpen.value = true;
}

const markingEntryKey = ref<string | null>(null);

function markEntryPaid(entry: Entry) {
    markingEntryKey.value = entry.key;

    const options = {
        preserveScroll: true,
        onFinish: () => {
            markingEntryKey.value = null;
        },
    };

    if (entry.pendingIds.length === 1) {
        router.patch(
            CommissionController.markPaid.url(entry.pendingIds[0]),
            {},
            options,
        );

        return;
    }

    router.patch(
        CommissionController.markManyPaid.url(),
        { commission_ids: entry.pendingIds },
        options,
    );
}

type Group = {
    key: string;
    label: string;
    rows: Commission[];
    entries: Entry[];
    totalPending: number;
    totalPaid: number;
};

/** The commissions of this page, grouped by the month they were earned. */
const groups = computed<Group[]>(() => {
    const map = new Map<string, Group>();

    for (const commission of props.commissions.data) {
        const key = commission.month_key;

        if (!map.has(key)) {
            const [year, month] = key.split('-').map(Number);

            map.set(key, {
                key,
                label: formatPeriod(month, year),
                rows: [],
                entries: [],
                // Whole-month totals from the server: a month can run over
                // several pages, so summing this page would undercount.
                totalPending: props.monthTotals[key]?.pending ?? 0,
                totalPaid: props.monthTotals[key]?.paid ?? 0,
            });
        }

        map.get(key)!.rows.push(commission);
    }

    for (const group of map.values()) {
        group.entries = toEntries(group.rows);
    }

    return Array.from(map.values());
});

const table = useServerTable({
    url: index().url,
    filters: props.filters,
    page: props.commissions.current_page,
    defaults: { per_page: 25 },
    only: [
        'commissions',
        'filters',
        'monthTotals',
        'pendingTotal',
        'filteredTotals',
        'typeBreakdown',
        'salesBreakdown',
    ],
});

/** A Select bound to one filter, where "all" means no filter. */
function selectFilter(key: 'status' | 'type' | 'month' | 'history') {
    return computed({
        get: () => (table.query[key] as string | null) ?? 'all',
        set: (value: string) =>
            table.update({
                [key]: value === 'all' ? null : value,
            } as Partial<Filters>),
    });
}

const statusFilter = selectFilter('status');
const typeFilter = selectFilter('type');
const monthFilter = selectFilter('month');
const historyFilter = selectFilter('history');

const salesFilter = computed({
    get: () =>
        table.query.sales_id === null ? 'all' : String(table.query.sales_id),
    set: (value: string) =>
        table.update({ sales_id: value === 'all' ? null : Number(value) }),
});

function monthLabel(key: string): string {
    const [year, month] = key.split('-').map(Number);

    return formatPeriod(month, year);
}

const hasActiveFilters = computed(
    () =>
        !!props.filters.search ||
        !!props.filters.status ||
        !!props.filters.type ||
        props.filters.sales_id !== null ||
        !!props.filters.month ||
        !!props.filters.history,
);

const canMarkPaid = computed(() => can('commissions.mark_paid'));

/** Pending commissions ticked for bulk "mark paid", on this page only. */
const selectedIds = ref<Set<number>>(new Set());

watch(
    () => props.commissions.data,
    () => (selectedIds.value = new Set()),
);

function toggleSelect(id: number, checked: boolean) {
    const next = new Set(selectedIds.value);

    if (checked) {
        next.add(id);
    } else {
        next.delete(id);
    }

    selectedIds.value = next;
}

function pendingRows(rows: Commission[]): Commission[] {
    return rows.filter((row) => row.status === 'pending');
}

function groupSelection(group: Group): boolean | 'indeterminate' {
    const pending = pendingRows(group.rows);
    const ticked = pending.filter((row) => selectedIds.value.has(row.id));

    if (ticked.length === 0) {
        return false;
    }

    return ticked.length === pending.length ? true : 'indeterminate';
}

function toggleGroup(group: Group, checked: boolean) {
    const next = new Set(selectedIds.value);

    for (const row of pendingRows(group.rows)) {
        if (checked) {
            next.add(row.id);
        } else {
            next.delete(row.id);
        }
    }

    selectedIds.value = next;
}

const pagePendingRows = computed(() => pendingRows(props.commissions.data));

function selectAllPending() {
    selectedIds.value = new Set(pagePendingRows.value.map((row) => row.id));
}

function clearSelection() {
    selectedIds.value = new Set();
}

const selectedTotal = computed(() =>
    props.commissions.data
        .filter((row) => selectedIds.value.has(row.id))
        .reduce((sum, row) => sum + row.amount, 0),
);

const markingMany = ref(false);

function markSelectedPaid() {
    const ids = [...selectedIds.value];
    const prompt =
        'Tandai ' +
        ids.length +
        ' komisi (' +
        formatRupiah(selectedTotal.value) +
        ') sudah dibayar?';

    if (ids.length === 0 || !confirm(prompt)) {
        return;
    }

    markingMany.value = true;

    router.patch(
        CommissionController.markManyPaid.url(),
        { commission_ids: ids },
        {
            preserveScroll: true,
            onSuccess: clearSelection,
            onFinish: () => (markingMany.value = false),
        },
    );
}

const search = ref(props.filters.search ?? '');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(
        () => table.update({ search: value.trim() || null }),
        350,
    );
});

onBeforeUnmount(() => clearTimeout(searchTimer));

function resetFilters() {
    clearTimeout(searchTimer);
    search.value = '';
    table.update({
        search: null,
        status: null,
        type: null,
        sales_id: null,
        month: null,
        history: null,
    });
}

const rangeLabel = computed(() => {
    const { from, to, total } = props.commissions;

    return total === 0 || from === null || to === null
        ? 'Menampilkan 0 dari 0 data'
        : `Menampilkan ${from}-${to} dari ${total} data`;
});
</script>

<template>
    <Head title="Riwayat Komisi" />

    <div class="flex flex-col gap-6 p-4">
        <div>
            <h1 class="text-lg font-semibold">
                {{ isAdmin ? 'Dashboard Komisi' : 'Komisi Saya' }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Ringkasan penghasilan dari komisi <em>first join</em> (closing
                baru) dan <em>bulanan</em> (recurring).
            </p>
            <p
                class="mt-2 rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs"
            >
                Komisi baru tercatat setelah tagihan pelanggan
                <strong>lunas penuh</strong>. Kalau pelanggan baru bayar
                sebagian, komisinya muncul begitu sisanya dilunasi. Client baru
                mulai ditagih setelah teknisi menyelesaikan pemasangan.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
                :label="
                    isAdmin
                        ? 'Komisi Semua Sales Bulan Ini'
                        : 'Komisi Bulan Ini'
                "
                :value="formatRupiah(thisMonthTotal)"
                :icon="CircleDollarSign"
                :hint="`Rata-rata ${formatRupiah(averageMonthly)} / bulan (6 bln)`"
            />
            <KpiCard
                label="Menunggu Dibayar"
                :value="formatRupiah(pendingTotal)"
                :icon="Hourglass"
                hint="Komisi yang belum dicairkan"
            />
            <KpiCard
                label="Sudah Dibayar (Filter)"
                :value="formatRupiah(filteredTotals.paid)"
                :icon="BadgeCheck"
                :hint="`${filteredTotals.count} komisi sesuai filter`"
            />
            <KpiCard
                label="Potensi Bulan Ini"
                :value="formatRupiah(potentialThisMonth)"
                :icon="TrendingUp"
                hint="Jika semua tagihan bulan ini lunas, sesuai Aturan Komisi"
            />
        </div>

        <div
            v-if="setoranThisMonth"
            class="grid grid-cols-1 gap-4 sm:grid-cols-3"
        >
            <KpiCard
                label="Omzet Bulan Ini"
                :value="formatRupiah(setoranThisMonth.revenue)"
                :icon="Wallet"
                hint="Tagihan client-mu yang lunas bulan ini"
            />
            <KpiCard
                label="Komisi dari Client Sendiri"
                :value="formatRupiah(setoranThisMonth.commission)"
                :icon="CircleDollarSign"
                hint="Komisi bulan ini dari client-mu sendiri"
            />
            <KpiCard
                label="Setoran Bulan Ini"
                :value="formatRupiah(setoranThisMonth.setoran)"
                :icon="Landmark"
                hint="Omzet dikurangi komisi: yang disetor ke perusahaan"
            />
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div
                class="rounded-xl border border-sidebar-border/70 bg-card p-4 lg:col-span-2 dark:border-sidebar-border"
            >
                <h2 class="text-sm font-medium">Tren 6 Bulan Terakhir</h2>
                <p class="mb-3 text-xs text-muted-foreground">
                    Komisi per bulan, sudah dan belum dibayar. Klik batang untuk
                    menyaring bulan itu.
                </p>
                <MonthlyTrendChart
                    v-if="hasTrendActivity"
                    :data="monthlyTrend"
                    :format-value="formatRupiah"
                    paid-label="Sudah dibayar"
                    pending-label="Belum dibayar"
                    @select="toggleMonth"
                />
                <p
                    v-else
                    class="flex h-45 items-center justify-center text-center text-sm text-muted-foreground"
                >
                    Belum ada komisi dalam 6 bulan terakhir.
                </p>
                <p
                    v-if="activeTrendIndex !== null"
                    class="mt-2 text-xs text-muted-foreground"
                >
                    Disaring:
                    <span class="font-medium text-foreground">{{
                        monthlyTrend[activeTrendIndex].label
                    }}</span>
                </p>
            </div>

            <div
                class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
            >
                <h2 class="text-sm font-medium">Jenis Komisi</h2>
                <p class="mb-3 text-xs text-muted-foreground">
                    Mengikuti filter. Klik untuk menyaring.
                </p>
                <ProportionBar
                    v-if="typeItems.some((item) => item.value > 0)"
                    :items="typeItems"
                    :format-value="formatRupiah"
                    :active-key="table.query.type"
                    selectable
                    @select="toggleType"
                />
                <p v-else class="text-sm text-muted-foreground">
                    Belum ada komisi.
                </p>
            </div>
        </div>

        <div
            v-if="salesBreakdown"
            class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
        >
            <h2 class="text-sm font-medium">Komisi per Sales</h2>
            <p class="mb-3 text-xs text-muted-foreground">
                Mengikuti filter. Klik nama untuk melihat komisinya saja.
            </p>
            <ul
                v-if="salesBreakdown.length"
                class="grid grid-cols-1 gap-x-6 gap-y-1 text-sm md:grid-cols-2"
            >
                <li v-for="row in salesBreakdown" :key="row.id">
                    <button
                        type="button"
                        class="flex w-full flex-col gap-1 rounded-md px-1.5 py-1.5 text-left transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="{ 'bg-muted': table.query.sales_id === row.id }"
                        @click="toggleSales(row.id)"
                    >
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="truncate font-medium">{{
                                row.name
                            }}</span>
                            <span class="shrink-0 tabular-nums">{{
                                formatRupiah(row.total)
                            }}</span>
                        </span>
                        <span
                            class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <span
                                class="block h-full rounded-full bg-[#2a78d6] dark:bg-[#3987e5]"
                                :style="{
                                    width: `${(row.total / maxSalesTotal) * 100}%`,
                                }"
                            />
                        </span>
                        <span class="text-xs text-muted-foreground">
                            {{ row.count }} komisi
                            <template v-if="row.pending > 0">
                                · belum dibayar
                                <span class="font-medium text-foreground">{{
                                    formatRupiah(row.pending)
                                }}</span>
                            </template>
                        </span>
                    </button>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                Tidak ada komisi yang cocok dengan filter.
            </p>
        </div>

        <div
            v-else-if="teamBreakdown"
            class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
        >
            <h2 class="mb-4 text-sm font-medium">
                Komisi per Anak Buah (Semua Waktu)
            </h2>
            <ComparisonBars
                v-if="teamBreakdown.length > 0"
                :items="
                    teamBreakdown.map((row) => ({
                        label: row.name,
                        value: row.total,
                    }))
                "
                :format-value="formatRupiah"
            />
            <p v-else class="text-sm text-muted-foreground">
                Anak buahmu belum menghasilkan komisi.
            </p>
        </div>

        <div>
            <div class="mb-3 flex flex-col gap-3">
                <h2 class="text-sm font-medium">Riwayat Lengkap</h2>

                <div class="flex flex-wrap items-center gap-2">
                    <Select v-if="salesOptions" v-model="salesFilter">
                        <SelectTrigger class="w-44">
                            <SelectValue placeholder="Sales" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua Sales</SelectItem>
                            <SelectItem
                                v-for="option in salesOptions"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="monthFilter">
                        <SelectTrigger class="w-44">
                            <SelectValue placeholder="Periode" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua Periode</SelectItem>
                            <SelectItem
                                v-for="key in monthOptions"
                                :key="key"
                                :value="key"
                            >
                                {{ monthLabel(key) }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="statusFilter">
                        <SelectTrigger class="w-36">
                            <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua Status</SelectItem>
                            <SelectItem value="pending">Pending</SelectItem>
                            <SelectItem value="paid">Lunas</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="typeFilter">
                        <SelectTrigger class="w-52">
                            <SelectValue placeholder="Jenis" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua Jenis</SelectItem>
                            <SelectItem value="first_join"
                                >First Join</SelectItem
                            >
                            <SelectItem value="monthly">Bulanan</SelectItem>
                            <SelectItem value="first_join_monthly">
                                First Join + Bulanan
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="historyFilter">
                        <SelectTrigger class="w-40">
                            <SelectValue placeholder="Sumber data" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua Data</SelectItem>
                            <SelectItem value="live">Data baru</SelectItem>
                            <SelectItem value="history">Data lama</SelectItem>
                        </SelectContent>
                    </Select>

                    <div class="relative w-full sm:w-64">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Cari client atau sales..."
                            class="pl-8"
                        />
                    </div>

                    <Button
                        v-if="hasActiveFilters"
                        variant="ghost"
                        size="sm"
                        @click="resetFilters"
                    >
                        <X class="size-4" /> Reset
                    </Button>
                </div>

                <div
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md bg-muted/40 px-3 py-2 text-xs text-muted-foreground"
                >
                    <span
                        >{{ hasActiveFilters ? 'Hasil filter' : 'Total' }}:
                        <strong class="text-foreground"
                            >{{ filteredTotals.count }} komisi</strong
                        ></span
                    >
                    <span
                        >Lunas:
                        <strong class="text-foreground">{{
                            formatRupiah(filteredTotals.paid)
                        }}</strong></span
                    >
                    <span
                        >Pending:
                        <strong class="text-foreground">{{
                            formatRupiah(filteredTotals.pending)
                        }}</strong></span
                    >
                    <Button
                        v-if="canMarkPaid && pagePendingRows.length > 0"
                        variant="link"
                        size="sm"
                        class="ml-auto h-auto p-0 text-xs"
                        @click="selectAllPending"
                    >
                        Pilih semua pending di halaman ini ({{
                            pagePendingRows.length
                        }})
                    </Button>
                </div>

                <div
                    v-if="selectedIds.size > 0"
                    class="sticky top-2 z-10 flex flex-wrap items-center justify-between gap-2 rounded-md border border-primary/40 bg-background px-3 py-2 text-sm shadow-sm"
                >
                    <span>
                        <strong>{{ selectedIds.size }}</strong> komisi dipilih ·
                        <strong>{{ formatRupiah(selectedTotal) }}</strong>
                    </span>
                    <div class="flex gap-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            @click="clearSelection"
                        >
                            Batal
                        </Button>
                        <Button
                            size="sm"
                            :disabled="markingMany"
                            @click="markSelectedPaid"
                        >
                            Tandai Dibayar ({{ selectedIds.size }})
                        </Button>
                    </div>
                </div>
            </div>

            <p
                v-if="commissions.data.length === 0"
                class="rounded-lg border border-dashed border-sidebar-border/70 p-8 text-center text-sm text-muted-foreground dark:border-sidebar-border"
            >
                {{
                    hasActiveFilters
                        ? 'Tidak ada komisi yang cocok dengan filter.'
                        : 'Belum ada riwayat komisi.'
                }}
            </p>

            <div
                v-else
                class="flex flex-col gap-6 transition-opacity"
                :class="
                    table.loading.value ? 'pointer-events-none opacity-60' : ''
                "
                :aria-busy="table.loading.value"
            >
                <div
                    v-for="group in groups"
                    :key="group.key"
                    class="rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-b border-sidebar-border/70 bg-muted/40 px-4 py-2 dark:border-sidebar-border"
                    >
                        <div class="flex items-center gap-2">
                            <Checkbox
                                v-if="
                                    canMarkPaid &&
                                    pendingRows(group.rows).length > 0
                                "
                                :model-value="groupSelection(group)"
                                aria-label="Pilih semua pending bulan ini"
                                @update:model-value="
                                    (v) => toggleGroup(group, v === true)
                                "
                            />
                            <h3 class="text-sm font-medium">
                                {{ group.label }}
                            </h3>
                        </div>
                        <div class="flex gap-4 text-xs text-muted-foreground">
                            <span
                                >Lunas:
                                <strong class="text-foreground">{{
                                    formatRupiah(group.totalPaid)
                                }}</strong></span
                            >
                            <span
                                >Pending:
                                <strong class="text-foreground">{{
                                    formatRupiah(group.totalPending)
                                }}</strong></span
                            >
                        </div>
                    </div>

                    <div
                        class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                    >
                        <div
                            v-for="entry in group.entries"
                            :key="entry.key"
                            class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"
                        >
                            <div class="flex items-start gap-3">
                                <Checkbox
                                    v-if="
                                        canMarkPaid &&
                                        entry.pendingIds.length > 0
                                    "
                                    class="mt-0.5"
                                    :model-value="
                                        entry.pendingIds.every((id) =>
                                            selectedIds.has(id),
                                        )
                                    "
                                    @update:model-value="
                                        (v) =>
                                            entry.pendingIds.forEach((id) =>
                                                toggleSelect(id, v === true),
                                            )
                                    "
                                />
                                <div>
                                    <p
                                        class="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium"
                                    >
                                        <button
                                            type="button"
                                            class="text-left underline-offset-2 hover:text-primary hover:underline"
                                            title="Lihat detail client"
                                            @click="
                                                showClient(entry.main.client.id)
                                            "
                                        >
                                            {{ entry.main.client.name }}
                                            <span
                                                class="text-xs font-normal text-muted-foreground"
                                            >
                                                ({{ entry.main.client.id }})
                                            </span>
                                        </button>
                                        <Badge
                                            v-for="part in entry.parts"
                                            :key="part.id"
                                            variant="outline"
                                            :class="typeBadgeClass(part)"
                                        >
                                            {{ typeLabel(part) }}
                                        </Badge>
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            formatCommissionDate(
                                                entry.main.created_at,
                                            )
                                        }}
                                        <span v-if="rowLabel(entry.main)">
                                            · {{ rowLabel(entry.main) }}
                                        </span>
                                        <span v-if="entry.main.client.village">
                                            · {{ entry.main.client.village }}
                                        </span>
                                        <span
                                            v-for="part in entry.parts.filter(
                                                (p) => p.invoice,
                                            )"
                                            :key="`period-${part.id}`"
                                        >
                                            · Tagihan
                                            {{
                                                formatPeriod(
                                                    part.invoice!.period_month,
                                                    part.invoice!.period_year,
                                                )
                                            }}
                                        </span>
                                        <span v-if="entry.main.is_history">
                                            · Data lama
                                        </span>
                                    </p>
                                    <p
                                        v-if="entry.parts.length > 1"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Pembayaran pertama:
                                        <template
                                            v-for="(part, index) in entry.parts"
                                            :key="part.id"
                                        >
                                            <span v-if="index > 0"> + </span>
                                            {{ typeLabel(part) }}
                                            {{ formatRupiah(part.amount) }}
                                            <span
                                                v-if="
                                                    entry.status === 'partial'
                                                "
                                                >({{
                                                    statusLabels[part.status]
                                                }})</span
                                            >
                                        </template>
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-medium">{{
                                    formatRupiah(entry.amount)
                                }}</span>
                                <Badge
                                    :variant="
                                        entry.status === 'paid'
                                            ? 'default'
                                            : entry.status === 'partial'
                                              ? 'outline'
                                              : 'secondary'
                                    "
                                >
                                    {{ statusLabels[entry.status] }}
                                </Badge>
                                <Button
                                    v-if="
                                        canMarkPaid &&
                                        entry.pendingIds.length > 0
                                    "
                                    size="sm"
                                    variant="outline"
                                    :disabled="markingEntryKey === entry.key"
                                    @click="markEntryPaid(entry)"
                                >
                                    Tandai Dibayar
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <DataPagination
                v-if="commissions.total > 0"
                class="mt-4"
                :page="commissions.current_page"
                :total-pages="Math.max(1, commissions.last_page)"
                :page-size="commissions.per_page"
                :page-size-options="[10, 25, 50, 100]"
                :range-label="rangeLabel"
                @update:page="(page) => table.update({ page })"
                @update:page-size="
                    (size) => size !== 'all' && table.update({ per_page: size })
                "
            />
        </div>

        <CommissionClientDialog
            v-model:open="detailOpen"
            :client-id="detailClientId"
        />
    </div>
</template>
