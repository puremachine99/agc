<script setup lang="ts">
import { Head, router, useHttp } from '@inertiajs/vue3';
import {
    AlarmClock,
    CircleCheck,
    Pencil,
    Trash2,
    FilePlus2,
    HandCoins,
    ReceiptText,
    TriangleAlert,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import InvoiceController from '@/actions/App/Http/Controllers/Billing/InvoiceController';
import BulkEditInvoicesDialog from '@/components/billing/BulkEditInvoicesDialog.vue';
import BulkMarkPaidDialog from '@/components/billing/BulkMarkPaidDialog.vue';
import ChangePackageDialog from '@/components/billing/ChangePackageDialog.vue';
import EditInvoiceDialog from '@/components/billing/EditInvoiceDialog.vue';
import type { EditableInvoice } from '@/components/billing/EditInvoiceDialog.vue';
import GenerateInvoicesDialog from '@/components/billing/GenerateInvoicesDialog.vue';
import type { GenerationInfo } from '@/components/billing/GenerateInvoicesDialog.vue';
import InvoiceDetailDialog from '@/components/billing/InvoiceDetailDialog.vue';
import PayCashDialog from '@/components/billing/PayCashDialog.vue';
import ComparisonBars from '@/components/charts/ComparisonBars.vue';
import ProportionBar from '@/components/charts/ProportionBar.vue';
import type { ProportionTone } from '@/components/charts/ProportionBar.vue';
import StackedBarChart from '@/components/charts/StackedBarChart.vue';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import KpiCard from '@/components/data-view/KpiCard.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { confirmAction } from '@/composables/useConfirm';
import { useInvoiceClientHistory } from '@/composables/useInvoiceClientHistory';
import type { WithClientHistory } from '@/composables/useInvoiceClientHistory';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import { useViewMode } from '@/composables/useViewMode';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';
import { invoices as invoicesIndex } from '@/routes/billing';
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
    /** Sum of the invoice's payments (a decimal string on MySQL). */
    paid_amount: number | string | null;
    client: {
        id: number;
        name: string;
        phone: string | null;
        address: string | null;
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

type PackageOption = {
    id: number;
    name: string;
    price: number;
};

type DueState = 'overdue' | 'upcoming';

type InvoiceMonitor = {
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
    statuses: { status: InvoiceStatus; count: number; amount: number }[];
    aging: { key: string; label: string; count: number; amount: number }[];
    topDebtors: {
        client_id: number;
        name: string;
        months: number;
        amount: number;
        oldest_due: string | null;
    }[];
    collectors: {
        id: number | null;
        name: string;
        count: number;
        billed: number;
        paid: number;
        outstanding: number;
        rate: number | null;
    }[];
};

type InvoiceFilters = {
    search: string | null;
    status: InvoiceStatus | null;
    due: DueState | null;
    /** "YYYY-MM" */
    period: string | null;
    sales_id: number | null;
    /** A collector's user id, or "unassigned". */
    collector: string | null;
    sort: string;
    direction: SortDirection;
    per_page: number;
};

const props = defineProps<{
    invoices: Paginated<Invoice>;
    filters: InvoiceFilters;
    stats: {
        count: number;
        total: number;
        unpaid_total: number;
        paid_total: number;
    };
    /** What next month should bill: every active client at their package price. */
    nextMonth: {
        year: number;
        month: number;
        client_count: number;
        total: number;
        prepaid_total: number;
    };
    /** "Buat Tagihan" preview; null when the user can't generate invoices. */
    generation: GenerationInfo | null;
    monitor: InvoiceMonitor;
    filterOptions: {
        periods: { year: number; month: number }[];
        sales: { id: number; name: string }[];
        collectors: { id: number; name: string }[];
    };
    packageOptions: PackageOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Invoice', href: invoicesIndex() }],
    },
});

const viewMode = useViewMode('invoices');
const http = useHttp();

const table = useServerTable({
    url: invoicesIndex().url,
    filters: props.filters,
    page: props.invoices.current_page,
    defaults: { sort: 'period', direction: 'desc', per_page: 25 },
    only: ['invoices', 'filters', 'stats', 'monitor'],
});

const statusLabel: Record<InvoiceStatus, string> = {
    unpaid: 'Belum Bayar',
    pending: 'Menunggu',
    paid: 'Lunas',
    failed: 'Gagal',
};

const statusVariant: Record<
    InvoiceStatus,
    'default' | 'secondary' | 'destructive'
> = {
    unpaid: 'destructive',
    pending: 'secondary',
    paid: 'default',
    failed: 'destructive',
};

/** Sorting, searching and paging all happen on the server. */
const columns = [
    { key: 'select', label: '' },
    { key: 'client', label: 'Client', sortable: true },
    { key: 'joined_at', label: 'Tgl Join' },
    { key: 'sales', label: 'Sales', sortable: true },
    { key: 'period', label: 'Periode', sortable: true },
    { key: 'amount', label: 'Jumlah', sortable: true },
    { key: 'remaining', label: 'Sisa' },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'due_date', label: 'Jatuh Tempo', sortable: true },
    { key: 'collector', label: 'Kolektor', sortable: true },
];

const periodOptions = computed(() =>
    props.filterOptions.periods.map(({ year, month }) => ({
        value: `${year}-${String(month).padStart(2, '0')}`,
        label: formatPeriod(month, year),
    })),
);

/**
 * A filter dropdown bound to the server query: "all" clears the filter,
 * any other choice reloads the table from page 1.
 */
function filterModel(
    key: 'status' | 'due' | 'period' | 'sales_id' | 'collector',
) {
    return computed({
        get: () =>
            table.query[key] === null ? 'all' : String(table.query[key]),
        set: (value: string) => {
            const cleared = value === 'all';

            table.update({
                [key]: cleared
                    ? null
                    : key === 'sales_id'
                      ? Number(value)
                      : value,
            });
        },
    });
}

const statusFilter = filterModel('status');
const dueFilter = filterModel('due');
const periodFilter = filterModel('period');
const salesFilter = filterModel('sales_id');
const collectorFilter = filterModel('collector');

const isFiltering = computed(
    () =>
        table.query.status !== null ||
        table.query.due !== null ||
        table.query.period !== null ||
        table.query.sales_id !== null ||
        table.query.collector !== null ||
        !!table.query.search,
);

function resetFilters() {
    table.update({
        search: null,
        status: null,
        due: null,
        period: null,
        sales_id: null,
        collector: null,
    });
}

/** Clicking a chart item sets that filter; clicking it again clears it. */
function toggleFilter(
    key: 'status' | 'due' | 'period' | 'collector',
    value: string,
) {
    table.update({ [key]: table.query[key] === value ? null : value });
}

/** Plain-language description of the active filters, for the panel header. */
const filterSummary = computed(() => {
    const parts: string[] = [];

    if (table.query.period) {
        parts.push(
            periodOptions.value.find((p) => p.value === table.query.period)
                ?.label ?? table.query.period,
        );
    }

    if (table.query.status) {
        parts.push(statusLabel[table.query.status as InvoiceStatus]);
    }

    if (table.query.due) {
        parts.push(dueLabel[table.query.due as DueState]);
    }

    if (table.query.sales_id) {
        const sales = props.filterOptions.sales.find(
            (s) => s.id === table.query.sales_id,
        );
        parts.push(`Sales ${sales?.name ?? ''}`.trim());
    }

    if (table.query.collector === 'unassigned') {
        parts.push('Tanpa kolektor');
    } else if (table.query.collector) {
        const collector = props.filterOptions.collectors.find(
            (c) => String(c.id) === table.query.collector,
        );
        parts.push(`Kolektor ${collector?.name ?? ''}`.trim());
    }

    if (table.query.search) {
        parts.push(`"${table.query.search}"`);
    }

    return parts.length ? parts.join(' · ') : 'Semua invoice, semua periode';
});

const dueLabel: Record<DueState, string> = {
    overdue: 'Lewat jatuh tempo',
    upcoming: 'Belum jatuh tempo',
};

function paidOf(invoice: Invoice): number {
    return Number(invoice.paid_amount ?? 0);
}

function remainingOf(invoice: Invoice): number {
    return invoice.status === 'paid'
        ? 0
        : Math.max(0, invoice.amount - paidOf(invoice));
}

/** Whole days past the due date for an open invoice, else 0. */
function daysLate(invoice: Invoice): number {
    if (invoice.status === 'paid') {
        return 0;
    }

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const due = new Date(invoice.due_date);
    due.setHours(0, 0, 0, 0);

    return Math.max(
        0,
        Math.round((today.getTime() - due.getTime()) / 86400000),
    );
}

/* ---------- Monitoring panel ---------- */

const summary = computed(() => props.monitor.summary);

const thisMonthRate = computed(() =>
    props.stats.total > 0
        ? Math.round((props.stats.paid_total / props.stats.total) * 100)
        : null,
);

const overdueHref = computed(() => {
    const query: Record<string, string | number> = { due: 'overdue' };

    for (const key of ['search', 'period', 'sales_id', 'collector'] as const) {
        const value = table.query[key];

        if (value !== null && value !== '') {
            query[key] = value;
        }
    }

    return invoicesIndex({ query });
});

const trendRows = computed(() =>
    props.monitor.trend.map((point) => ({
        label: point.label,
        values: { paid: point.paid, outstanding: point.outstanding },
    })),
);

const activeTrendIndex = computed(() => {
    const index = props.monitor.trend.findIndex(
        (point) => point.period === table.query.period,
    );

    return index === -1 ? null : index;
});

const trendRate = computed(() => {
    const billed = props.monitor.trend.reduce((sum, p) => sum + p.billed, 0);
    const paid = props.monitor.trend.reduce((sum, p) => sum + p.paid, 0);

    return billed > 0 ? Math.round((paid / billed) * 100) : null;
});

function selectTrendPeriod(index: number) {
    const point = props.monitor.trend[index];

    if (point) {
        toggleFilter('period', point.period);
    }
}

const statusTone: Record<InvoiceStatus, ProportionTone> = {
    paid: 'green',
    unpaid: 'orange',
    pending: 'amber',
    failed: 'pink',
};

const statusItems = computed(() =>
    props.monitor.statuses
        .filter(
            (row) =>
                row.count > 0 ||
                row.status === 'paid' ||
                row.status === 'unpaid',
        )
        .map((row) => ({
            key: row.status,
            label: statusLabel[row.status],
            value: row.amount,
            hint: `${row.count} invoice`,
            tone: statusTone[row.status],
        })),
);

// Severity ramp: the later the money, the hotter the colour.
const agingColor: Record<string, string> = {
    current: 'bg-[#2a78d6] dark:bg-[#3987e5]',
    d30: 'bg-[#eda100] dark:bg-[#c98500]',
    d60: 'bg-[#eb6834] dark:bg-[#d95926]',
    d90: 'bg-[#d03b3b] dark:bg-[#e05252]',
    older: 'bg-[#8f1f1f] dark:bg-[#f07878]',
};

const agingItems = computed(() =>
    props.monitor.aging.map((bucket) => ({
        label: bucket.label,
        value: bucket.amount,
        hint: `${bucket.count} invoice`,
        colorClass: agingColor[bucket.key],
    })),
);

const lateShare = computed(() => {
    const total = props.monitor.aging.reduce((sum, b) => sum + b.amount, 0);
    const late = props.monitor.aging
        .filter((b) => b.key !== 'current')
        .reduce((sum, b) => sum + b.amount, 0);

    return total > 0 ? Math.round((late / total) * 100) : null;
});

function searchClient(name: string) {
    table.update({ search: name, status: null, due: null });
}

function filterCollector(id: number | null) {
    toggleFilter('collector', id === null ? 'unassigned' : String(id));
}

function rateTone(rate: number | null): string {
    if (rate === null) {
        return 'bg-muted-foreground/40';
    }

    if (rate >= 80) {
        return 'bg-[#1baf7a] dark:bg-[#199e70]';
    }

    return rate >= 50
        ? 'bg-[#eda100] dark:bg-[#c98500]'
        : 'bg-[#eb6834] dark:bg-[#d95926]';
}

function formatPercent(value: number | null): string {
    return value === null
        ? '–'
        : `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
}

const currentMonthLabel = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
}).format(new Date());

const visibleRows = ref<Invoice[]>(props.invoices.data);

const selectedIds = ref<Set<number>>(new Set());

/** A new page or filter result starts with nothing selected. */
watch(
    () => props.invoices.data,
    () => {
        selectedIds.value = new Set();
    },
);

function toggleSelect(id: number, checked: boolean) {
    if (checked) {
        selectedIds.value.add(id);
    } else {
        selectedIds.value.delete(id);
    }

    selectedIds.value = new Set(selectedIds.value);
}

const allSelected = computed(
    () =>
        visibleRows.value.length > 0 &&
        visibleRows.value.every((invoice) => selectedIds.value.has(invoice.id)),
);

function toggleSelectAll(checked: boolean) {
    const visibleIds = visibleRows.value.map((invoice) => invoice.id);

    if (checked) {
        selectedIds.value = new Set([...selectedIds.value, ...visibleIds]);
    } else {
        const remaining = new Set(selectedIds.value);
        visibleIds.forEach((id) => remaining.delete(id));
        selectedIds.value = remaining;
    }
}

const lastClickedId = ref<number | null>(null);

function isInteractiveTarget(event: MouseEvent): boolean {
    const target = event.target as HTMLElement | null;

    return !!target?.closest('button, a, input, [role="checkbox"]');
}

function selectRange(fromId: number, toId: number) {
    const ids = visibleRows.value.map((invoice) => invoice.id);
    const fromIndex = ids.indexOf(fromId);
    const toIndex = ids.indexOf(toId);

    if (fromIndex === -1 || toIndex === -1) {
        toggleSelect(toId, true);

        return;
    }

    const [start, end] =
        fromIndex < toIndex ? [fromIndex, toIndex] : [toIndex, fromIndex];
    const rangeIds = ids.slice(start, end + 1);

    selectedIds.value = new Set([...selectedIds.value, ...rangeIds]);
}

function handleRowClick(invoice: Invoice, event: MouseEvent) {
    if (isInteractiveTarget(event)) {
        return;
    }

    if (event.shiftKey && lastClickedId.value !== null) {
        selectRange(lastClickedId.value, invoice.id);
    } else {
        toggleSelect(invoice.id, !selectedIds.value.has(invoice.id));
    }

    lastClickedId.value = invoice.id;
}

const detailOpen = ref(false);
const detailTarget = ref<WithClientHistory<Invoice> | null>(null);
const { withClientHistory } = useInvoiceClientHistory();

async function openDetailDialog(invoice: Invoice) {
    const detailed = await withClientHistory(invoice);

    if (detailed) {
        detailTarget.value = detailed;
        detailOpen.value = true;
    }
}

const cashDialogOpen = ref(false);
const cashTarget = ref<WithClientHistory<Invoice> | null>(null);

function showCashDialog(invoice: WithClientHistory<Invoice>) {
    cashTarget.value = invoice;
    cashDialogOpen.value = true;
}

function handlePayCashFromDetail() {
    if (!detailTarget.value) {
        return;
    }

    const invoice = detailTarget.value;
    detailOpen.value = false;
    showCashDialog(invoice);
}

const payingId = ref<number | null>(null);

async function payViaMidtrans(invoice: Invoice) {
    payingId.value = invoice.id;

    try {
        const result = (await http.submit(
            InvoiceController.pay(invoice.id),
        )) as {
            redirect_url: string;
        };

        window.open(result.redirect_url, '_blank');
    } finally {
        payingId.value = null;
    }
}

async function handlePayGatewayFromDetail() {
    if (!detailTarget.value) {
        return;
    }

    await payViaMidtrans(detailTarget.value);
}

const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

const { can } = usePermissions();

/**
 * Any invoice can be edited or deleted except one waiting on a live online
 * payment; the server refuses the rest of the unsafe cases with a reason.
 */
function canEditInvoice(invoice: Invoice): boolean {
    return can('invoices.update') && invoice.status !== 'pending';
}

function canDeleteInvoice(invoice: Invoice): boolean {
    return can('invoices.delete') && invoice.status !== 'pending';
}

const editOpen = ref(false);
const editTarget = ref<EditableInvoice | null>(null);

function openEditDialog(invoice: Invoice) {
    editTarget.value = {
        id: invoice.id,
        amount: invoice.amount,
        due_date: invoice.due_date,
        period_month: invoice.period_month,
        period_year: invoice.period_year,
        paid: paidOf(invoice),
        status: invoice.status,
        client: { name: invoice.client.name },
    };
    detailOpen.value = false;
    editOpen.value = true;
}

function handleEditFromDetail() {
    if (detailTarget.value) {
        openEditDialog(detailTarget.value);
    }
}

function handleDeleteFromDetail() {
    if (detailTarget.value) {
        deleteInvoice(detailTarget.value);
    }
}

async function deleteInvoice(invoice: Invoice) {
    if (
        !invoice ||
        !(await confirmAction({
            title: `Hapus invoice ${invoice.client.name} periode ${formatPeriod(invoice.period_month, invoice.period_year)}?`,
            description:
                paidOf(invoice) > 0
                    ? `Pembayaran ${formatRupiah(paidOf(invoice))} dan komisi sales yang belum dibayar dari invoice ini ikut terhapus. Tidak bisa dikembalikan.`
                    : 'Invoice yang dihapus tidak bisa dikembalikan.',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    withConfirmedPassword(() =>
        router.delete(InvoiceController.destroy.url(invoice.id), {
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    (Object.values(errors)[0] as string | undefined) ??
                        'Invoice gagal dihapus.',
                ),
            onSuccess: () => {
                detailOpen.value = false;
                selectedIds.value.delete(invoice.id);
            },
        }),
    );
}

/** The selected rows of this page (selection never spans pages). */
const selectedInvoices = computed(() =>
    props.invoices.data.filter((invoice) => selectedIds.value.has(invoice.id)),
);

const selectedTotal = computed(() =>
    selectedInvoices.value.reduce((sum, invoice) => sum + invoice.amount, 0),
);

function clearSelection() {
    selectedIds.value = new Set();
}

const bulkEditOpen = ref(false);

const bulkPaidCount = computed(
    () =>
        selectedInvoices.value.filter((invoice) => invoice.status === 'paid')
            .length,
);

const bulkPartlyPaidCount = computed(
    () =>
        selectedInvoices.value.filter(
            (invoice) => invoice.status !== 'paid' && paidOf(invoice) > 0,
        ).length,
);

/** Selected invoices that can still be paid off from here. */
const payableSelected = computed(() =>
    selectedInvoices.value.filter(
        (invoice) =>
            invoice.status !== 'paid' &&
            invoice.status !== 'pending' &&
            invoice.amount > 0 &&
            remainingOf(invoice) > 0,
    ),
);

const payableOwed = computed(() =>
    payableSelected.value.reduce(
        (sum, invoice) => sum + remainingOf(invoice),
        0,
    ),
);

const markPaidOpen = ref(false);

const bulkDeleting = ref(false);

async function deleteSelected() {
    const targets = selectedInvoices.value;

    if (targets.length === 0) {
        return;
    }

    const paidMoney = targets.reduce(
        (sum, invoice) => sum + paidOf(invoice),
        0,
    );

    if (
        !(await confirmAction({
            title: `Hapus ${targets.length} invoice?`,
            description:
                (paidMoney > 0
                    ? `Pembayaran ${formatRupiah(paidMoney)} dan komisi sales yang belum dibayar dari invoice ini ikut terhapus. `
                    : '') +
                'Invoice yang menunggu Midtrans, tunainya sudah disetor, atau komisinya sudah dibayar akan dilewati. Tidak bisa dikembalikan.',
            confirmLabel: `Hapus ${targets.length} Invoice`,
            destructive: true,
        }))
    ) {
        return;
    }

    withConfirmedPassword(() => {
        bulkDeleting.value = true;

        router.delete(InvoiceController.bulkDestroy.url(), {
            data: { invoice_ids: targets.map((invoice) => invoice.id) },
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    (Object.values(errors)[0] as string | undefined) ??
                        'Invoice gagal dihapus.',
                ),
            onSuccess: clearSelection,
            onFinish: () => (bulkDeleting.value = false),
        });
    });
}

const generateDialogOpen = ref(false);

const changePackageOpen = ref(false);
const changePackageTarget = ref<{ id: number; package_id: number } | null>(
    null,
);

function handleChangePackageFromDetail() {
    if (!detailTarget.value) {
        return;
    }

    changePackageTarget.value = {
        id: detailTarget.value.client.id,
        package_id: detailTarget.value.client.package?.id ?? 0,
    };
    detailOpen.value = false;
    changePackageOpen.value = true;
}
</script>

<template>
    <Head title="Invoice" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Invoice</h1>
                <p class="text-sm text-muted-foreground">
                    Pantau tagihan, uang masuk, dan tunggakan. Semua angka dan
                    grafik di bawah mengikuti filter; klik grafik untuk
                    menyaring tabel.
                </p>
            </div>

            <div class="flex items-center gap-3">
                <Button
                    v-if="generation"
                    size="sm"
                    @click="generateDialogOpen = true"
                >
                    <FilePlus2 class="size-4" />
                    Buat Tagihan
                    <Badge
                        v-if="generation.current_missing"
                        variant="secondary"
                        class="ml-0.5"
                    >
                        {{ generation.current_missing }}
                    </Badge>
                </Button>
                <ViewModeToggle v-model="viewMode" />
            </div>
        </div>

        <div
            class="flex flex-col gap-2 rounded-xl border border-sidebar-border/70 bg-card px-4 py-3 sm:flex-row sm:items-center sm:gap-6 dark:border-sidebar-border"
        >
            <p class="shrink-0 text-sm font-medium">
                Bulan ini
                <span class="font-normal text-muted-foreground">
                    · {{ currentMonthLabel }}
                </span>
            </p>
            <div class="flex flex-1 flex-col gap-1.5">
                <div
                    class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground"
                >
                    <span>
                        Ditagih
                        <span class="font-medium text-foreground tabular-nums">
                            {{ formatRupiah(stats.total) }}
                        </span>
                        ({{ stats.count }} invoice)
                    </span>
                    <span>
                        Lunas
                        <span class="font-medium text-foreground tabular-nums">
                            {{ formatRupiah(stats.paid_total) }}
                        </span>
                    </span>
                    <span>
                        Belum lunas
                        <span class="font-medium text-foreground tabular-nums">
                            {{ formatRupiah(stats.unpaid_total) }}
                        </span>
                    </span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full bg-[#1baf7a] dark:bg-[#199e70]"
                        :style="{ width: `${thisMonthRate ?? 0}%` }"
                    />
                </div>
            </div>
            <p class="shrink-0 text-sm font-semibold tabular-nums">
                {{ thisMonthRate === null ? '–' : `${thisMonthRate}% lunas` }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Select v-model="periodFilter">
                <SelectTrigger class="w-44">
                    <SelectValue placeholder="Periode" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Periode</SelectItem>
                    <SelectItem
                        v-for="period in periodOptions"
                        :key="period.value"
                        :value="period.value"
                    >
                        {{ period.label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="statusFilter">
                <SelectTrigger class="w-40">
                    <SelectValue placeholder="Status" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Status</SelectItem>
                    <SelectItem
                        v-for="(label, status) in statusLabel"
                        :key="status"
                        :value="status"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="dueFilter">
                <SelectTrigger class="w-48">
                    <SelectValue placeholder="Jatuh Tempo" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Jatuh Tempo</SelectItem>
                    <SelectItem
                        v-for="(label, due) in dueLabel"
                        :key="due"
                        :value="due"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="salesFilter">
                <SelectTrigger class="w-44">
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

            <Select v-model="collectorFilter">
                <SelectTrigger class="w-44">
                    <SelectValue placeholder="Kolektor" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Kolektor</SelectItem>
                    <SelectItem value="unassigned">Belum Ditugaskan</SelectItem>
                    <SelectItem
                        v-for="collector in filterOptions.collectors"
                        :key="collector.id"
                        :value="String(collector.id)"
                    >
                        {{ collector.name }}
                    </SelectItem>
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
            aria-label="Ringkasan invoice"
        >
            <p class="-mb-1 text-xs text-muted-foreground">
                Ringkasan untuk:
                <span class="font-medium text-foreground">{{
                    filterSummary
                }}</span>
            </p>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <KpiCard
                    label="Total Tagihan"
                    :value="formatRupiah(summary.billed)"
                    :icon="ReceiptText"
                    :hint="`${summary.count} invoice · ${summary.paid_count} lunas`"
                />
                <KpiCard
                    label="Uang Masuk"
                    :value="formatRupiah(summary.paid)"
                    :icon="HandCoins"
                    :hint="`Tingkat tagih ${formatPercent(summary.collection_rate)}, termasuk bayar sebagian`"
                />
                <KpiCard
                    label="Sisa Piutang"
                    :value="formatRupiah(summary.outstanding)"
                    :icon="AlarmClock"
                    :hint="`${summary.count - summary.paid_count} invoice belum lunas`"
                />
                <KpiCard
                    label="Lewat Jatuh Tempo"
                    :value="formatRupiah(summary.overdue_amount)"
                    :icon="TriangleAlert"
                    :hint="`${summary.overdue_count} invoice · klik untuk lihat`"
                    :href="overdueHref"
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
                                Tren Penagihan 12 Periode
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Tinggi batang = total tagihan. Klik batang untuk
                                menyaring periode itu.
                            </p>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Tingkat tagih 12 periode:
                            <span class="font-medium text-foreground">
                                {{ trendRate === null ? '–' : `${trendRate}%` }}
                            </span>
                        </p>
                    </div>
                    <StackedBarChart
                        :rows="trendRows"
                        :series="[
                            { key: 'paid', label: 'Uang masuk' },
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
                    <h2 class="text-sm font-medium">Status Invoice</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Nominal per status. Klik untuk menyaring.
                    </p>
                    <ProportionBar
                        v-if="
                            summary.count > 0 ||
                            statusItems.some((i) => i.value > 0)
                        "
                        :items="statusItems"
                        :format-value="formatRupiah"
                        :active-key="table.query.status"
                        selectable
                        @select="(key) => toggleFilter('status', key)"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Belum ada invoice.
                    </p>

                    <div
                        class="mt-4 border-t border-sidebar-border/70 pt-3 dark:border-sidebar-border"
                    >
                        <div class="flex items-baseline justify-between gap-2">
                            <p class="text-xs text-muted-foreground">
                                Potensi bulan depan ·
                                {{
                                    formatPeriod(
                                        nextMonth.month,
                                        nextMonth.year,
                                    )
                                }}
                            </p>
                            <p class="text-sm font-semibold tabular-nums">
                                {{ formatRupiah(nextMonth.total) }}
                            </p>
                        </div>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ nextMonth.client_count }} client aktif × harga
                            paket<template v-if="nextMonth.prepaid_total > 0"
                                >, sudah dibayar di muka
                                <span class="font-medium text-foreground">{{
                                    formatRupiah(nextMonth.prepaid_total)
                                }}</span></template
                            >
                        </p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <div class="mb-3 flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-medium">Umur Piutang</h2>
                            <p class="text-xs text-muted-foreground">
                                Sisa tagihan menurut lama telatnya.
                            </p>
                        </div>
                        <span
                            v-if="lateShare !== null"
                            class="text-xs text-muted-foreground"
                        >
                            <span class="font-medium text-foreground">
                                {{ lateShare }}%
                            </span>
                            sudah telat
                        </span>
                    </div>
                    <ComparisonBars
                        v-if="agingItems.some((item) => item.value > 0)"
                        :items="agingItems"
                        :format-value="formatRupiah"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Tidak ada piutang.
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
                            v-for="(debtor, index) in monitor.topDebtors"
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
                                    {{ index + 1 }}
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
                        Tidak ada tunggakan.
                    </p>
                </div>

                <div
                    class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">Kinerja Kolektor</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Uang masuk dibanding tagihan, terendah di atas.
                    </p>
                    <ul
                        v-if="monitor.collectors.length"
                        class="flex flex-col gap-1 text-sm"
                    >
                        <li
                            v-for="collector in monitor.collectors"
                            :key="collector.id ?? 'unassigned'"
                        >
                            <button
                                type="button"
                                class="flex w-full flex-col gap-1.5 rounded-md px-1.5 py-1.5 text-left transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="{
                                    'bg-muted':
                                        table.query.collector ===
                                        (collector.id === null
                                            ? 'unassigned'
                                            : String(collector.id)),
                                }"
                                @click="filterCollector(collector.id)"
                            >
                                <span
                                    class="flex w-full items-center justify-between gap-2"
                                >
                                    <span
                                        class="truncate font-medium"
                                        :class="{
                                            'text-muted-foreground italic':
                                                collector.id === null,
                                        }"
                                    >
                                        {{ collector.name }}
                                    </span>
                                    <span
                                        class="shrink-0 text-xs font-semibold tabular-nums"
                                    >
                                        {{ formatPercent(collector.rate) }}
                                    </span>
                                </span>
                                <span
                                    class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                                >
                                    <span
                                        class="block h-full rounded-full"
                                        :class="rateTone(collector.rate)"
                                        :style="{
                                            width: `${collector.rate ?? 0}%`,
                                        }"
                                    />
                                </span>
                                <span
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ formatRupiah(collector.paid) }} dari
                                    {{ formatRupiah(collector.billed) }} · sisa
                                    {{ formatRupiah(collector.outstanding) }}
                                </span>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        Belum ada data.
                    </p>
                </div>
            </div>
        </section>

        <!-- Bulk action bar: stays at the top while scrolling the list. -->
        <div
            v-if="selectedIds.size > 0"
            class="sticky top-2 z-20 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-primary/40 bg-background px-4 py-2.5 shadow-md"
        >
            <div class="flex items-center gap-3 text-sm">
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-7"
                    aria-label="Batalkan pilihan"
                    @click="clearSelection"
                >
                    <X class="size-4" />
                </Button>
                <span>
                    <strong>{{ selectedIds.size }}</strong> invoice dipilih ·
                    <strong class="tabular-nums">{{
                        formatRupiah(selectedTotal)
                    }}</strong>
                </span>
            </div>
            <div class="flex items-center gap-2">
                <Button
                    v-if="can('invoices.mark_paid')"
                    size="sm"
                    :disabled="payableSelected.length === 0"
                    :title="
                        payableSelected.length === 0
                            ? 'Semua invoice terpilih sudah lunas, Rp0, atau menunggu Midtrans'
                            : undefined
                    "
                    @click="markPaidOpen = true"
                >
                    <CircleCheck class="size-4" />
                    Tandai Lunas
                    <span
                        v-if="payableSelected.length !== selectedIds.size"
                        class="tabular-nums"
                        >({{ payableSelected.length }})</span
                    >
                </Button>
                <Button
                    v-if="can('invoices.update')"
                    size="sm"
                    variant="outline"
                    @click="bulkEditOpen = true"
                >
                    <Pencil class="size-4" />
                    Ubah
                </Button>
                <Button
                    v-if="can('invoices.delete')"
                    size="sm"
                    variant="destructive"
                    :disabled="bulkDeleting"
                    @click="deleteSelected"
                >
                    <Trash2 class="size-4" />
                    Hapus
                </Button>
            </div>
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
            search-placeholder="Cari client, telepon, sales..."
            @query="table.update"
            @row-click="handleRowClick"
            @visible-rows="(rows) => (visibleRows = rows)"
        >
            <template #header-select>
                <Checkbox
                    :model-value="allSelected"
                    @update:model-value="(v) => toggleSelectAll(v === true)"
                />
            </template>
            <template #cell-select="{ row }">
                <Checkbox
                    :model-value="selectedIds.has(row.id)"
                    @update:model-value="
                        (v) => toggleSelect(row.id, v === true)
                    "
                />
            </template>
            <template #cell-client="{ row }">
                {{ row.client.name }}
                <span class="text-xs text-muted-foreground">
                    ({{ row.client.id }})
                </span>
            </template>
            <template #cell-joined_at="{ row }">
                <span class="whitespace-nowrap">
                    {{
                        row.client.joined_at
                            ? formatDate(row.client.joined_at)
                            : '-'
                    }}
                </span>
            </template>
            <template #cell-sales="{ row }">
                {{ row.client.sales?.name ?? '-' }}
            </template>
            <template #cell-period="{ row }">
                {{ formatPeriod(row.period_month, row.period_year) }}
            </template>
            <template #cell-amount="{ row }">
                <span class="tabular-nums">{{ formatRupiah(row.amount) }}</span>
            </template>
            <template #cell-remaining="{ row }">
                <span
                    v-if="remainingOf(row) > 0"
                    class="tabular-nums"
                    :class="{ 'font-medium': paidOf(row) > 0 }"
                >
                    {{ formatRupiah(remainingOf(row)) }}
                </span>
                <span v-else class="text-muted-foreground">-</span>
                <span
                    v-if="row.status !== 'paid' && paidOf(row) > 0"
                    class="block text-xs text-muted-foreground"
                >
                    sudah bayar {{ formatRupiah(paidOf(row)) }}
                </span>
            </template>
            <template #cell-status="{ row }">
                <Badge :variant="statusVariant[row.status]">
                    {{ statusLabel[row.status] }}
                </Badge>
                <span
                    v-if="daysLate(row) > 0"
                    class="mt-0.5 block text-xs text-[#d03b3b] dark:text-[#f07878]"
                >
                    telat {{ daysLate(row) }} hari
                </span>
            </template>
            <template #cell-due_date="{ row }">
                {{ formatDate(row.due_date) }}
            </template>
            <template #cell-collector="{ row }">
                {{ row.client.collector_list?.collector?.name ?? '-' }}
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="openDetailDialog(row)"
                    >
                        Detail
                    </Button>
                    <Button
                        v-if="canEditInvoice(row)"
                        size="icon-sm"
                        variant="outline"
                        title="Edit invoice"
                        aria-label="Edit invoice"
                        @click="openEditDialog(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="canDeleteInvoice(row)"
                        size="icon-sm"
                        variant="outline"
                        class="text-destructive hover:text-destructive"
                        title="Hapus invoice"
                        aria-label="Hapus invoice"
                        @click="deleteInvoice(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid
            v-else
            :items="invoices.data"
            :row-key="(item) => item.id"
            :paginator="invoices"
            :search="filters.search"
            :loading="table.loading.value"
            search-placeholder="Cari client, telepon, sales..."
            @query="table.update"
            @item-click="handleRowClick"
            @visible-items="(items) => (visibleRows = items)"
        >
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div class="flex items-start gap-2">
                            <Checkbox
                                :model-value="selectedIds.has(item.id)"
                                @update:model-value="
                                    (v) => toggleSelect(item.id, v === true)
                                "
                            />
                            <div>
                                <p class="font-medium">
                                    {{ item.client.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        formatPeriod(
                                            item.period_month,
                                            item.period_year,
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                        <Badge :variant="statusVariant[item.status]">
                            {{ statusLabel[item.status] }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Sales: {{ item.client.sales?.name ?? '-' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Join:
                        {{
                            item.client.joined_at
                                ? formatDate(item.client.joined_at)
                                : '-'
                        }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Jumlah: {{ formatRupiah(item.amount) }}
                        <template v-if="remainingOf(item) > 0">
                            · sisa {{ formatRupiah(remainingOf(item)) }}
                        </template>
                    </p>
                    <p
                        v-if="daysLate(item) > 0"
                        class="text-xs text-[#d03b3b] dark:text-[#f07878]"
                    >
                        Telat {{ daysLate(item) }} hari
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Jatuh tempo: {{ formatDate(item.due_date) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Kolektor:
                        {{ item.client.collector_list?.collector?.name ?? '-' }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openDetailDialog(item)"
                        >
                            Detail
                        </Button>
                        <Button
                            v-if="canEditInvoice(item)"
                            size="sm"
                            variant="outline"
                            @click="openEditDialog(item)"
                        >
                            <Pencil class="size-4" /> Edit
                        </Button>
                        <Button
                            v-if="canDeleteInvoice(item)"
                            size="sm"
                            variant="outline"
                            class="text-destructive hover:text-destructive"
                            @click="deleteInvoice(item)"
                        >
                            <Trash2 class="size-4" /> Hapus
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>

        <InvoiceDetailDialog
            v-model:open="detailOpen"
            :invoice="detailTarget"
            :show-gateway-action="true"
            :gateway-loading="payingId === detailTarget?.id"
            :allow-package-change="true"
            :allow-delete="true"
            :allow-edit="!!detailTarget && canEditInvoice(detailTarget)"
            @edit="handleEditFromDetail"
            @delete="handleDeleteFromDetail"
            @pay-cash="handlePayCashFromDetail"
            @pay-gateway="handlePayGatewayFromDetail"
            @change-package="handleChangePackageFromDetail"
        />

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />

        <PayCashDialog v-model:open="cashDialogOpen" :invoice="cashTarget" />

        <EditInvoiceDialog v-model:open="editOpen" :invoice="editTarget" />
        <BulkMarkPaidDialog
            v-model:open="markPaidOpen"
            :invoice-ids="payableSelected.map((invoice) => invoice.id)"
            :owed-total="payableOwed"
            :skipped-count="selectedIds.size - payableSelected.length"
            @done="clearSelection"
        />
        <BulkEditInvoicesDialog
            v-model:open="bulkEditOpen"
            :invoice-ids="[...selectedIds]"
            :paid-count="bulkPaidCount"
            :partly-paid-count="bulkPartlyPaidCount"
            @done="clearSelection"
        />

        <GenerateInvoicesDialog
            v-if="generation"
            v-model:open="generateDialogOpen"
            :generation="generation"
        />

        <ChangePackageDialog
            v-model:open="changePackageOpen"
            :client="changePackageTarget"
            :package-options="packageOptions"
        />
    </div>
</template>
