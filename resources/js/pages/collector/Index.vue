<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    AlarmClock,
    Banknote,
    CalendarDays,
    CircleDollarSign,
    HandCoins,
    MapPin,
    MessageCircle,
    ReceiptText,
    TriangleAlert,
    Wallet,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InvoiceDetailDialog from '@/components/billing/InvoiceDetailDialog.vue';
import PayCashDialog from '@/components/billing/PayCashDialog.vue';
import ProportionBar from '@/components/charts/ProportionBar.vue';
import StackedBarChart from '@/components/charts/StackedBarChart.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import KpiCard from '@/components/data-view/KpiCard.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import type { SearchableOption } from '@/components/SearchableSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useInvoiceClientHistory } from '@/composables/useInvoiceClientHistory';
import type { WithClientHistory } from '@/composables/useInvoiceClientHistory';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import { useViewMode } from '@/composables/useViewMode';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';
import { index, recap, schedule } from '@/routes/collector';
import { index as depositsIndex } from '@/routes/collector/deposits';
import type { Paginated, SortDirection } from '@/types';

type InvoiceStatus = 'unpaid' | 'pending' | 'paid' | 'failed';
type PaymentMethod = 'midtrans' | 'cash' | 'transfer';

type PaymentEntry = {
    id: number;
    method: PaymentMethod;
    amount: number;
    reference: string | null;
    paid_at: string;
    collector: { id: number; name: string } | null;
};

type ClientInvoiceSummary = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
    due_date: string;
    payments: PaymentEntry[];
};

type PackageChangeEntry = {
    id: number;
    old_package: { id: number; name: string } | null;
    old_price: number | null;
    new_package: { id: number; name: string } | null;
    new_price: number;
    effective_month: number;
    effective_year: number;
    changed_by: { id: number; name: string } | null;
    note: string | null;
};

type Invoice = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
    due_date: string;
    paid_at: string | null;
    /** Already paid towards it (cash in parts). */
    paid_amount: number | string | null;
    client: {
        id: number;
        name: string;
        phone: string | null;
        address: string | null;
        village: string | null;
        district: string | null;
        city: string | null;
        province: string | null;
        latitude: number | null;
        longitude: number | null;
        joined_at: string;
        sales: { id: number; name: string; phone: string | null } | null;
        package: { id: number; name: string; price: number } | null;
        collector_list: {
            id: number;
            name: string;
            collector: { id: number; name: string } | null;
        } | null;
        /** Loaded when a dialog opens (see useInvoiceClientHistory). */
        invoices?: ClientInvoiceSummary[];
        package_changes?: PackageChangeEntry[];
    };
};

type View = 'due' | 'unpaid' | 'paid' | 'any';

type Filters = {
    search: string | null;
    view: View;
    period: string | null;
    village: string | null;
    sales_id: number | null;
    client: number | null;
    collector: number | null;
    aging: string | null;
    sort: string;
    direction: SortDirection;
    per_page: number;
};

type Monitor = {
    summary: {
        count: number;
        billed: number;
        paid: number;
        outstanding: number;
        collection_rate: number | null;
        paid_count: number;
        overdue_count: number;
        overdue_amount: number;
    };
    trend: {
        period: string;
        label: string;
        billed: number;
        paid: number;
        outstanding: number;
    }[];
    aging: { key: string; label: string; count: number; amount: number }[];
    topDebtors: {
        client_id: number;
        name: string;
        months: number;
        amount: number;
        oldest_due: string | null;
    }[];
};

type VillageRow = {
    village: string;
    count: number;
    unpaid_count: number;
    outstanding: number;
};

const props = defineProps<{
    invoices: Paginated<Invoice>;
    /**
     * What the viewer earns from each bill on the page (invoice id => amount):
     * an estimate when unpaid, the commission on record when paid. Null for
     * someone who is not a sales.
     */
    commissionByInvoice: Record<
        number,
        { amount: number; earned: boolean }
    > | null;
    /** Ids of the bills on the page that are their client's first (new customer). */
    firstJoinInvoiceIds: number[];
    filters: Filters;
    seesAllLists: boolean;
    monitor: Monitor;
    villages: VillageRow[];
    stats: {
        cash_this_month: number;
        held_cash: number;
        /** The viewer's own commission on these unpaid bills; null for a non-sales. */
        estimated_commission: number | null;
    };
    filterOptions: {
        periods: string[];
        sales: { id: number; name: string }[];
        clients: { id: number; name: string; village: string | null }[];
        collectors: { id: number; name: string }[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tagih Pelanggan', href: index() }],
    },
});

const page = usePage<{ name: string }>();
const { can } = usePermissions();
const viewMode = useViewMode('collector-invoices');

const NO_VILLAGE = '__none';
const ALL = 'all';

const table = useServerTable({
    url: index().url,
    filters: props.filters,
    page: props.invoices.current_page,
    defaults: {
        view: 'due',
        sort: 'due_date',
        direction: 'asc',
        per_page: 25,
    },
    only: ['invoices', 'filters', 'monitor', 'villages', 'stats'],
});

/* ---------- Filters ---------- */

const viewLabels: Record<View, string> = {
    due: 'Perlu ditagih (≤3 hari / telat, ikut jadwal)',
    unpaid: 'Semua belum lunas',
    paid: 'Sudah lunas',
    any: 'Semua tagihan',
};

const viewFilter = computed({
    get: () => table.query.view,
    set: (value: View) => table.update({ view: value }),
});

/** A Select bound to one nullable filter, where "all" means no filter. */
function nullableFilter(key: 'period' | 'village') {
    return computed({
        get: () => (table.query[key] as string | null) ?? ALL,
        set: (value: string) =>
            table.update({ [key]: value === ALL ? null : value }),
    });
}

const periodFilter = nullableFilter('period');
const villageFilter = nullableFilter('village');

function idFilter(key: 'sales_id' | 'client' | 'collector') {
    return computed({
        get: () => (table.query[key] === null ? ALL : String(table.query[key])),
        set: (value: string) =>
            table.update({ [key]: value === ALL ? null : Number(value) }),
    });
}

const salesFilter = idFilter('sales_id');
const clientFilter = idFilter('client');

/** Options of the searchable client picker: name, ID and village are all searchable. */
const clientSelectOptions = computed<SearchableOption[]>(() => [
    { value: ALL, label: 'Semua pelanggan' },
    ...props.filterOptions.clients.map((client) => ({
        value: String(client.id),
        label: `${client.name} (${client.id})${client.village ? ` · ${client.village}` : ''}`,
    })),
]);
const collectorFilter = idFilter('collector');

const villageSelectOptions = computed<SearchableOption[]>(() => [
    { value: ALL, label: 'Semua desa' },
    ...props.villages.map((row) => ({
        value: row.village,
        label: `${villageLabel(row.village)} (${row.unpaid_count})`,
    })),
]);

const salesSelectOptions = computed<SearchableOption[]>(() => [
    { value: ALL, label: 'Semua sales' },
    ...props.filterOptions.sales.map((sales) => ({
        value: String(sales.id),
        label: sales.name,
    })),
]);

const collectorSelectOptions = computed<SearchableOption[]>(() => [
    { value: ALL, label: 'Semua kolektor' },
    ...props.filterOptions.collectors.map((collector) => ({
        value: String(collector.id),
        label: collector.name,
    })),
]);

/** Toggle a filter from a click on a chart: a second click clears it. */
function toggleFilter(key: 'period' | 'village' | 'aging', value: string) {
    const clearing = table.query[key] === value;

    table.update({
        [key]: clearing ? null : value,
        // Bills of an aging bucket are unpaid ones by definition.
        ...(key === 'aging' && !clearing && table.query.view !== 'any'
            ? { view: 'unpaid' as View }
            : {}),
    });
}

const isFiltering = computed(
    () =>
        table.query.view !== 'due' ||
        !!table.query.search ||
        table.query.period !== null ||
        table.query.village !== null ||
        table.query.sales_id !== null ||
        table.query.client !== null ||
        table.query.collector !== null ||
        table.query.aging !== null,
);

function resetFilters() {
    table.update({
        view: 'due',
        search: null,
        period: null,
        village: null,
        sales_id: null,
        client: null,
        collector: null,
        aging: null,
    });
}

function villageLabel(village: string): string {
    return village === NO_VILLAGE ? 'Tanpa desa' : village;
}

function periodLabel(period: string): string {
    const [year, month] = period.split('-').map(Number);

    return formatPeriod(month, year);
}

const agingLabel = computed(
    () =>
        props.monitor.aging.find((bucket) => bucket.key === table.query.aging)
            ?.label ?? null,
);

/** What the overview describes, in words. */
const scopeSummary = computed(() => {
    const parts = [
        props.filters.period ? periodLabel(props.filters.period) : null,
        props.filters.village
            ? `Desa ${villageLabel(props.filters.village)}`
            : null,
        props.filters.sales_id
            ? `Sales ${props.filterOptions.sales.find((s) => s.id === props.filters.sales_id)?.name ?? ''}`
            : null,
        props.filters.client
            ? `Pelanggan ${props.filterOptions.clients.find((c) => c.id === props.filters.client)?.name ?? ''}`
            : null,
        props.filters.collector
            ? `Kolektor ${props.filterOptions.collectors.find((c) => c.id === props.filters.collector)?.name ?? ''}`
            : null,
        props.filters.search ? `"${props.filters.search}"` : null,
    ].filter(Boolean);

    if (parts.length) {
        return parts.join(' · ');
    }

    return props.seesAllLists
        ? 'Semua daftar tagih, semua periode'
        : 'Semua pelanggan di daftar tagih Anda, semua periode';
});

/* ---------- Overview panels ---------- */

const summary = computed(() => props.monitor.summary);

function formatPercent(value: number | null): string {
    return value === null
        ? '-'
        : `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
}

const trendRows = computed(() =>
    props.monitor.trend.map((point) => ({
        label: point.label,
        values: { paid: point.paid, outstanding: point.outstanding },
    })),
);

const activeTrendIndex = computed(() => {
    const position = props.monitor.trend.findIndex(
        (point) => point.period === table.query.period,
    );

    return position === -1 ? null : position;
});

function selectTrendPeriod(position: number) {
    const point = props.monitor.trend[position];

    if (point) {
        toggleFilter('period', point.period);
    }
}

const agingTones = ['blue', 'amber', 'orange', 'pink', 'pink'] as const;

const agingItems = computed(() =>
    props.monitor.aging.map((bucket, position) => ({
        key: bucket.key,
        label: bucket.label,
        value: bucket.amount,
        hint: `${bucket.count} tagihan`,
        tone: agingTones[position],
    })),
);

const hasAging = computed(() =>
    props.monitor.aging.some((bucket) => bucket.amount > 0),
);

const maxVillageOutstanding = computed(() =>
    Math.max(1, ...props.villages.map((row) => row.outstanding)),
);

function searchClient(name: string) {
    table.update({ search: name, view: 'unpaid', aging: null });
}

/* ---------- Rows ---------- */

function paidOf(invoice: Invoice): number {
    return Number(invoice.paid_amount ?? 0);
}

/** What is still to collect: the bill minus what was paid in parts. */
function remainingOf(invoice: Invoice): number {
    return invoice.status === 'paid'
        ? 0
        : Math.max(0, invoice.amount - paidOf(invoice));
}

function daysUntilDue(dueDate: string): number {
    const due = new Date(dueDate);
    due.setHours(0, 0, 0, 0);

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return Math.round((due.getTime() - today.getTime()) / 86_400_000);
}

function dueLabel(dueDate: string): string {
    const days = daysUntilDue(dueDate);

    if (days < 0) {
        return `Telat ${Math.abs(days)} hari`;
    }

    return days === 0 ? 'Jatuh tempo hari ini' : `H-${days}`;
}

function dueVariant(dueDate: string): 'default' | 'secondary' | 'destructive' {
    const days = daysUntilDue(dueDate);

    if (days < 0) {
        return 'destructive';
    }

    return days <= 1 ? 'secondary' : 'default';
}

/** wa.me link with a polite, ready-to-send payment reminder. */
function reminderUrl(invoice: Invoice): string | null {
    const digits = invoice.client.phone?.replace(/\D/g, '');

    if (!digits) {
        return null;
    }

    const phone = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
    const days = daysUntilDue(invoice.due_date);
    const when =
        days < 0
            ? `sudah lewat jatuh tempo (${formatDate(invoice.due_date)})`
            : `jatuh tempo ${formatDate(invoice.due_date)}`;
    const message = [
        `Halo ${invoice.client.name},`,
        '',
        `Kami mengingatkan tagihan internet ${page.props.name} periode ${formatPeriod(invoice.period_month, invoice.period_year)} sebesar ${formatRupiah(remainingOf(invoice))}, ${when}.`,
        '',
        'Kami akan mampir untuk menagih, atau silakan kabari kami bila sudah membayar. Terima kasih.',
    ].join('\n');

    return `https://wa.me/${phone}?text=${encodeURIComponent(message)}`;
}

function mapUrl(invoice: Invoice): string | null {
    const { latitude, longitude } = invoice.client;

    return latitude && longitude
        ? `https://www.google.com/maps/search/?api=1&query=${latitude},${longitude}`
        : null;
}

/** The viewer's commission on a bill, or null when they earn none here. */
function commissionOf(
    invoice: Invoice,
): { amount: number; earned: boolean } | null {
    return props.commissionByInvoice?.[invoice.id] ?? null;
}

const columns = computed(() => [
    { key: 'client', label: 'Pelanggan', sortable: true },
    { key: 'village', label: 'Desa', sortable: true },
    { key: 'sales', label: 'Sales', sortable: true },
    { key: 'period', label: 'Periode', sortable: true },
    { key: 'amount', label: 'Sisa Tagihan', sortable: true },
    ...(props.commissionByInvoice !== null
        ? [{ key: 'commission', label: 'Komisi Saya' }]
        : []),
    { key: 'due_date', label: 'Jatuh Tempo', sortable: true },
]);

const rangeLabel = computed(() => {
    const { from, to, total } = props.invoices;

    return total === 0 || from === null || to === null
        ? 'Tidak ada tagihan'
        : `${from}–${to} dari ${total} tagihan`;
});

const emptyMessage = computed(() => {
    if (table.query.view === 'due' && !isFiltering.value) {
        return 'Tidak ada yang jatuh tempo ≤3 hari. Pilih "Semua belum lunas" untuk melihat tagihan lain.';
    }

    return 'Tidak ada tagihan yang cocok dengan filter.';
});

/* ---------- Dialogs ---------- */

const detailOpen = ref(false);
const detailTarget = ref<WithClientHistory<Invoice> | null>(null);
const cashDialogOpen = ref(false);
const cashTarget = ref<WithClientHistory<Invoice> | null>(null);
const { withClientHistory } = useInvoiceClientHistory();

async function openDetail(invoice: Invoice) {
    const detailed = await withClientHistory(invoice);

    if (detailed) {
        detailTarget.value = detailed;
        detailOpen.value = true;
    }
}

async function openCashDialog(invoice: Invoice) {
    const detailed = await withClientHistory(invoice);

    if (detailed) {
        showCashDialog(detailed);
    }
}

function showCashDialog(invoice: WithClientHistory<Invoice>) {
    cashTarget.value = invoice;
    cashDialogOpen.value = true;
}

function payFromDetail() {
    if (detailTarget.value) {
        const invoice = detailTarget.value;
        detailOpen.value = false;
        showCashDialog(invoice);
    }
}

function isInteractive(event: MouseEvent): boolean {
    return !!(event.target as HTMLElement | null)?.closest(
        'button, a, input, [role="checkbox"]',
    );
}

function handleRowClick(invoice: Invoice, event: MouseEvent) {
    if (!isInteractive(event)) {
        openDetail(invoice);
    }
}
</script>

<template>
    <Head title="Tagih Pelanggan" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Tagih Pelanggan</h1>
                <p class="text-sm text-muted-foreground">
                    Tagihan pelanggan di daftar tagih
                    {{ seesAllLists ? 'semua kolektor' : 'Anda' }}. Saring per
                    desa untuk menagih satu rute, kirim pengingat lewat
                    WhatsApp, lalu catat uang tunai lewat
                    <strong>Terima Bayaran</strong> (bayar sebagian juga boleh).
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Button as-child size="sm" variant="outline">
                    <Link :href="schedule()">
                        <CalendarDays class="size-4" />
                        Jadwal Penagihan
                    </Link>
                </Button>
                <Button
                    v-if="can('collector.recap')"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="recap()">
                        <Wallet class="size-4" />
                        Rekap &amp; Setoran
                    </Link>
                </Button>
                <ViewModeToggle v-model="viewMode" />
            </div>
        </div>

        <!-- Filters -->
        <div class="flex flex-wrap items-center gap-2">
            <Select v-model="viewFilter">
                <SelectTrigger class="w-full sm:w-60" aria-label="Tampilkan">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="(label, value) in viewLabels"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="periodFilter">
                <SelectTrigger class="w-full sm:w-44" aria-label="Periode">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">Semua periode</SelectItem>
                    <SelectItem
                        v-for="period in filterOptions.periods"
                        :key="period"
                        :value="period"
                    >
                        {{ periodLabel(period) }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <SearchableSelect
                v-model="villageFilter"
                :options="villageSelectOptions"
                class="w-full sm:w-48"
                placeholder="Semua desa"
                search-placeholder="Cari desa…"
                empty-text="Desa tidak ditemukan."
            />

            <SearchableSelect
                v-if="filterOptions.sales.length > 1"
                v-model="salesFilter"
                :options="salesSelectOptions"
                class="w-full sm:w-44"
                placeholder="Semua sales"
                search-placeholder="Cari sales…"
                empty-text="Sales tidak ditemukan."
            />

            <SearchableSelect
                v-model="clientFilter"
                :options="clientSelectOptions"
                class="w-full sm:w-64"
                placeholder="Semua pelanggan"
                search-placeholder="Cari nama, ID, atau desa…"
                empty-text="Pelanggan tidak ditemukan."
            />

            <SearchableSelect
                v-if="seesAllLists"
                v-model="collectorFilter"
                :options="collectorSelectOptions"
                class="w-full sm:w-44"
                placeholder="Semua kolektor"
                search-placeholder="Cari kolektor…"
                empty-text="Kolektor tidak ditemukan."
            />

            <Badge v-if="agingLabel" variant="secondary" class="gap-1 py-1">
                {{ agingLabel }}
                <button
                    type="button"
                    aria-label="Hapus filter umur tunggakan"
                    @click="table.update({ aging: null })"
                >
                    <X class="size-3" />
                </button>
            </Badge>

            <Button
                v-if="isFiltering"
                variant="ghost"
                size="sm"
                @click="resetFilters"
            >
                <X class="size-4" />
                Reset
            </Button>
        </div>

        <!-- Overview -->
        <section
            class="flex flex-col gap-4 transition-opacity"
            :class="{ 'opacity-60': table.loading.value }"
            aria-label="Ringkasan tagihan"
        >
            <p class="-mb-1 text-xs text-muted-foreground">
                Ringkasan untuk:
                <span class="font-medium text-foreground">{{
                    scopeSummary
                }}</span>
            </p>

            <div
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6"
            >
                <KpiCard
                    label="Sisa Harus Ditagih"
                    :value="formatRupiah(summary.outstanding)"
                    :icon="AlarmClock"
                    :hint="`${summary.count - summary.paid_count} tagihan belum lunas`"
                />
                <KpiCard
                    label="Lewat Jatuh Tempo"
                    :value="formatRupiah(summary.overdue_amount)"
                    :icon="TriangleAlert"
                    :hint="`${summary.overdue_count} tagihan telat`"
                />
                <KpiCard
                    label="Sudah Masuk"
                    :value="formatRupiah(summary.paid)"
                    :icon="HandCoins"
                    :hint="`Tingkat tagih ${formatPercent(summary.collection_rate)} dari ${formatRupiah(summary.billed)}`"
                />
                <KpiCard
                    label="Tunai Diterima Bulan Ini"
                    :value="formatRupiah(stats.cash_this_month)"
                    :icon="Banknote"
                    hint="Uang tunai yang diterima langsung"
                />
                <KpiCard
                    label="Belum Disetor"
                    :value="formatRupiah(stats.held_cash)"
                    :icon="Wallet"
                    hint="Tunai & transfer ke rekening Anda, setor ke kantor"
                    :href="
                        can('collector.submit_deposits')
                            ? depositsIndex()
                            : can('collector.recap')
                              ? recap()
                              : undefined
                    "
                />
                <KpiCard
                    v-if="stats.estimated_commission !== null"
                    label="Estimasi Komisi Saya"
                    :value="formatRupiah(stats.estimated_commission)"
                    :icon="CircleDollarSign"
                    hint="Jika semua yang belum lunas dibayar"
                />
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 lg:col-span-2 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">
                        Tren Penagihan 12 Periode
                    </h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Tinggi batang = total tagihan. Klik batang untuk
                        menyaring periode itu.
                    </p>
                    <StackedBarChart
                        :rows="trendRows"
                        :series="[
                            { key: 'paid', label: 'Sudah masuk' },
                            { key: 'outstanding', label: 'Belum terbayar' },
                        ]"
                        :format-value="formatRupiah"
                        :active-index="activeTrendIndex"
                        aria-label="Tren tagihan per periode"
                        @select="selectTrendPeriod"
                    />
                </div>

                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">Umur Tunggakan</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Sisa tagihan menurut lama telatnya. Klik untuk
                        menyaring.
                    </p>
                    <ProportionBar
                        v-if="hasAging"
                        :items="agingItems"
                        :format-value="formatRupiah"
                        :active-key="table.query.aging"
                        selectable
                        @select="(key) => toggleFilter('aging', key)"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Tidak ada tunggakan.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <h2 class="flex items-center gap-1.5 text-sm font-medium">
                        <MapPin class="size-4 text-muted-foreground" />
                        Rute per Desa
                    </h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Sisa tagihan per desa. Klik desa untuk menagih satu
                        rute.
                    </p>
                    <ul
                        v-if="villages.length"
                        class="flex max-h-72 flex-col gap-1 overflow-y-auto pr-1 text-sm"
                    >
                        <li v-for="row in villages" :key="row.village">
                            <button
                                type="button"
                                class="flex w-full flex-col gap-1 rounded-md px-1.5 py-1.5 text-left transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="{
                                    'bg-muted':
                                        table.query.village === row.village,
                                }"
                                @click="toggleFilter('village', row.village)"
                            >
                                <span
                                    class="flex items-baseline justify-between gap-2"
                                >
                                    <span class="truncate font-medium">
                                        {{ villageLabel(row.village) }}
                                    </span>
                                    <span class="shrink-0 tabular-nums">
                                        {{ formatRupiah(row.outstanding) }}
                                    </span>
                                </span>
                                <span
                                    class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                                >
                                    <span
                                        class="block h-full rounded-full bg-[#eb6834] dark:bg-[#d95926]"
                                        :style="{
                                            width: `${(row.outstanding / maxVillageOutstanding) * 100}%`,
                                        }"
                                    />
                                </span>
                                <span class="text-xs text-muted-foreground">
                                    {{ row.unpaid_count }} belum lunas dari
                                    {{ row.count }} tagihan
                                </span>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        Belum ada tagihan.
                    </p>
                </div>

                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">Penunggak Terbesar</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Klik nama untuk melihat tagihannya.
                    </p>
                    <ol
                        v-if="monitor.topDebtors.length"
                        class="flex flex-col divide-y divide-sidebar-border/70 text-sm dark:divide-sidebar-border"
                    >
                        <li
                            v-for="(debtor, position) in monitor.topDebtors"
                            :key="debtor.client_id"
                        >
                            <button
                                type="button"
                                class="flex w-full items-center gap-3 rounded-md px-1.5 py-2 text-left transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                @click="searchClient(debtor.name)"
                            >
                                <span
                                    class="w-4 shrink-0 text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ position + 1 }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-medium">
                                        {{ debtor.name }}
                                    </span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{ debtor.months }} bulan
                                        <template v-if="debtor.oldest_due">
                                            · sejak
                                            {{ formatDate(debtor.oldest_due) }}
                                        </template>
                                    </span>
                                </span>
                                <span class="shrink-0 font-medium tabular-nums">
                                    {{ formatRupiah(debtor.amount) }}
                                </span>
                            </button>
                        </li>
                    </ol>
                    <p v-else class="text-sm text-muted-foreground">
                        Tidak ada penunggak.
                    </p>
                </div>
            </div>
        </section>

        <!-- List -->
        <section class="flex flex-col gap-3" aria-label="Daftar tagihan">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="flex items-center gap-1.5 font-medium">
                    <ReceiptText class="size-4 text-muted-foreground" />
                    {{ viewLabels[filters.view] }}
                </h2>
                <p class="text-xs text-muted-foreground">
                    {{ rangeLabel }} · klik baris untuk detail
                </p>
            </div>

            <DataTable
                v-if="viewMode === 'table'"
                :columns="columns"
                :rows="invoices.data"
                :row-key="(row) => row.id"
                :paginator="invoices"
                :sort="filters.sort"
                :direction="filters.direction"
                :search="filters.search"
                :loading="table.loading.value"
                search-placeholder="Cari nama, ID, HP, alamat, desa, sales…"
                :row-class="() => 'cursor-pointer'"
                @query="table.update"
                @row-click="handleRowClick"
            >
                <template #cell-client="{ row }">
                    <span class="font-medium">{{ row.client.name }}</span>
                    <span class="text-xs text-muted-foreground">
                        ({{ row.client.id }})
                    </span>
                    <Badge
                        v-if="firstJoinInvoiceIds.includes(row.id)"
                        variant="secondary"
                        class="ml-1"
                    >
                        First join
                    </Badge>
                    <span
                        v-if="row.client.phone"
                        class="block text-xs text-muted-foreground"
                    >
                        {{ row.client.phone }}
                    </span>
                </template>
                <template #cell-village="{ row }">
                    {{ row.client.village || '-' }}
                </template>
                <template #cell-sales="{ row }">
                    {{ row.client.sales?.name ?? '-' }}
                </template>
                <template #cell-period="{ row }">
                    {{ formatPeriod(row.period_month, row.period_year) }}
                </template>
                <template #cell-amount="{ row }">
                    <span class="font-medium tabular-nums">
                        {{
                            formatRupiah(
                                row.status === 'paid'
                                    ? row.amount
                                    : remainingOf(row),
                            )
                        }}
                    </span>
                    <span
                        v-if="row.status !== 'paid' && paidOf(row) > 0"
                        class="block text-xs text-muted-foreground"
                    >
                        dicicil {{ formatRupiah(paidOf(row)) }} dari
                        {{ formatRupiah(row.amount) }}
                    </span>
                </template>
                <template #cell-commission="{ row }">
                    <template v-if="commissionOf(row)">
                        <span
                            class="font-medium tabular-nums"
                            :class="{
                                'text-muted-foreground':
                                    commissionOf(row)!.amount === 0,
                            }"
                        >
                            {{ commissionOf(row)!.earned ? '' : '≈ '
                            }}{{ formatRupiah(commissionOf(row)!.amount) }}
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            {{
                                commissionOf(row)!.earned
                                    ? 'Sudah tercatat'
                                    : commissionOf(row)!.amount > 0
                                      ? 'Dapat bila lunas'
                                      : 'Bukan komisimu'
                            }}
                        </span>
                    </template>
                    <span v-else class="text-xs text-muted-foreground">-</span>
                </template>
                <template #cell-due_date="{ row }">
                    <Badge v-if="row.status === 'paid'">Lunas</Badge>
                    <Badge v-else :variant="dueVariant(row.due_date)">
                        {{ dueLabel(row.due_date) }}
                    </Badge>
                    <span class="block text-xs text-muted-foreground">
                        {{
                            row.status === 'paid' && row.paid_at
                                ? `Dibayar ${formatDate(row.paid_at)}`
                                : formatDate(row.due_date)
                        }}
                    </span>
                </template>
                <template #actions="{ row }">
                    <div class="flex justify-end gap-1.5">
                        <Button
                            v-if="row.status !== 'paid' && reminderUrl(row)"
                            as-child
                            size="icon-sm"
                            variant="outline"
                            title="Kirim pengingat WhatsApp"
                        >
                            <a
                                :href="reminderUrl(row) ?? undefined"
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label="Kirim pengingat WhatsApp"
                            >
                                <MessageCircle class="size-4 text-green-600" />
                            </a>
                        </Button>
                        <Button
                            v-if="mapUrl(row)"
                            as-child
                            size="icon-sm"
                            variant="outline"
                            title="Buka lokasi di peta"
                        >
                            <a
                                :href="mapUrl(row) ?? undefined"
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label="Buka lokasi di peta"
                            >
                                <MapPin class="size-4" />
                            </a>
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openDetail(row)"
                        >
                            Detail
                        </Button>
                        <Button
                            v-if="
                                can('collector.collect_cash') &&
                                row.status !== 'paid'
                            "
                            size="sm"
                            @click="openCashDialog(row)"
                        >
                            Terima Bayaran
                        </Button>
                    </div>
                </template>
                <template #empty>{{ emptyMessage }}</template>
            </DataTable>

            <DataGrid
                v-else
                :items="invoices.data"
                :row-key="(item) => item.id"
                :paginator="invoices"
                :search="filters.search"
                :loading="table.loading.value"
                search-placeholder="Cari nama, ID, HP, alamat, desa, sales…"
                @query="table.update"
                @item-click="handleRowClick"
            >
                <template #default="{ item }">
                    <div class="flex flex-col gap-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate font-medium">
                                    {{ item.client.name }}
                                    <span
                                        class="text-xs font-normal text-muted-foreground"
                                        >({{ item.client.id }})</span
                                    >
                                    <Badge
                                        v-if="
                                            firstJoinInvoiceIds.includes(
                                                item.id,
                                            )
                                        "
                                        variant="secondary"
                                        class="ml-1"
                                    >
                                        First join
                                    </Badge>
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ item.client.village || 'Tanpa desa' }}
                                    ·
                                    {{
                                        formatPeriod(
                                            item.period_month,
                                            item.period_year,
                                        )
                                    }}
                                </p>
                            </div>
                            <Badge v-if="item.status === 'paid'">Lunas</Badge>
                            <Badge v-else :variant="dueVariant(item.due_date)">
                                {{ dueLabel(item.due_date) }}
                            </Badge>
                        </div>

                        <p class="text-xl font-semibold tabular-nums">
                            {{
                                formatRupiah(
                                    item.status === 'paid'
                                        ? item.amount
                                        : remainingOf(item),
                                )
                            }}
                            <span
                                v-if="
                                    item.status !== 'paid' && paidOf(item) > 0
                                "
                                class="text-xs font-normal text-muted-foreground"
                            >
                                dari {{ formatRupiah(item.amount) }}
                            </span>
                        </p>

                        <p
                            v-if="commissionOf(item)"
                            class="text-xs"
                            :class="
                                commissionOf(item)!.amount > 0
                                    ? 'text-green-700 dark:text-green-400'
                                    : 'text-muted-foreground'
                            "
                        >
                            Komisi saya:
                            <strong class="tabular-nums"
                                >{{ commissionOf(item)!.earned ? '' : '≈ '
                                }}{{
                                    formatRupiah(commissionOf(item)!.amount)
                                }}</strong
                            >
                            ·
                            {{
                                commissionOf(item)!.earned
                                    ? 'sudah tercatat'
                                    : 'dapat bila lunas'
                            }}
                        </p>

                        <p class="text-xs text-muted-foreground">
                            Sales: {{ item.client.sales?.name ?? '-' }}
                            <template v-if="item.client.phone">
                                · {{ item.client.phone }}
                            </template>
                        </p>

                        <div class="mt-1 flex flex-wrap gap-1.5">
                            <Button
                                v-if="
                                    item.status !== 'paid' && reminderUrl(item)
                                "
                                as-child
                                size="sm"
                                variant="outline"
                            >
                                <a
                                    :href="reminderUrl(item) ?? undefined"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <MessageCircle
                                        class="size-4 text-green-600"
                                    />
                                    WA
                                </a>
                            </Button>
                            <Button
                                v-if="mapUrl(item)"
                                as-child
                                size="sm"
                                variant="outline"
                            >
                                <a
                                    :href="mapUrl(item) ?? undefined"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <MapPin class="size-4" />
                                    Peta
                                </a>
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                @click="openDetail(item)"
                            >
                                Detail
                            </Button>
                            <Button
                                v-if="
                                    can('collector.collect_cash') &&
                                    item.status !== 'paid'
                                "
                                size="sm"
                                class="ml-auto"
                                @click="openCashDialog(item)"
                            >
                                Terima Bayaran
                            </Button>
                        </div>
                    </div>
                </template>
                <template #empty>{{ emptyMessage }}</template>
            </DataGrid>
        </section>

        <InvoiceDetailDialog
            v-model:open="detailOpen"
            :invoice="detailTarget"
            @pay-cash="payFromDetail"
        />

        <PayCashDialog v-model:open="cashDialogOpen" :invoice="cashTarget" />
    </div>
</template>
