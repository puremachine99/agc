<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import MonthlyTrendChart from '@/components/charts/MonthlyTrendChart.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatRupiah } from '@/lib/format';
import { index } from '@/routes/reports';

type TrendPoint = { label: string; paid: number; pending: number };

type SalesPerformance = {
    id: number;
    name: string;
    clients_count: number;
    period_total: number;
    all_time: number;
    paid: number;
    pending: number;
    revenue: number;
    setoran: number;
};

const props = defineProps<{
    salesPerformance?: SalesPerformance[];
    periodTrend?: TrendPoint[];
    revenueTrend?: TrendPoint[];
    typeBreakdown?: { first_join: number; monthly: number };
    potentialThisMonth?: number;
    selectedYear?: number;
    selectedMonth?: number | null;
    availableYears?: number[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Laporan', href: index() }],
    },
});

const monthOptions = [
    { value: '1', label: 'Januari' },
    { value: '2', label: 'Februari' },
    { value: '3', label: 'Maret' },
    { value: '4', label: 'April' },
    { value: '5', label: 'Mei' },
    { value: '6', label: 'Juni' },
    { value: '7', label: 'Juli' },
    { value: '8', label: 'Agustus' },
    { value: '9', label: 'September' },
    { value: '10', label: 'Oktober' },
    { value: '11', label: 'November' },
    { value: '12', label: 'Desember' },
];

function goTo(year: number | string, month: string | null) {
    router.get(
        index().url,
        {
            year: String(year),
            ...(month ? { month } : {}),
        },
        { preserveScroll: true, preserveState: true },
    );
}

function onYearChange(value: string) {
    goTo(value, props.selectedMonth ? String(props.selectedMonth) : null);
}

function onMonthChange(value: string) {
    goTo(
        props.selectedYear ?? new Date().getFullYear(),
        value === 'all' ? null : value,
    );
}

const periodLabel = () => {
    if (!props.selectedYear) {
        return '';
    }

    if (!props.selectedMonth) {
        return `Tahun ${props.selectedYear}`;
    }

    const month = monthOptions.find(
        (m) => Number(m.value) === props.selectedMonth,
    );

    return `${month?.label ?? ''} ${props.selectedYear}`;
};

const columns = [
    { key: 'name', label: 'Nama Sales', sortable: true },
    { key: 'clients_count', label: 'Jumlah Client', sortable: true },
    {
        key: 'period_total',
        label: 'Komisi Periode Ini',
        sortable: true,
        sortValue: (row: SalesPerformance) => row.period_total,
    },
    {
        key: 'all_time',
        label: 'Total Komisi',
        sortable: true,
        sortValue: (row: SalesPerformance) => row.all_time,
    },
    {
        key: 'paid',
        label: 'Sudah Dibayar',
        sortable: true,
        sortValue: (row: SalesPerformance) => row.paid,
    },
    {
        key: 'pending',
        label: 'Menunggu',
        sortable: true,
        sortValue: (row: SalesPerformance) => row.pending,
    },
    {
        key: 'revenue',
        label: 'Revenue',
        sortable: true,
        sortValue: (row: SalesPerformance) => row.revenue,
    },
    {
        key: 'setoran',
        label: 'Setoran',
        sortable: true,
        sortValue: (row: SalesPerformance) => row.setoran,
    },
];

const hasTrendActivity = (points: TrendPoint[]) =>
    points.some((point) => point.paid + point.pending > 0);
</script>

<template>
    <Head title="Laporan" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Laporan Performa Sales</h1>
                <p class="text-sm text-muted-foreground">
                    Pantau performa dan komisi seluruh sales — siapa yang aktif
                    closing, berapa komisinya, dan berapa yang masih menunggu
                    dibayar.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <Select
                    :model-value="String(selectedYear)"
                    @update:model-value="(v) => onYearChange(v as string)"
                >
                    <SelectTrigger class="w-28">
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

                <Select
                    :model-value="selectedMonth ? String(selectedMonth) : 'all'"
                    @update:model-value="(v) => onMonthChange(v as string)"
                >
                    <SelectTrigger class="w-36">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all"
                            >Semua Bulan (setahun)</SelectItem
                        >
                        <SelectItem
                            v-for="month in monthOptions"
                            :key="month.value"
                            :value="month.value"
                        >
                            {{ month.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatTile
                label="Sales Aktif"
                :value="salesPerformance?.length ?? 0"
            />
            <StatTile
                :label="`Komisi Semua Sales — ${periodLabel()}`"
                :value="
                    formatRupiah(
                        salesPerformance?.reduce(
                            (sum, s) => sum + s.period_total,
                            0,
                        ) ?? 0,
                    )
                "
            />
            <StatTile
                label="Potensi Bulan Ini"
                :value="formatRupiah(potentialThisMonth ?? 0)"
                hint="Perkiraan jika semua tagihan bulan ini lunas (bulan berjalan sekarang, bukan periode yang difilter)"
            />
            <StatTile
                label="Menunggu Dibayar"
                :value="
                    formatRupiah(
                        salesPerformance?.reduce(
                            (sum, s) => sum + s.pending,
                            0,
                        ) ?? 0,
                    )
                "
                hint="Total tunggakan komisi sepanjang waktu, bukan cuma periode yang difilter"
            />
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div
                class="rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <h2 class="mb-4 text-sm font-medium">
                    Tren Komisi Semua Sales — {{ periodLabel() }}
                    <span class="font-normal text-muted-foreground">
                        ({{ selectedMonth ? 'harian' : 'bulanan' }})
                    </span>
                </h2>
                <MonthlyTrendChart
                    v-if="periodTrend && hasTrendActivity(periodTrend)"
                    :data="periodTrend"
                    :format-value="formatRupiah"
                />
                <p
                    v-else
                    class="flex h-45 items-center justify-center text-center text-sm text-muted-foreground"
                >
                    Belum ada komisi pada periode ini.
                </p>
            </div>

            <div
                class="rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <h2 class="mb-4 text-sm font-medium">
                    Tren Revenue — {{ periodLabel() }}
                    <span class="font-normal text-muted-foreground">
                        ({{ selectedMonth ? 'harian' : 'bulanan' }})
                    </span>
                </h2>
                <MonthlyTrendChart
                    v-if="revenueTrend && hasTrendActivity(revenueTrend)"
                    :data="revenueTrend"
                    :format-value="formatRupiah"
                    paid-label="Revenue"
                    :show-pending="false"
                />
                <p
                    v-else
                    class="flex h-45 items-center justify-center text-center text-sm text-muted-foreground"
                >
                    Belum ada revenue pada periode ini.
                </p>
            </div>
        </div>

        <div>
            <h2 class="mb-3 text-sm font-medium">
                Performa per Sales — {{ periodLabel() }}
            </h2>

            <p
                v-if="!salesPerformance || salesPerformance.length === 0"
                class="rounded-lg border border-dashed border-sidebar-border/70 p-8 text-center text-sm text-muted-foreground dark:border-sidebar-border"
            >
                Belum ada sales aktif.
            </p>

            <DataTable
                v-else
                :columns="columns"
                :rows="salesPerformance"
                :row-key="(row) => row.id"
            >
                <template #cell-period_total="{ row }">
                    {{ formatRupiah(row.period_total) }}
                </template>
                <template #cell-all_time="{ row }">
                    {{ formatRupiah(row.all_time) }}
                </template>
                <template #cell-paid="{ row }">
                    {{ formatRupiah(row.paid) }}
                </template>
                <template #cell-pending="{ row }">
                    {{ formatRupiah(row.pending) }}
                </template>
                <template #cell-revenue="{ row }">
                    {{ formatRupiah(row.revenue) }}
                </template>
                <template #cell-setoran="{ row }">
                    {{ formatRupiah(row.setoran) }}
                </template>
            </DataTable>
        </div>
    </div>
</template>
