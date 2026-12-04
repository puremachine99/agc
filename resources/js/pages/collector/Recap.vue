<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlarmClock,
    Banknote,
    ChevronDown,
    ClipboardList,
    HandCoins,
    History,
    Landmark,
    ReceiptText,
    Wallet,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import StackedBarChart from '@/components/charts/StackedBarChart.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import KpiCard from '@/components/data-view/KpiCard.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useViewMode } from '@/composables/useViewMode';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';
import { index as collectorIndex, recap } from '@/routes/collector';
import { index as depositsIndex } from '@/routes/collector/deposits';

type HeldPayment = {
    id: number;
    client: string;
    village: string | null;
    period_month: number | null;
    period_year: number | null;
    amount: number;
    paid_at: string;
    reference: string | null;
};

type UndepositedRow = {
    collector_id: number;
    collector_name: string;
    count: number;
    total: number;
    oldest_paid_at: string | null;
    payments: HeldPayment[];
};

type RecapRow = {
    collector_id: number | null;
    collector_name: string;
    invoices_count: number;
    invoices_total: number;
    paid_count: number;
    paid_total: number;
    /** Money received towards the month's bills, partial payments included. */
    collected_total: number;
    unpaid_count: number;
    unpaid_total: number;
    rate: number | null;
    cash_count: number;
    cash_total: number;
    cash_deposited: number;
    /** Cash in their hands now, whatever month it was taken in. */
    held_total: number;
};

type DailyPoint = {
    label: string;
    date: string;
    deposited: number;
    held: number;
};

type Deposit = {
    key: string;
    collector_name: string;
    received_by: string;
    deposited_at: string;
    count: number;
    total: number;
};

const props = defineProps<{
    selectedYear: number;
    selectedMonth: number;
    selectedCollector: number | null;
    availableYears: number[];
    seesAllLists: boolean;
    collectorOptions: { id: number; name: string }[];
    rows: RecapRow[];
    daily: DailyPoint[];
    undeposited: UndepositedRow[];
    deposits: Deposit[];
    canReceiveDeposits: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Rekap & Setoran', href: recap() }],
    },
});

const viewMode = useViewMode('collector-recap');

const monthNames = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

const ALL = 'all';

const periodLabel = computed(
    () => `${monthNames[props.selectedMonth - 1]} ${props.selectedYear}`,
);

const periodKey = computed(
    () =>
        `${props.selectedYear}-${String(props.selectedMonth).padStart(2, '0')}`,
);

function goTo(changes: {
    year?: number;
    month?: number;
    collector?: number | null;
}) {
    const year = changes.year ?? props.selectedYear;
    const month = changes.month ?? props.selectedMonth;
    const collector =
        'collector' in changes ? changes.collector : props.selectedCollector;

    router.get(
        recap().url,
        {
            year: String(year),
            month: String(month),
            ...(collector ? { collector: String(collector) } : {}),
        },
        { preserveScroll: true, preserveState: true },
    );
}

const yearModel = computed({
    get: () => String(props.selectedYear),
    set: (value: string) => goTo({ year: Number(value) }),
});

const monthModel = computed({
    get: () => String(props.selectedMonth),
    set: (value: string) => goTo({ month: Number(value) }),
});

const collectorModel = computed({
    get: () =>
        props.selectedCollector === null
            ? ALL
            : String(props.selectedCollector),
    set: (value: string) =>
        goTo({ collector: value === ALL ? null : Number(value) }),
});

/* ---------- Totals ---------- */

const totals = computed(() =>
    props.rows.reduce(
        (sum, row) => ({
            invoices_count: sum.invoices_count + row.invoices_count,
            invoices_total: sum.invoices_total + row.invoices_total,
            paid_count: sum.paid_count + row.paid_count,
            collected_total: sum.collected_total + row.collected_total,
            unpaid_count: sum.unpaid_count + row.unpaid_count,
            unpaid_total: sum.unpaid_total + row.unpaid_total,
            cash_count: sum.cash_count + row.cash_count,
            cash_total: sum.cash_total + row.cash_total,
            cash_deposited: sum.cash_deposited + row.cash_deposited,
        }),
        {
            invoices_count: 0,
            invoices_total: 0,
            paid_count: 0,
            collected_total: 0,
            unpaid_count: 0,
            unpaid_total: 0,
            cash_count: 0,
            cash_total: 0,
            cash_deposited: 0,
        },
    ),
);

const totalRate = computed(() =>
    totals.value.invoices_total > 0
        ? Math.round(
              (totals.value.collected_total / totals.value.invoices_total) *
                  1000,
          ) / 10
        : null,
);

const undepositedTotal = computed(() =>
    props.undeposited.reduce((sum, row) => sum + row.total, 0),
);

const undepositedCount = computed(() =>
    props.undeposited.reduce((sum, row) => sum + row.count, 0),
);

function formatPercent(value: number | null): string {
    return value === null
        ? '-'
        : `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
}

function rateTone(rate: number | null): string {
    if (rate === null) {
        return 'bg-muted-foreground/30';
    }

    if (rate >= 80) {
        return 'bg-[#1baf7a] dark:bg-[#199e70]';
    }

    return rate >= 50
        ? 'bg-[#eda100] dark:bg-[#c98500]'
        : 'bg-[#eb6834] dark:bg-[#d95926]';
}

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}

function daysSince(date: string): number {
    return Math.max(
        0,
        Math.floor((Date.now() - new Date(date).getTime()) / 86_400_000),
    );
}

/* ---------- Daily cash ---------- */

const dailyRows = computed(() =>
    props.daily.map((point) => ({
        label: point.label,
        values: { deposited: point.deposited, held: point.held },
    })),
);

const hasDailyCash = computed(() =>
    props.daily.some((point) => point.deposited + point.held > 0),
);

const busiestDay = computed(() =>
    props.daily.reduce<DailyPoint | null>(
        (best, point) =>
            point.deposited + point.held >
            (best ? best.deposited + best.held : 0)
                ? point
                : best,
        null,
    ),
);

/* ---------- Collector table ---------- */

/** The collector's bills of this month on the Tagih Pelanggan page. */
function billsHref(row: RecapRow) {
    return collectorIndex({
        query: {
            view: 'any',
            period: periodKey.value,
            ...(props.seesAllLists && row.collector_id
                ? { collector: row.collector_id }
                : {}),
        },
    });
}

const columns = [
    { key: 'collector_name', label: 'Kolektor', sortable: true },
    {
        key: 'invoices_total',
        label: 'Tagihan',
        sortable: true,
        sortValue: (row: RecapRow) => row.invoices_total,
    },
    {
        key: 'rate',
        label: 'Tertagih',
        sortable: true,
        sortValue: (row: RecapRow) => row.rate ?? -1,
    },
    {
        key: 'unpaid_total',
        label: 'Belum Lunas',
        sortable: true,
        sortValue: (row: RecapRow) => row.unpaid_total,
    },
    {
        key: 'cash_total',
        label: 'Tunai Diterima',
        sortable: true,
        sortValue: (row: RecapRow) => row.cash_total,
    },
    {
        key: 'held_total',
        label: 'Belum Disetor',
        sortable: true,
        sortValue: (row: RecapRow) => row.held_total,
    },
];

/* ---------- Undeposited cash ---------- */

const expandedCollector = ref<number | null>(null);

function toggleExpanded(collectorId: number) {
    expandedCollector.value =
        expandedCollector.value === collectorId ? null : collectorId;
}

function scrollTo(id: string) {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
}
</script>

<template>
    <Head title="Rekap & Setoran" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Rekap &amp; Setoran</h1>
                <p class="text-sm text-muted-foreground">
                    Hasil penagihan {{ periodLabel }} per kolektor, uang tunai
                    yang diterima, dan setorannya ke kantor. Pembayaran data
                    lama (Input Riwayat) tidak dihitung sebagai tunai kolektor.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Button as-child size="sm" variant="outline">
                    <Link :href="collectorIndex()">
                        <ClipboardList class="size-4" />
                        Tagih Pelanggan
                    </Link>
                </Button>
                <ViewModeToggle v-model="viewMode" />
            </div>
        </div>

        <!-- Filters -->
        <div class="flex flex-wrap items-center gap-2">
            <Select v-model="monthModel">
                <SelectTrigger class="w-full sm:w-40" aria-label="Bulan">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="(name, position) in monthNames"
                        :key="name"
                        :value="String(position + 1)"
                    >
                        {{ name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <Select v-model="yearModel">
                <SelectTrigger class="w-full sm:w-28" aria-label="Tahun">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="year in availableYears"
                        :key="year"
                        :value="String(year)"
                    >
                        {{ year }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <Select v-if="seesAllLists" v-model="collectorModel">
                <SelectTrigger class="w-full sm:w-48" aria-label="Kolektor">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">Semua kolektor</SelectItem>
                    <SelectItem
                        v-for="collector in collectorOptions"
                        :key="collector.id"
                        :value="String(collector.id)"
                    >
                        {{ collector.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <!-- KPIs -->
        <div
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6"
        >
            <KpiCard
                label="Tagihan Periode Ini"
                :value="formatRupiah(totals.invoices_total)"
                :icon="ReceiptText"
                :hint="`${totals.invoices_count} tagihan · ${totals.paid_count} lunas`"
            />
            <KpiCard
                label="Sudah Tertagih"
                :value="formatRupiah(totals.collected_total)"
                :icon="HandCoins"
                :hint="`Tingkat tagih ${formatPercent(totalRate)}, termasuk cicilan`"
            />
            <KpiCard
                label="Belum Lunas"
                :value="formatRupiah(totals.unpaid_total)"
                :icon="AlarmClock"
                :hint="`${totals.unpaid_count} tagihan, sisa setelah cicilan`"
            />
            <KpiCard
                label="Tunai Diterima"
                :value="formatRupiah(totals.cash_total)"
                :icon="Banknote"
                :hint="`${totals.cash_count} pembayaran tunai di ${periodLabel}`"
            />
            <KpiCard
                label="Sudah Disetor"
                :value="formatRupiah(totals.cash_deposited)"
                :icon="Landmark"
                :hint="`Dari tunai ${periodLabel} yang sudah sampai kantor`"
            />
            <button
                type="button"
                class="text-left focus-visible:outline-none"
                @click="scrollTo('belum-disetor')"
            >
                <KpiCard
                    label="Belum Disetor"
                    :value="formatRupiah(undepositedTotal)"
                    :icon="Wallet"
                    :hint="`${undepositedCount} pembayaran, semua periode · lihat rincian`"
                />
            </button>
        </div>

        <!-- Daily cash -->
        <section
            class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
        >
            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-sm font-medium">
                        Tunai Diterima per Hari · {{ periodLabel }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Uang tunai yang diterima kolektor tiap hari, dan berapa
                        yang sudah disetor ke kantor.
                    </p>
                </div>
                <p
                    v-if="busiestDay && hasDailyCash"
                    class="text-xs text-muted-foreground"
                >
                    Hari tersibuk:
                    <span class="font-medium text-foreground">
                        {{ formatDate(busiestDay.date) }} ·
                        {{
                            formatRupiah(busiestDay.deposited + busiestDay.held)
                        }}
                    </span>
                </p>
            </div>
            <StackedBarChart
                v-if="hasDailyCash"
                :rows="dailyRows"
                :series="[
                    { key: 'deposited', label: 'Sudah disetor' },
                    { key: 'held', label: 'Belum disetor' },
                ]"
                :format-value="formatRupiah"
                :height="180"
                :aria-label="`Tunai diterima per hari ${periodLabel}`"
            />
            <p
                v-else
                class="flex h-32 items-center justify-center text-sm text-muted-foreground"
            >
                Belum ada uang tunai yang diterima pada {{ periodLabel }}.
            </p>
        </section>

        <!-- Per collector -->
        <section class="flex flex-col gap-3" aria-label="Rekap per kolektor">
            <h2 class="font-medium">Rekap per Kolektor</h2>

            <DataTable
                v-if="viewMode === 'table'"
                :columns="columns"
                :rows="rows"
                :row-key="(row) => row.collector_id ?? 0"
                search-placeholder="Cari kolektor…"
            >
                <template #cell-collector_name="{ row }">
                    <span class="font-medium">{{ row.collector_name }}</span>
                </template>
                <template #cell-invoices_total="{ row }">
                    {{ formatRupiah(row.invoices_total) }}
                    <span class="block text-xs text-muted-foreground">
                        {{ row.invoices_count }} tagihan
                    </span>
                </template>
                <template #cell-rate="{ row }">
                    <div class="flex min-w-32 flex-col gap-1">
                        <span class="flex justify-between gap-2 text-xs">
                            <span class="tabular-nums">
                                {{ formatRupiah(row.collected_total) }}
                            </span>
                            <span class="font-medium tabular-nums">
                                {{ formatPercent(row.rate) }}
                            </span>
                        </span>
                        <span
                            class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <span
                                class="block h-full rounded-full"
                                :class="rateTone(row.rate)"
                                :style="{ width: `${row.rate ?? 0}%` }"
                            />
                        </span>
                    </div>
                </template>
                <template #cell-unpaid_total="{ row }">
                    {{ formatRupiah(row.unpaid_total) }}
                    <span class="block text-xs text-muted-foreground">
                        {{ row.unpaid_count }} tagihan
                    </span>
                </template>
                <template #cell-cash_total="{ row }">
                    {{ formatRupiah(row.cash_total) }}
                    <span class="block text-xs text-muted-foreground">
                        {{ row.cash_count }}x · disetor
                        {{ formatRupiah(row.cash_deposited) }}
                    </span>
                </template>
                <template #cell-held_total="{ row }">
                    <Badge
                        v-if="row.held_total > 0"
                        variant="outline"
                        class="border-amber-500/50 bg-amber-500/10 text-amber-700 tabular-nums dark:text-amber-300"
                    >
                        {{ formatRupiah(row.held_total) }}
                    </Badge>
                    <span v-else class="text-xs text-muted-foreground">
                        Lunas setor
                    </span>
                </template>
                <template #actions="{ row }">
                    <Button as-child size="sm" variant="outline">
                        <Link :href="billsHref(row)">Lihat Tagihan</Link>
                    </Button>
                </template>
                <template #empty>
                    Belum ada tagihan atau setoran pada {{ periodLabel }}.
                </template>
            </DataTable>

            <DataGrid
                v-else
                :items="rows"
                :row-key="(item) => item.collector_id ?? 0"
                search-placeholder="Cari kolektor…"
            >
                <template #default="{ item }">
                    <div class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-medium">{{ item.collector_name }}</p>
                            <span class="text-sm font-semibold tabular-nums">
                                {{ formatPercent(item.rate) }}
                            </span>
                        </div>
                        <span
                            class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <span
                                class="block h-full rounded-full"
                                :class="rateTone(item.rate)"
                                :style="{ width: `${item.rate ?? 0}%` }"
                            />
                        </span>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                            <dt class="text-muted-foreground">Tagihan</dt>
                            <dd class="tabular-nums">
                                {{ formatRupiah(item.invoices_total) }} ({{
                                    item.invoices_count
                                }})
                            </dd>
                            <dt class="text-muted-foreground">Tertagih</dt>
                            <dd class="tabular-nums">
                                {{ formatRupiah(item.collected_total) }}
                            </dd>
                            <dt class="text-muted-foreground">Belum lunas</dt>
                            <dd class="tabular-nums">
                                {{ formatRupiah(item.unpaid_total) }} ({{
                                    item.unpaid_count
                                }})
                            </dd>
                            <dt class="text-muted-foreground">
                                Tunai diterima
                            </dt>
                            <dd class="tabular-nums">
                                {{ formatRupiah(item.cash_total) }}
                            </dd>
                            <dt class="text-muted-foreground">Belum disetor</dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatRupiah(item.held_total) }}
                            </dd>
                        </dl>
                        <Button as-child size="sm" variant="outline">
                            <Link :href="billsHref(item)">Lihat Tagihan</Link>
                        </Button>
                    </div>
                </template>
                <template #empty>
                    Belum ada tagihan atau setoran pada {{ periodLabel }}.
                </template>
            </DataGrid>
        </section>

        <!-- Undeposited cash -->
        <section
            id="belum-disetor"
            class="scroll-mt-20 rounded-xl border border-amber-500/40 bg-amber-500/5 p-4"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 class="flex items-center gap-1.5 text-sm font-semibold">
                        <Wallet class="size-4" />
                        Uang Belum Disetor
                    </h2>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Uang yang sudah diterima kolektor (tunai atau transfer
                        client ke rekening kolektor) tapi belum diterima kantor,
                        termasuk setoran yang masih menunggu verifikasi (semua
                        periode). Buka rincian untuk mencocokkan per pembayaran.
                        <template v-if="canReceiveDeposits">
                            Verifikasi bukti transfer atau terima tunai di
                            halaman <strong>Setoran</strong>.
                        </template>
                    </p>
                </div>
                <span class="text-lg font-semibold tabular-nums">
                    {{ formatRupiah(undepositedTotal) }}
                </span>
            </div>

            <ul
                v-if="undeposited.length > 0"
                class="mt-3 flex flex-col gap-2 text-sm"
            >
                <li
                    v-for="row in undeposited"
                    :key="row.collector_id"
                    class="rounded-lg border border-sidebar-border/70 bg-background dark:border-sidebar-border"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 p-3"
                    >
                        <button
                            type="button"
                            class="flex min-w-0 items-center gap-2 text-left"
                            :aria-expanded="
                                expandedCollector === row.collector_id
                            "
                            @click="toggleExpanded(row.collector_id)"
                        >
                            <ChevronDown
                                class="size-4 shrink-0 text-muted-foreground transition-transform"
                                :class="{
                                    'rotate-180':
                                        expandedCollector === row.collector_id,
                                }"
                            />
                            <span>
                                <span class="block font-medium">
                                    {{ row.collector_name }}
                                </span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.count }} pembayaran
                                    <template v-if="row.oldest_paid_at">
                                        · tertua
                                        {{ formatDate(row.oldest_paid_at) }}
                                        <span
                                            v-if="
                                                daysSince(row.oldest_paid_at) >
                                                3
                                            "
                                            class="font-medium text-destructive"
                                        >
                                            ({{ daysSince(row.oldest_paid_at) }}
                                            hari)
                                        </span>
                                    </template>
                                </span>
                            </span>
                        </button>
                        <div class="flex items-center gap-2">
                            <span class="font-semibold tabular-nums">
                                {{ formatRupiah(row.total) }}
                            </span>
                            <Button
                                v-if="canReceiveDeposits"
                                as-child
                                size="sm"
                            >
                                <Link
                                    :href="
                                        depositsIndex({
                                            query: {
                                                collector: row.collector_id,
                                            },
                                        })
                                    "
                                >
                                    Kelola Setoran
                                </Link>
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="expandedCollector === row.collector_id"
                        class="overflow-x-auto border-t border-sidebar-border/70 dark:border-sidebar-border"
                    >
                        <table class="w-full text-xs">
                            <thead class="bg-muted/40 text-left">
                                <tr>
                                    <th class="px-3 py-2 font-medium">
                                        Diterima
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Pelanggan
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Periode
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Catatan
                                    </th>
                                    <th
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Jumlah
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="payment in row.payments"
                                    :key="payment.id"
                                    class="border-t border-sidebar-border/70 dark:border-sidebar-border"
                                >
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ formatDateTime(payment.paid_at) }}
                                    </td>
                                    <td class="px-3 py-2">
                                        {{ payment.client }}
                                        <span
                                            v-if="payment.village"
                                            class="text-muted-foreground"
                                        >
                                            · {{ payment.village }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{
                                            payment.period_month &&
                                            payment.period_year
                                                ? formatPeriod(
                                                      payment.period_month,
                                                      payment.period_year,
                                                  )
                                                : '-'
                                        }}
                                    </td>
                                    <td class="px-3 py-2 text-muted-foreground">
                                        {{ payment.reference ?? '-' }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right font-medium tabular-nums"
                                    >
                                        {{ formatRupiah(payment.amount) }}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot class="border-t bg-muted/30 font-medium">
                                <tr>
                                    <td class="px-3 py-2" colspan="4">
                                        Total {{ row.count }} pembayaran
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right tabular-nums"
                                    >
                                        {{ formatRupiah(row.total) }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </li>
            </ul>
            <p v-else class="mt-3 text-sm text-muted-foreground">
                Semua uang tunai sudah disetor.
            </p>
        </section>

        <!-- Deposit history -->
        <section
            class="overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
        >
            <div class="p-4 pb-3">
                <h2 class="flex items-center gap-1.5 text-sm font-medium">
                    <History class="size-4 text-muted-foreground" />
                    Riwayat Setoran · {{ periodLabel }}
                </h2>
                <p class="text-xs text-muted-foreground">
                    Setiap penyerahan uang tunai ke kantor: kapan, dari siapa,
                    dan siapa yang menerima.
                </p>
            </div>
            <p
                v-if="deposits.length === 0"
                class="px-4 pb-4 text-sm text-muted-foreground"
            >
                Belum ada setoran yang diterima pada {{ periodLabel }}.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="border-y bg-muted/40 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2 font-medium">Waktu</th>
                            <th class="px-3 py-2 font-medium">Kolektor</th>
                            <th class="px-3 py-2 font-medium">Diterima oleh</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Jumlah
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="deposit in deposits" :key="deposit.key">
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                {{ formatDateTime(deposit.deposited_at) }}
                            </td>
                            <td class="px-3 py-2.5 font-medium">
                                {{ deposit.collector_name }}
                            </td>
                            <td class="px-3 py-2.5">
                                {{ deposit.received_by }}
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                <span class="font-medium">{{
                                    formatRupiah(deposit.total)
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ deposit.count }} pembayaran
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
