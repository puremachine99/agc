<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Clock4,
    HandCoins,
    Pencil,
    Trash2,
    Wallet,
    WalletCards,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PaymentController from '@/actions/App/Http/Controllers/Billing/PaymentController';
import EditPaymentDialog from '@/components/billing/EditPaymentDialog.vue';
import RecordHistoryDialog from '@/components/billing/RecordHistoryDialog.vue';
import type {
    CollectorOption,
    HistoryClient,
} from '@/components/billing/RecordHistoryDialog.vue';
import ComparisonBars from '@/components/charts/ComparisonBars.vue';
import ProportionBar from '@/components/charts/ProportionBar.vue';
import type { ProportionTone } from '@/components/charts/ProportionBar.vue';
import StackedBarChart from '@/components/charts/StackedBarChart.vue';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import KpiCard from '@/components/data-view/KpiCard.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import DateInput from '@/components/DateInput.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { confirmAction } from '@/composables/useConfirm';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import { useViewMode } from '@/composables/useViewMode';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';
import { payments as paymentsIndex } from '@/routes/billing';
import { recap } from '@/routes/collector';
import type { Paginated, SortDirection } from '@/types';

type PaymentMethod = 'midtrans' | 'cash' | 'transfer';
type DepositState = 'held' | 'deposited' | 'at_admin';

type Payment = {
    id: number;
    method: PaymentMethod;
    amount: number;
    reference: string | null;
    is_history: boolean;
    paid_at: string;
    deposited_at: string | null;
    held_by: 'collector' | 'admin';
    has_transfer_proof: boolean;
    transfer_bank: string | null;
    transfer_account_number: string | null;
    transfer_account_name: string | null;
    collector_id: number | null;
    collector: { id: number; name: string } | null;
    invoice: {
        id: number;
        period_month: number;
        period_year: number;
        amount: number;
        client: {
            id: number;
            name: string;
            sales: { id: number; name: string } | null;
        };
    };
};

type PaymentFilters = {
    search: string | null;
    method: PaymentMethod | null;
    /** "YYYY-MM-DD" */
    date_from: string | null;
    date_to: string | null;
    /** A collector's user id, or "none" for payments without one. */
    collector: string | null;
    sales_id: number | null;
    deposit: DepositState | null;
    sort: string;
    direction: SortDirection;
    per_page: number;
};

type PaymentStats = {
    total: number;
    count: number;
    average: number;
    cash: number;
    transfer: number;
    midtrans: number;
    cash_count: number;
    transfer_count: number;
    midtrans_count: number;
    held_cash: number;
    held_count: number;
    on_time_count: number;
    late_count: number;
};

type TrendPoint = {
    label: string;
    from: string;
    to: string;
} & Record<PaymentMethod, number>;

type PaymentMonitor = {
    trend: { granularity: 'day' | 'month'; points: TrendPoint[] };
    collectors: { id: number; name: string; count: number; amount: number }[];
};

const props = defineProps<{
    payments: Paginated<Payment>;
    filters: PaymentFilters;
    stats: PaymentStats;
    monitor: PaymentMonitor;
    filterOptions: {
        sales: { id: number; name: string }[];
        collectors: { id: number; name: string }[];
    };
    clients: HistoryClient[];
    collectorOptions: CollectorOption[];
}>();

const table = useServerTable({
    url: paymentsIndex().url,
    filters: props.filters,
    page: props.payments.current_page,
    defaults: { sort: 'paid_at', direction: 'desc', per_page: 25 },
    only: ['payments', 'filters', 'stats', 'monitor'],
});

/**
 * A filter dropdown bound to the server query: "all" clears the filter,
 * any other choice reloads the table from page 1.
 */
function filterModel(key: 'method' | 'collector' | 'sales_id' | 'deposit') {
    return computed({
        get: () =>
            table.query[key] === null ? 'all' : String(table.query[key]),
        set: (value: string) =>
            table.update({
                [key]:
                    value === 'all'
                        ? null
                        : key === 'sales_id'
                          ? Number(value)
                          : value,
            }),
    });
}

const methodFilter = filterModel('method');
const collectorFilter = filterModel('collector');
const salesFilter = filterModel('sales_id');
const depositFilter = filterModel('deposit');

/* ---------- Date range ---------- */

function isoDate(date: Date): string {
    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

type RangePreset =
    | 'all'
    | 'today'
    | 'last7'
    | 'last30'
    | 'this_month'
    | 'last_month'
    | 'this_year'
    | 'custom';

const presetLabel: Record<RangePreset, string> = {
    all: 'Semua Waktu',
    today: 'Hari Ini',
    last7: '7 Hari Terakhir',
    last30: '30 Hari Terakhir',
    this_month: 'Bulan Ini',
    last_month: 'Bulan Lalu',
    this_year: 'Tahun Ini',
    custom: 'Pilih Tanggal…',
};

/** The [from, to] range of a preset, computed from the browser's today. */
function presetRange(preset: RangePreset): [string, string] | null {
    const today = new Date();
    const daysAgo = (days: number) =>
        new Date(today.getFullYear(), today.getMonth(), today.getDate() - days);

    switch (preset) {
        case 'today':
            return [isoDate(today), isoDate(today)];
        case 'last7':
            return [isoDate(daysAgo(6)), isoDate(today)];
        case 'last30':
            return [isoDate(daysAgo(29)), isoDate(today)];
        case 'this_month':
            return [
                isoDate(new Date(today.getFullYear(), today.getMonth(), 1)),
                isoDate(today),
            ];
        case 'last_month':
            return [
                isoDate(new Date(today.getFullYear(), today.getMonth() - 1, 1)),
                isoDate(new Date(today.getFullYear(), today.getMonth(), 0)),
            ];
        case 'this_year':
            return [
                isoDate(new Date(today.getFullYear(), 0, 1)),
                isoDate(today),
            ];
        default:
            return null;
    }
}

const showCustomRange = ref(false);

const activePreset = computed<RangePreset>(() => {
    if (!table.query.date_from && !table.query.date_to) {
        return showCustomRange.value ? 'custom' : 'all';
    }

    const match = (Object.keys(presetLabel) as RangePreset[]).find((preset) => {
        const range = presetRange(preset);

        return (
            range &&
            range[0] === table.query.date_from &&
            range[1] === table.query.date_to
        );
    });

    return match && !showCustomRange.value ? match : 'custom';
});

const presetModel = computed({
    get: () => activePreset.value,
    set: (preset: RangePreset) => {
        if (preset === 'custom') {
            showCustomRange.value = true;

            return;
        }

        showCustomRange.value = false;
        const range = presetRange(preset);
        table.update({
            date_from: range?.[0] ?? null,
            date_to: range?.[1] ?? null,
        });
    },
});

const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');

watch(
    () => [props.filters.date_from, props.filters.date_to],
    ([from, to]) => {
        dateFrom.value = from ?? '';
        dateTo.value = to ?? '';
    },
);

function applyCustomRange() {
    table.update({
        date_from: dateFrom.value || null,
        date_to: dateTo.value || null,
    });
}

watch([dateFrom, dateTo], ([from, to]) => {
    if (
        (from || null) !== table.query.date_from ||
        (to || null) !== table.query.date_to
    ) {
        applyCustomRange();
    }
});

const isFiltering = computed(
    () =>
        table.query.method !== null ||
        table.query.collector !== null ||
        table.query.sales_id !== null ||
        table.query.deposit !== null ||
        table.query.date_from !== null ||
        table.query.date_to !== null ||
        !!table.query.search,
);

function resetFilters() {
    showCustomRange.value = false;
    table.update({
        search: null,
        method: null,
        collector: null,
        sales_id: null,
        deposit: null,
        date_from: null,
        date_to: null,
    });
}

const rangeLabel = computed(() => {
    const { date_from: from, date_to: to } = table.query;

    if (!from && !to) {
        return 'Semua waktu';
    }

    if (from && to && from === to) {
        return formatDate(from);
    }

    return `${from ? formatDate(from) : 'awal'} – ${to ? formatDate(to) : 'hari ini'}`;
});

/* ---------- Monitoring panel ---------- */

const methodLabel: Record<PaymentMethod, string> = {
    cash: 'Cash',
    transfer: 'Transfer',
    midtrans: 'Midtrans',
};

// Same order and colours as the trend chart's stacked series.
const methodTone: Record<PaymentMethod, ProportionTone> = {
    cash: 'blue',
    transfer: 'orange',
    midtrans: 'green',
};

const methodItems = computed(() =>
    (['cash', 'transfer', 'midtrans'] as const).map((method) => ({
        key: method,
        label: methodLabel[method],
        value: props.stats[method],
        hint: `${props.stats[`${method}_count`]} transaksi`,
        tone: methodTone[method],
    })),
);

const trendRows = computed(() =>
    props.monitor.trend.points.map((point) => ({
        label: point.label,
        values: {
            cash: point.cash,
            transfer: point.transfer,
            midtrans: point.midtrans,
        },
    })),
);

const trendHasData = computed(() =>
    props.monitor.trend.points.some(
        (p) => p.cash > 0 || p.transfer > 0 || p.midtrans > 0,
    ),
);

const bestPoint = computed(() =>
    props.monitor.trend.points.reduce<TrendPoint | null>((best, point) => {
        const total = point.cash + point.transfer + point.midtrans;
        const bestTotal = best ? best.cash + best.transfer + best.midtrans : 0;

        return total > bestTotal ? point : best;
    }, null),
);

/** Clicking a bar narrows the page to that day or month. */
function drillDown(index: number) {
    const point = props.monitor.trend.points[index];

    if (!point) {
        return;
    }

    showCustomRange.value = false;
    table.update({ date_from: point.from, date_to: point.to });
}

const activeTrendIndex = computed(() => {
    const index = props.monitor.trend.points.findIndex(
        (p) => p.from === table.query.date_from && p.to === table.query.date_to,
    );

    return index === -1 ? null : index;
});

const onTimeRate = computed(() => {
    const total = props.stats.on_time_count + props.stats.late_count;

    return total > 0
        ? Math.round((props.stats.on_time_count / total) * 100)
        : null;
});

const punctualityItems = computed(() => [
    {
        key: 'on_time',
        label: 'Sebelum / pas jatuh tempo',
        value: props.stats.on_time_count,
        tone: 'green' as const,
    },
    {
        key: 'late',
        label: 'Setelah jatuh tempo',
        value: props.stats.late_count,
        tone: 'orange' as const,
    },
]);

const collectorItems = computed(() =>
    props.monitor.collectors.map((collector) => ({
        label: collector.name,
        value: collector.amount,
        hint: `${collector.count} transaksi`,
    })),
);

function toggleMethod(method: string) {
    table.update({
        method:
            table.query.method === method ? null : (method as PaymentMethod),
    });
}

/* ---------- Table & actions ---------- */

const { can } = usePermissions();
const historyDialogOpen = ref(false);
const editDialogOpen = ref(false);
const editingPayment = ref<Payment | null>(null);

const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

/**
 * Online payments mirror the gateway and stay locked; cash/transfer can be
 * corrected by an admin even after it was handed in (setoran is re-totalled).
 */
function isManageable(payment: Payment): boolean {
    return payment.method !== 'midtrans';
}

/** Cash a collector took counts as "held" until it is deposited. */
function depositState(payment: Payment): DepositState | null {
    if (
        !['cash', 'transfer'].includes(payment.method) ||
        payment.collector_id === null ||
        payment.is_history
    ) {
        return null;
    }

    if (payment.held_by === 'admin') {
        return 'at_admin';
    }

    return payment.deposited_at === null ? 'held' : 'deposited';
}

function openEdit(payment: Payment) {
    editingPayment.value = payment;
    editDialogOpen.value = true;
}

async function destroyPayment(payment: Payment) {
    if (
        !(await confirmAction({
            title: `Hapus pembayaran ${payment.invoice.client.name} periode ${formatPeriod(payment.invoice.period_month, payment.invoice.period_year)}?`,
            description: payment.deposited_at
                ? 'Pembayaran ini sudah disetor. Tagihannya kembali belum lunas, komisi yang belum cair dibatalkan, dan total setorannya dikurangi.'
                : 'Tagihannya kembali belum lunas dan komisi yang belum cair dibatalkan.',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    withConfirmedPassword(() =>
        router.delete(PaymentController.destroy.url(payment.id), {
            preserveScroll: true,
        }),
    );
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pembayaran', href: paymentsIndex() }],
    },
});

const viewMode = useViewMode('payments');

const methodVariant: Record<
    PaymentMethod,
    'default' | 'secondary' | 'outline'
> = {
    midtrans: 'default',
    cash: 'secondary',
    transfer: 'outline',
};

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}

/** Sorting, searching and paging all happen on the server. */
const columns = [
    { key: 'client', label: 'Client', sortable: true },
    { key: 'sales', label: 'Sales', sortable: true },
    { key: 'period', label: 'Periode', sortable: true },
    { key: 'amount', label: 'Jumlah', sortable: true },
    { key: 'method', label: 'Metode', sortable: true },
    { key: 'collector', label: 'Collector', sortable: true },
    { key: 'deposit', label: 'Setoran' },
    { key: 'paid_at', label: 'Tanggal Bayar', sortable: true },
];
</script>

<template>
    <Head title="Pembayaran" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Pembayaran</h1>
                <p class="text-sm text-muted-foreground">
                    Uang yang benar-benar masuk (Midtrans, cash, &amp;
                    transfer). Angka dan grafik mengikuti filter; klik batang
                    grafik untuk melihat hari/bulan itu.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <Button
                    v-if="can('payments.record_history')"
                    @click="historyDialogOpen = true"
                >
                    Input Riwayat
                </Button>
                <ViewModeToggle v-model="viewMode" />
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Select v-model="presetModel">
                <SelectTrigger class="w-44">
                    <SelectValue placeholder="Rentang" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="(label, preset) in presetLabel"
                        :key="preset"
                        :value="preset"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <div
                v-if="activePreset === 'custom'"
                class="flex items-center gap-1.5"
            >
                <label for="payments-date-from" class="sr-only">
                    Dari tanggal
                </label>
                <DateInput
                    id="payments-date-from"
                    v-model="dateFrom"
                    class="w-36"
                />
                <span class="text-sm text-muted-foreground">s/d</span>
                <label for="payments-date-to" class="sr-only">
                    Sampai tanggal
                </label>
                <DateInput
                    id="payments-date-to"
                    v-model="dateTo"
                    class="w-36"
                />
            </div>

            <Select v-model="methodFilter">
                <SelectTrigger class="w-40">
                    <SelectValue placeholder="Metode" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Metode</SelectItem>
                    <SelectItem
                        v-for="(label, method) in methodLabel"
                        :key="method"
                        :value="method"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="collectorFilter">
                <SelectTrigger class="w-44">
                    <SelectValue placeholder="Collector" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Collector</SelectItem>
                    <SelectItem value="none">Tanpa Collector</SelectItem>
                    <SelectItem
                        v-for="collector in filterOptions.collectors"
                        :key="collector.id"
                        :value="String(collector.id)"
                    >
                        {{ collector.name }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="salesFilter">
                <SelectTrigger class="w-40">
                    <SelectValue placeholder="Sales" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Sales</SelectItem>
                    <SelectItem
                        v-for="sales in filterOptions.sales"
                        :key="sales.id"
                        :value="String(sales.id)"
                    >
                        {{ sales.name }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="depositFilter">
                <SelectTrigger class="w-44">
                    <SelectValue placeholder="Setoran" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Setoran</SelectItem>
                    <SelectItem value="held">Masih di Collector</SelectItem>
                    <SelectItem value="deposited">Sudah Disetor</SelectItem>
                </SelectContent>
            </Select>

            <Button
                v-if="isFiltering"
                variant="ghost"
                size="sm"
                @click="resetFilters"
            >
                <X class="size-4" />
                Reset Filter
            </Button>
        </div>

        <section
            class="flex flex-col gap-4 transition-opacity"
            :class="{ 'opacity-60': table.loading.value }"
            aria-label="Ringkasan pembayaran"
        >
            <p class="-mb-1 text-xs text-muted-foreground">
                Rentang:
                <span class="font-medium text-foreground">{{
                    rangeLabel
                }}</span>
            </p>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <KpiCard
                    label="Uang Masuk"
                    :value="formatRupiah(stats.total)"
                    :icon="HandCoins"
                    :hint="`${stats.count} transaksi`"
                />
                <KpiCard
                    label="Rata-rata per Transaksi"
                    :value="formatRupiah(stats.average)"
                    :icon="WalletCards"
                />
                <KpiCard
                    label="Kas Masih di Collector"
                    :value="formatRupiah(stats.held_cash)"
                    :icon="Wallet"
                    :hint="
                        stats.held_count > 0
                            ? `${stats.held_count} pembayaran cash belum disetor`
                            : 'Semua cash sudah disetor'
                    "
                    :href="can('collector.recap') ? recap() : undefined"
                />
                <KpiCard
                    label="Bayar Tepat Waktu"
                    :value="onTimeRate === null ? '–' : `${onTimeRate}%`"
                    :icon="Clock4"
                    :hint="`${stats.late_count} pembayaran setelah jatuh tempo`"
                />
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 lg:col-span-2 dark:border-sidebar-border"
                >
                    <div
                        class="mb-3 flex flex-wrap items-start justify-between gap-2"
                    >
                        <div>
                            <h2 class="text-sm font-medium">
                                Uang Masuk per
                                {{
                                    monitor.trend.granularity === 'day'
                                        ? 'Hari'
                                        : 'Bulan'
                                }}
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    filters.date_from
                                        ? 'Sesuai rentang tanggal.'
                                        : '12 bulan terakhir.'
                                }}
                                Klik batang untuk melihat detailnya.
                            </p>
                        </div>
                        <p
                            v-if="bestPoint && trendHasData"
                            class="text-xs text-muted-foreground"
                        >
                            Tertinggi:
                            <span class="font-medium text-foreground">
                                {{ bestPoint.label }} ({{
                                    formatRupiah(
                                        bestPoint.cash +
                                            bestPoint.transfer +
                                            bestPoint.midtrans,
                                    )
                                }})
                            </span>
                        </p>
                    </div>
                    <StackedBarChart
                        v-if="trendHasData"
                        :rows="trendRows"
                        :series="[
                            { key: 'cash', label: 'Cash' },
                            { key: 'transfer', label: 'Transfer' },
                            { key: 'midtrans', label: 'Midtrans' },
                        ]"
                        :format-value="formatRupiah"
                        :active-index="activeTrendIndex"
                        aria-label="Uang masuk per periode dan metode"
                        @select="drillDown"
                    />
                    <p
                        v-else
                        class="flex h-40 items-center justify-center text-sm text-muted-foreground"
                    >
                        Belum ada pembayaran pada rentang ini.
                    </p>
                </div>

                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">Metode Pembayaran</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Klik untuk menyaring.
                    </p>
                    <ProportionBar
                        :items="methodItems"
                        :format-value="formatRupiah"
                        :active-key="table.query.method"
                        selectable
                        @select="toggleMethod"
                    />
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">Collector Teratas</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Uang yang diterima langsung oleh collector.
                    </p>
                    <ComparisonBars
                        v-if="collectorItems.length"
                        :items="collectorItems"
                        :format-value="formatRupiah"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Belum ada pembayaran lewat collector.
                    </p>
                </div>

                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">Ketepatan Bayar</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Tanggal bayar dibanding jatuh tempo invoice-nya (jumlah
                        transaksi).
                    </p>
                    <ProportionBar
                        v-if="stats.count > 0"
                        :items="punctualityItems"
                        :format-value="(value) => `${value} transaksi`"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Belum ada data.
                    </p>
                </div>
            </div>
        </section>

        <RecordHistoryDialog
            v-if="can('payments.record_history')"
            v-model:open="historyDialogOpen"
            :clients="clients"
            :collector-options="collectorOptions"
        />

        <EditPaymentDialog
            v-if="can('payments.update')"
            v-model:open="editDialogOpen"
            :payment="editingPayment"
            :collector-options="collectorOptions"
        />

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="payments.data"
            :row-key="(row) => row.id"
            :paginator="payments"
            :sort="filters.sort"
            :direction="filters.direction"
            :search="filters.search"
            :loading="table.loading.value"
            search-placeholder="Cari client, sales, collector, referensi..."
            @query="table.update"
        >
            <template #cell-client="{ row }">
                {{ row.invoice.client.name }}
                <span class="text-xs text-muted-foreground">
                    ({{ row.invoice.client.id }})
                </span>
            </template>
            <template #cell-sales="{ row }">
                {{ row.invoice.client.sales?.name ?? '-' }}
            </template>
            <template #cell-period="{ row }">
                {{
                    formatPeriod(
                        row.invoice.period_month,
                        row.invoice.period_year,
                    )
                }}
            </template>
            <template #cell-amount="{ row }">
                <span class="tabular-nums">{{ formatRupiah(row.amount) }}</span>
                <span
                    v-if="row.amount < row.invoice.amount"
                    class="block text-xs text-muted-foreground"
                >
                    dari {{ formatRupiah(row.invoice.amount) }}
                </span>
            </template>
            <template #cell-method="{ row }">
                <Badge :variant="methodVariant[row.method]">
                    {{ methodLabel[row.method] }}
                </Badge>
            </template>
            <template #cell-collector="{ row }">
                {{ row.collector?.name ?? '-' }}
            </template>
            <template #cell-deposit="{ row }">
                <Badge
                    v-if="depositState(row) === 'held'"
                    variant="destructive"
                >
                    Di collector
                </Badge>
                <Badge
                    v-else-if="depositState(row) === 'deposited'"
                    variant="secondary"
                >
                    Disetor
                </Badge>
                <Badge
                    v-else-if="depositState(row) === 'at_admin'"
                    variant="outline"
                >
                    Di admin
                </Badge>
                <span v-else class="text-muted-foreground">-</span>
                <p
                    v-if="row.transfer_account_name"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    {{ row.transfer_bank }} a.n. {{ row.transfer_account_name }}
                </p>
                <a
                    v-if="row.has_transfer_proof"
                    :href="PaymentController.proof.url(row.id)"
                    target="_blank"
                    class="text-xs text-primary underline"
                >
                    Lihat bukti
                </a>
            </template>
            <template #cell-paid_at="{ row }">
                {{ formatDateTime(row.paid_at) }}
            </template>
            <template #actions="{ row }">
                <div v-if="isManageable(row)" class="flex justify-end gap-1">
                    <Button
                        v-if="can('payments.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="can('payments.delete')"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyPayment(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid
            v-else
            :items="payments.data"
            :row-key="(item) => item.id"
            :paginator="payments"
            :search="filters.search"
            :loading="table.loading.value"
            search-placeholder="Cari client, sales, collector, referensi..."
            @query="table.update"
        >
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">
                                {{ item.invoice.client.name }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    formatPeriod(
                                        item.invoice.period_month,
                                        item.invoice.period_year,
                                    )
                                }}
                            </p>
                        </div>
                        <Badge :variant="methodVariant[item.method]">
                            {{ methodLabel[item.method] }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Jumlah: {{ formatRupiah(item.amount) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Sales: {{ item.invoice.client.sales?.name ?? '-' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Collector: {{ item.collector?.name ?? '-' }}
                        <template v-if="depositState(item) === 'held'">
                            · belum disetor
                        </template>
                        <template
                            v-else-if="depositState(item) === 'deposited'"
                        >
                            · disetor
                        </template>
                        <template v-else-if="depositState(item) === 'at_admin'">
                            · di admin ({{ item.transfer_account_name }})
                        </template>
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Dibayar: {{ formatDateTime(item.paid_at) }}
                    </p>
                    <div
                        v-if="isManageable(item)"
                        class="mt-2 flex justify-end gap-1"
                    >
                        <Button
                            v-if="can('payments.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="can('payments.delete')"
                            variant="ghost"
                            size="icon-sm"
                            @click="destroyPayment(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>
    </div>
</template>
