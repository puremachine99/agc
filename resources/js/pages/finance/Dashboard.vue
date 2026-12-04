<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Banknote,
    CalendarClock,
    FileText,
    HandCoins,
    Plus,
    Receipt,
    Scale,
    Users,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import ComparisonBars from '@/components/charts/ComparisonBars.vue';
import GroupedBarChart from '@/components/charts/GroupedBarChart.vue';
import ProportionBar from '@/components/charts/ProportionBar.vue';
import type { ProportionTone } from '@/components/charts/ProportionBar.vue';
import KpiCard from '@/components/data-view/KpiCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDate, formatRupiah } from '@/lib/format';
import { invoices, payments } from '@/routes/billing';
import { index as depositsIndex } from '@/routes/collector/deposits';
import { dashboard, operasional } from '@/routes/finance';
import { commissions } from '@/routes/sales';

type Totals = {
    billed: number;
    billed_count: number;
    collected: number;
    collection_rate: number | null;
    received: number;
    received_count: number;
    operational: number;
    commission: number;
    cost: number;
    net: number;
    margin: number | null;
};

type MonthRow = {
    month: number;
    label: string;
    billed: number;
    collected: number;
    received: number;
    operational: number;
    commission: number;
    cost: number;
    net: number;
};

type Breakdown = { key: string; label: string; value: number; count?: number };

const props = defineProps<{
    selectedYear: number;
    selectedMonth: number | null;
    availableYears: number[];
    period: { label: string; previous_label: string };
    totals: Totals;
    previousTotals: Totals;
    monthly: MonthRow[];
    incomeByMethod: Breakdown[];
    costBreakdown: Breakdown[];
    position: {
        receivable: number;
        receivable_count: number;
        overdue: number;
        overdue_count: number;
        held_cash: number;
        held_count: number;
        commission_payable: number;
        commission_payable_count: number;
        active_clients: number;
        mrr: number;
        arpu: number;
    };
    collectorDeposits: {
        deposited: number;
        deposited_count: number;
        available: number;
        available_count: number;
        pending: number;
        pending_count: number;
        collectors: {
            collector_id: number;
            name: string;
            available: number;
            available_count: number;
            pending: number;
            pending_count: number;
            oldest_paid_at: string | null;
            deposited: number;
            deposited_count: number;
        }[];
    };
    aging: Breakdown[];
    topArrears: {
        client_id: number;
        name: string;
        village: string | null;
        months: number;
        amount: number;
        oldest_due: string;
    }[];
    recentTransactions: {
        key: string;
        direction: 'in' | 'out';
        date: string;
        title: string;
        detail: string;
        amount: number;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Finance - Dashboard', href: dashboard() }],
    },
});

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

function visitPeriod(year: number, month: number | null) {
    router.get(dashboard().url, month ? { year, month } : { year }, {
        preserveScroll: true,
        preserveState: true,
    });
}

const monthFilter = computed({
    get: () => (props.selectedMonth ? String(props.selectedMonth) : 'all'),
    set: (value: string) =>
        visitPeriod(props.selectedYear, value === 'all' ? null : Number(value)),
});

const yearFilter = computed({
    get: () => String(props.selectedYear),
    set: (value: string) => visitPeriod(Number(value), props.selectedMonth),
});

function selectMonth(index: number) {
    const row = props.monthly[index];

    if (row) {
        visitPeriod(
            props.selectedYear,
            props.selectedMonth === row.month ? null : row.month,
        );
    }
}

function percentChange(current: number, previous: number): number | null {
    if (previous === 0) {
        return null;
    }

    return ((current - previous) / Math.abs(previous)) * 100;
}

const compareLabel = computed(() => `vs ${props.period.previous_label}`);

function formatPercent(value: number | null): string {
    return value === null
        ? '-'
        : `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
}

/** Penerimaan → biaya → laba, each line sized against what came in. */
const statement = computed(() => {
    const base = Math.max(props.totals.received, props.totals.cost, 1);

    return [
        {
            key: 'received',
            label: 'Penerimaan',
            hint: `${props.totals.received_count} pembayaran`,
            value: props.totals.received,
            sign: '+',
            bar: 'bg-[#2a78d6] dark:bg-[#3987e5]',
        },
        {
            key: 'operational',
            label: 'Biaya operasional',
            hint: 'Dicatat di Operasional',
            value: props.totals.operational,
            sign: '−',
            bar: 'bg-[#eb6834] dark:bg-[#d95926]',
        },
        {
            key: 'commission',
            label: 'Komisi sales',
            hint: 'Komisi yang timbul, dibayar maupun belum',
            value: props.totals.commission,
            sign: '−',
            bar: 'bg-[#eda100] dark:bg-[#c98500]',
        },
    ].map((line) => ({ ...line, width: (line.value / base) * 100 }));
});

const billingSplit = computed(() => [
    {
        key: 'collected',
        label: 'Sudah tertagih',
        value: props.totals.collected,
        tone: 'green' as ProportionTone,
    },
    {
        key: 'outstanding',
        label: 'Belum tertagih',
        value: Math.max(0, props.totals.billed - props.totals.collected),
        tone: 'orange' as ProportionTone,
    },
]);

const agingTones: Record<string, ProportionTone> = {
    current: 'blue',
    days_30: 'amber',
    days_60: 'orange',
    days_more: 'pink',
};

const agingItems = computed(() =>
    props.aging.map((bucket) => ({
        ...bucket,
        hint: `${bucket.count} tagihan`,
        tone: agingTones[bucket.key],
    })),
);

const methodTones: Record<string, ProportionTone> = {
    cash: 'green',
    transfer: 'blue',
    midtrans: 'pink',
};

const methodItems = computed(() =>
    props.incomeByMethod.map((method) => ({
        ...method,
        hint: `${method.count ?? 0} transaksi`,
        tone: methodTones[method.key],
    })),
);

const hasIncome = computed(() =>
    props.incomeByMethod.some((method) => method.value > 0),
);

const cashflowRows = computed(() =>
    props.monthly.map((row) => ({
        label: row.label,
        values: { received: row.received, cost: row.cost },
    })),
);

const billingRows = computed(() =>
    props.monthly.map((row) => ({
        label: row.label,
        values: { billed: row.billed, collected: row.collected },
    })),
);

const hasCashflow = computed(() =>
    props.monthly.some((row) => row.received > 0 || row.cost > 0),
);

const hasBilling = computed(() => props.monthly.some((row) => row.billed > 0));

function cashflowFooter(row: { values: Record<string, number> }): string {
    return `Laba bersih: ${formatRupiah((row.values.received ?? 0) - (row.values.cost ?? 0))}`;
}

function billingFooter(row: { values: Record<string, number> }): string {
    const billed = row.values.billed ?? 0;

    return billed > 0
        ? `Tertagih ${formatPercent(Math.round(((row.values.collected ?? 0) / billed) * 1000) / 10)}`
        : 'Belum ada tagihan';
}

function collectionRate(row: MonthRow): number | null {
    return row.billed > 0
        ? Math.round((row.collected / row.billed) * 1000) / 10
        : null;
}

const yearTotals = computed(() =>
    props.monthly.reduce(
        (sum, row) => ({
            billed: sum.billed + row.billed,
            collected: sum.collected + row.collected,
            received: sum.received + row.received,
            operational: sum.operational + row.operational,
            commission: sum.commission + row.commission,
            net: sum.net + row.net,
        }),
        {
            billed: 0,
            collected: 0,
            received: 0,
            operational: 0,
            commission: 0,
            net: 0,
        },
    ),
);

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(date));
}

function daysLate(dueDate: string): number {
    const due = new Date(dueDate);
    due.setHours(0, 0, 0, 0);

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return Math.max(
        0,
        Math.round((today.getTime() - due.getTime()) / 86_400_000),
    );
}
</script>

<template>
    <Head title="Finance - Dashboard" />

    <div class="flex flex-col gap-6 p-4">
        <!-- Header & period -->
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-xs font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Laporan Keuangan
                </p>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ period.label }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    Gabungan tagihan, pembayaran, operasional dan komisi ·
                    dibandingkan dengan {{ period.previous_label }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Select v-model="monthFilter">
                    <SelectTrigger class="w-40" aria-label="Bulan">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Setahun penuh</SelectItem>
                        <SelectItem
                            v-for="(name, index) in monthNames"
                            :key="name"
                            :value="String(index + 1)"
                        >
                            {{ name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select v-model="yearFilter">
                    <SelectTrigger class="w-28" aria-label="Tahun">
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
                <Button as-child size="sm">
                    <Link :href="operasional()">
                        <Plus class="size-4" />
                        Catat Pengeluaran
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Headline KPIs -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
                label="Omset (tagihan terbit)"
                :value="formatRupiah(totals.billed)"
                :icon="FileText"
                :delta="percentChange(totals.billed, previousTotals.billed)"
                :delta-label="compareLabel"
                :hint="`${totals.billed_count} tagihan`"
                :href="invoices()"
            />
            <KpiCard
                label="Penerimaan (uang masuk)"
                :value="formatRupiah(totals.received)"
                :icon="Wallet"
                :delta="percentChange(totals.received, previousTotals.received)"
                :delta-label="compareLabel"
                :hint="`${totals.received_count} pembayaran`"
                :href="payments()"
            />
            <KpiCard
                label="Total Biaya"
                :value="formatRupiah(totals.cost)"
                :icon="Receipt"
                :delta="percentChange(totals.cost, previousTotals.cost)"
                :delta-label="compareLabel"
                delta-inverted
                hint="Operasional + komisi"
                :href="operasional()"
            />
            <KpiCard
                label="Laba Bersih"
                :value="formatRupiah(totals.net)"
                :icon="Scale"
                :delta="percentChange(totals.net, previousTotals.net)"
                :delta-label="compareLabel"
                :hint="
                    totals.margin !== null
                        ? `Margin ${formatPercent(totals.margin)}`
                        : 'Belum ada penerimaan'
                "
            />
        </div>

        <!-- Profit & loss + billing -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
            <section
                id="laba-rugi"
                class="scroll-mt-20 rounded-xl border border-sidebar-border/70 bg-card p-5 lg:col-span-3 dark:border-sidebar-border"
            >
                <div class="mb-4 flex items-start justify-between gap-2">
                    <div>
                        <h2 class="font-medium">Laba Rugi</h2>
                        <p class="text-xs text-muted-foreground">
                            Uang masuk dikurangi semua biaya pada
                            {{ period.label }}
                        </p>
                    </div>
                    <Badge
                        v-if="totals.margin !== null"
                        variant="outline"
                        class="tabular-nums"
                    >
                        Margin {{ formatPercent(totals.margin) }}
                    </Badge>
                </div>

                <dl class="flex flex-col gap-4">
                    <div v-for="line in statement" :key="line.key">
                        <div
                            class="flex items-baseline justify-between gap-3 text-sm"
                        >
                            <dt>
                                {{ line.label }}
                                <span class="text-xs text-muted-foreground">
                                    · {{ line.hint }}
                                </span>
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ line.sign }} {{ formatRupiah(line.value) }}
                            </dd>
                        </div>
                        <div
                            class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full transition-all"
                                :class="line.bar"
                                :style="{ width: `${line.width}%` }"
                            />
                        </div>
                    </div>

                    <div
                        class="flex items-baseline justify-between gap-3 border-t border-dashed pt-4"
                    >
                        <dt class="font-medium">Laba bersih</dt>
                        <dd
                            class="text-xl font-semibold tracking-tight tabular-nums"
                            :class="{ 'text-destructive': totals.net < 0 }"
                        >
                            {{ formatRupiah(totals.net) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                class="flex flex-col rounded-xl border border-sidebar-border/70 bg-card p-5 lg:col-span-2 dark:border-sidebar-border"
            >
                <h2 class="font-medium">Tagihan {{ period.label }}</h2>
                <p class="text-xs text-muted-foreground">
                    Berapa dari tagihan periode ini yang sudah dibayar
                </p>

                <div class="my-5 flex items-baseline gap-2">
                    <span
                        class="text-4xl font-semibold tracking-tight tabular-nums"
                    >
                        {{ formatPercent(totals.collection_rate) }}
                    </span>
                    <span class="text-sm text-muted-foreground">tertagih</span>
                </div>

                <ProportionBar
                    v-if="totals.billed > 0"
                    :items="billingSplit"
                    :format-value="formatRupiah"
                />
                <p v-else class="text-sm text-muted-foreground">
                    Belum ada tagihan terbit pada periode ini.
                </p>

                <p class="mt-auto pt-4 text-xs text-muted-foreground">
                    Total {{ totals.billed_count }} tagihan senilai
                    <span class="font-medium text-foreground">{{
                        formatRupiah(totals.billed)
                    }}</span>
                </p>
            </section>
        </div>

        <!-- Position today -->
        <section id="posisi" class="scroll-mt-20">
            <div class="mb-3 flex items-baseline justify-between gap-2">
                <h2 class="font-medium">Posisi Hari Ini</h2>
                <p class="text-xs text-muted-foreground">
                    Tidak terpengaruh filter periode
                </p>
            </div>
            <div
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5"
            >
                <KpiCard
                    label="Piutang Pelanggan"
                    :value="formatRupiah(position.receivable)"
                    :icon="HandCoins"
                    :hint="`Sisa ${position.receivable_count} tagihan belum lunas`"
                    :href="invoices({ query: { status: 'unpaid' } })"
                />
                <KpiCard
                    label="Lewat Jatuh Tempo"
                    :value="formatRupiah(position.overdue)"
                    :icon="CalendarClock"
                    :hint="`${position.overdue_count} tagihan menunggak`"
                    :href="invoices({ query: { due: 'overdue' } })"
                />
                <KpiCard
                    label="Kas di Kolektor"
                    :value="formatRupiah(position.held_cash)"
                    :icon="Banknote"
                    :hint="`${position.held_count} pembayaran tunai belum disetor`"
                    :href="payments({ query: { deposit: 'held' } })"
                />
                <KpiCard
                    label="Utang Komisi Sales"
                    :value="formatRupiah(position.commission_payable)"
                    :icon="Receipt"
                    :hint="`${position.commission_payable_count} komisi belum dibayar`"
                    :href="commissions({ query: { status: 'pending' } })"
                />
                <KpiCard
                    label="Pendapatan Bulanan (MRR)"
                    :value="formatRupiah(position.mrr)"
                    :icon="Users"
                    :hint="`${position.active_clients} pelanggan aktif · ARPU ${formatRupiah(position.arpu)}`"
                />
            </div>
        </section>

        <!-- Collector deposits -->
        <section
            id="setoran"
            class="scroll-mt-20 overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
        >
            <div class="flex items-start justify-between gap-2 p-5 pb-3">
                <div>
                    <h2 class="font-medium">Setoran Kolektor</h2>
                    <p class="text-xs text-muted-foreground">
                        Disetor {{ period.label }} · uang yang masih nyangkut
                        dihitung per hari ini
                    </p>
                </div>
                <Button as-child size="sm" variant="ghost">
                    <Link :href="depositsIndex()">Kelola setoran</Link>
                </Button>
            </div>

            <div class="grid grid-cols-1 gap-3 px-5 pb-4 sm:grid-cols-3">
                <div class="rounded-lg bg-muted/40 p-3">
                    <p class="text-xs text-muted-foreground">
                        Sudah disetor {{ period.label }}
                    </p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ formatRupiah(collectorDeposits.deposited) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ collectorDeposits.deposited_count }} pembayaran
                    </p>
                </div>
                <div class="rounded-lg bg-muted/40 p-3">
                    <p class="text-xs text-muted-foreground">
                        Belum disetor (nyangkut)
                    </p>
                    <p
                        class="text-lg font-semibold tabular-nums"
                        :class="{
                            'text-destructive': collectorDeposits.available > 0,
                        }"
                    >
                        {{ formatRupiah(collectorDeposits.available) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ collectorDeposits.available_count }} pembayaran masih
                        di kolektor
                    </p>
                </div>
                <div class="rounded-lg bg-muted/40 p-3">
                    <p class="text-xs text-muted-foreground">
                        Menunggu verifikasi
                    </p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ formatRupiah(collectorDeposits.pending) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ collectorDeposits.pending_count }} pembayaran sudah
                        diajukan
                    </p>
                </div>
            </div>

            <p
                v-if="collectorDeposits.collectors.length === 0"
                class="px-5 pb-5 text-sm text-muted-foreground"
            >
                Belum ada setoran kolektor.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="border-y bg-muted/40 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-5 py-2 font-medium">Kolektor</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Belum disetor
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Menunggu verifikasi
                            </th>
                            <th class="px-5 py-2 text-right font-medium">
                                Disetor {{ period.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="row in collectorDeposits.collectors"
                            :key="row.collector_id"
                        >
                            <td class="px-5 py-2.5 font-medium">
                                <Link
                                    :href="
                                        depositsIndex({
                                            query: {
                                                collector: row.collector_id,
                                            },
                                        })
                                    "
                                    class="hover:underline"
                                >
                                    {{ row.name }}
                                </Link>
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                <span
                                    :class="{
                                        'font-medium text-destructive':
                                            row.available > 0,
                                        'text-muted-foreground':
                                            row.available === 0,
                                    }"
                                >
                                    {{ formatRupiah(row.available) }}
                                </span>
                                <span
                                    v-if="row.available_count > 0"
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.available_count }} bayar
                                    <template v-if="row.oldest_paid_at">
                                        · tertahan
                                        {{ daysLate(row.oldest_paid_at) }} hari
                                    </template>
                                </span>
                            </td>
                            <td
                                class="px-3 py-2.5 text-right tabular-nums"
                                :class="{
                                    'text-muted-foreground': row.pending === 0,
                                }"
                            >
                                {{ formatRupiah(row.pending) }}
                                <span
                                    v-if="row.pending_count > 0"
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.pending_count }} bayar
                                </span>
                            </td>
                            <td class="px-5 py-2.5 text-right tabular-nums">
                                {{ formatRupiah(row.deposited) }}
                                <span
                                    v-if="row.deposited_count > 0"
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.deposited_count }} bayar
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Trends -->
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <section
                class="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border"
            >
                <h2 class="font-medium">Arus Kas {{ selectedYear }}</h2>
                <p class="mb-4 text-xs text-muted-foreground">
                    Penerimaan vs biaya per bulan. Klik bulan untuk melihat
                    rinciannya.
                </p>
                <GroupedBarChart
                    v-if="hasCashflow"
                    :rows="cashflowRows"
                    :series="[
                        { key: 'received', label: 'Penerimaan' },
                        { key: 'cost', label: 'Biaya' },
                    ]"
                    :format-value="formatRupiah"
                    :footer="cashflowFooter"
                    :aria-label="`Penerimaan vs biaya ${selectedYear}`"
                    @select="selectMonth"
                />
                <p
                    v-else
                    class="flex h-45 items-center justify-center text-sm text-muted-foreground"
                >
                    Belum ada arus kas pada tahun ini.
                </p>
            </section>

            <section
                class="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border"
            >
                <h2 class="font-medium">
                    Tagihan vs Tertagih {{ selectedYear }}
                </h2>
                <p class="mb-4 text-xs text-muted-foreground">
                    Nilai tagihan per periode dan berapa yang sudah dibayar.
                </p>
                <GroupedBarChart
                    v-if="hasBilling"
                    :rows="billingRows"
                    :series="[
                        { key: 'billed', label: 'Tagihan terbit' },
                        { key: 'collected', label: 'Tertagih' },
                    ]"
                    :format-value="formatRupiah"
                    :footer="billingFooter"
                    :aria-label="`Tagihan vs tertagih ${selectedYear}`"
                    @select="selectMonth"
                />
                <p
                    v-else
                    class="flex h-45 items-center justify-center text-sm text-muted-foreground"
                >
                    Belum ada tagihan pada tahun ini.
                </p>
            </section>
        </div>

        <!-- Breakdowns -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <section
                id="umur-piutang"
                class="scroll-mt-20 rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border"
            >
                <h2 class="font-medium">Umur Piutang</h2>
                <p class="mb-4 text-xs text-muted-foreground">
                    Sisa tagihan belum lunas menurut keterlambatan
                </p>
                <ProportionBar
                    v-if="position.receivable > 0"
                    :items="agingItems"
                    :format-value="formatRupiah"
                />
                <p v-else class="text-sm text-muted-foreground">
                    Tidak ada piutang.
                </p>
            </section>

            <section
                class="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border"
            >
                <h2 class="font-medium">Penerimaan per Metode</h2>
                <p class="mb-4 text-xs text-muted-foreground">
                    Uang masuk {{ period.label }}
                </p>
                <ProportionBar
                    v-if="hasIncome"
                    :items="methodItems"
                    :format-value="formatRupiah"
                />
                <p v-else class="text-sm text-muted-foreground">
                    Belum ada pembayaran.
                </p>
            </section>

            <section
                class="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border"
            >
                <h2 class="font-medium">Biaya per Pos</h2>
                <p class="mb-4 text-xs text-muted-foreground">
                    Operasional dan komisi {{ period.label }}
                </p>
                <ComparisonBars
                    v-if="costBreakdown.length"
                    :items="costBreakdown"
                    :format-value="formatRupiah"
                />
                <p v-else class="text-sm text-muted-foreground">
                    Belum ada biaya tercatat.
                </p>
            </section>
        </div>

        <!-- Arrears & ledger -->
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <section
                id="tunggakan"
                class="scroll-mt-20 overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
            >
                <div class="flex items-start justify-between gap-2 p-5 pb-3">
                    <div>
                        <h2 class="font-medium">Tunggakan Terbesar</h2>
                        <p class="text-xs text-muted-foreground">
                            Pelanggan dengan sisa tagihan lewat jatuh tempo
                        </p>
                    </div>
                    <Button as-child size="sm" variant="ghost">
                        <Link :href="invoices({ query: { due: 'overdue' } })">
                            Lihat semua
                        </Link>
                    </Button>
                </div>
                <p
                    v-if="topArrears.length === 0"
                    class="px-5 pb-5 text-sm text-muted-foreground"
                >
                    Tidak ada tunggakan.
                </p>
                <table v-else class="w-full text-sm">
                    <thead
                        class="border-y bg-muted/40 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-5 py-2 font-medium">Pelanggan</th>
                            <th class="px-3 py-2 font-medium">Telat</th>
                            <th class="px-5 py-2 text-right font-medium">
                                Sisa
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="row in topArrears" :key="row.client_id">
                            <td class="px-5 py-2.5">
                                <Link
                                    :href="
                                        invoices({
                                            query: { search: row.name },
                                        })
                                    "
                                    class="font-medium hover:underline"
                                >
                                    {{ row.name }}
                                </Link>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.village ?? 'Desa belum diisi' }} ·
                                    {{ row.months }} tagihan
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-xs">
                                {{ daysLate(row.oldest_due) }} hari
                                <span class="block text-muted-foreground">
                                    sejak {{ formatDate(row.oldest_due) }}
                                </span>
                            </td>
                            <td
                                class="px-5 py-2.5 text-right font-medium tabular-nums"
                            >
                                {{ formatRupiah(row.amount) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section
                class="overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
            >
                <div class="p-5 pb-3">
                    <h2 class="font-medium">Transaksi Terakhir</h2>
                    <p class="text-xs text-muted-foreground">
                        Uang masuk dan keluar {{ period.label }}
                    </p>
                </div>
                <p
                    v-if="recentTransactions.length === 0"
                    class="px-5 pb-5 text-sm text-muted-foreground"
                >
                    Belum ada transaksi.
                </p>
                <ul v-else class="divide-y border-t">
                    <li
                        v-for="transaction in recentTransactions"
                        :key="transaction.key"
                        class="flex items-center gap-3 px-5 py-2.5"
                    >
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full"
                            :class="
                                transaction.direction === 'in'
                                    ? 'bg-[#1baf7a]/15 text-[#0e8a5f] dark:text-[#3fcf9b]'
                                    : 'bg-[#eb6834]/15 text-[#c4511f] dark:text-[#f08a5d]'
                            "
                            :aria-label="
                                transaction.direction === 'in'
                                    ? 'Uang masuk'
                                    : 'Uang keluar'
                            "
                        >
                            <ArrowDownLeft
                                v-if="transaction.direction === 'in'"
                                class="size-4"
                            />
                            <ArrowUpRight v-else class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">
                                {{ transaction.title }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ formatDateTime(transaction.date) }} ·
                                {{ transaction.detail }}
                            </p>
                        </div>
                        <span class="shrink-0 text-sm font-medium tabular-nums">
                            {{ transaction.direction === 'in' ? '+' : '−' }}
                            {{ formatRupiah(transaction.amount) }}
                        </span>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Monthly table -->
        <section
            id="rekap-bulanan"
            class="scroll-mt-20 overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
        >
            <div class="p-5 pb-3">
                <h2 class="font-medium">Rekap Bulanan {{ selectedYear }}</h2>
                <p class="text-xs text-muted-foreground">
                    Klik bulan untuk memfilter seluruh dashboard.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="border-y bg-muted/40 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-5 py-2 font-medium">Bulan</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Omset
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Tertagih
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Penerimaan
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Operasional
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Komisi
                            </th>
                            <th class="px-5 py-2 text-right font-medium">
                                Laba Bersih
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="(row, index) in monthly"
                            :key="row.month"
                            class="cursor-pointer transition-colors hover:bg-muted/40"
                            :class="{
                                'bg-primary/5 font-medium':
                                    selectedMonth === row.month,
                            }"
                            @click="selectMonth(index)"
                        >
                            <td class="px-5 py-2.5">
                                {{ monthNames[row.month - 1] }}
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ formatRupiah(row.billed) }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ formatPercent(collectionRate(row)) }}
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ formatRupiah(row.received) }}
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ formatRupiah(row.operational) }}
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ formatRupiah(row.commission) }}
                            </td>
                            <td
                                class="px-5 py-2.5 text-right font-medium tabular-nums"
                                :class="{ 'text-destructive': row.net < 0 }"
                            >
                                {{ formatRupiah(row.net) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t bg-muted/30 font-medium">
                        <tr>
                            <td class="px-5 py-3">Total {{ selectedYear }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ formatRupiah(yearTotals.billed) }}
                            </td>
                            <td
                                class="px-3 py-3 text-right text-muted-foreground tabular-nums"
                            >
                                {{
                                    formatPercent(
                                        yearTotals.billed > 0
                                            ? Math.round(
                                                  (yearTotals.collected /
                                                      yearTotals.billed) *
                                                      1000,
                                              ) / 10
                                            : null,
                                    )
                                }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ formatRupiah(yearTotals.received) }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ formatRupiah(yearTotals.operational) }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ formatRupiah(yearTotals.commission) }}
                            </td>
                            <td
                                class="px-5 py-3 text-right tabular-nums"
                                :class="{
                                    'text-destructive': yearTotals.net < 0,
                                }"
                            >
                                {{ formatRupiah(yearTotals.net) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </div>
</template>
