<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    Banknote,
    HandCoins,
    PiggyBank,
    Receipt,
    TrendingDown,
    TrendingUp,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import GroupedBarChart from '@/components/charts/GroupedBarChart.vue';
import type { FinanceOverview } from '@/components/dashboard/types';
import KpiCard from '@/components/data-view/KpiCard.vue';
import { formatRupiah } from '@/lib/format';
import { invoices } from '@/routes/billing';
import { index as depositsIndex } from '@/routes/collector/deposits';
import {
    dashboard as financeDashboard,
    operasional as financeOperasional,
} from '@/routes/finance';
import { payroll } from '@/routes/sales';

const props = defineProps<{
    finance: FinanceOverview;
}>();

function percentChange(current: number, previous: number): number | null {
    if (previous === 0) {
        return null;
    }

    return ((current - previous) / Math.abs(previous)) * 100;
}

const month = computed(() => props.finance.this_month);
const lastMonth = computed(() => props.finance.last_month);
const position = computed(() => props.finance.position);

const trendRows = computed(() =>
    props.finance.trend.map((row) => ({
        label: row.label,
        values: { received: row.received, cost: row.cost },
    })),
);

const trendTotals = computed(() =>
    props.finance.trend.reduce(
        (totals, row) => ({
            received: totals.received + row.received,
            net: totals.net + row.net,
        }),
        { received: 0, net: 0 },
    ),
);

function netFooter(row: { values: Record<string, number> }): string {
    return `Laba bersih: ${formatRupiah(row.values.received - row.values.cost)}`;
}

function heldSince(date: string | null): string {
    if (!date) {
        return 'sudah dalam setoran';
    }

    const days = Math.floor(
        (Date.now() - new Date(date).getTime()) / 86_400_000,
    );

    return days <= 0 ? 'sejak hari ini' : `tertahan ${days} hari`;
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
                label="Uang Masuk Bulan Ini"
                :value="formatRupiah(month.received)"
                :icon="Wallet"
                :hint="`${month.received_count} pembayaran`"
                :delta="percentChange(month.received, lastMonth.received)"
                :href="financeDashboard()"
            />
            <KpiCard
                label="Biaya Bulan Ini"
                :value="formatRupiah(month.cost)"
                :icon="TrendingDown"
                :hint="`Operasional ${formatRupiah(month.operational)} · komisi ${formatRupiah(month.commission)}`"
                :delta="percentChange(month.cost, lastMonth.cost)"
                delta-inverted
                :href="financeOperasional()"
            />
            <KpiCard
                label="Laba Bersih Bulan Ini"
                :value="formatRupiah(month.net)"
                :icon="TrendingUp"
                :hint="
                    month.margin !== null
                        ? `Margin ${month.margin}% dari uang masuk`
                        : 'Belum ada uang masuk'
                "
                :delta="percentChange(month.net, lastMonth.net)"
                :href="financeDashboard()"
            />
            <KpiCard
                label="Piutang Client"
                :value="formatRupiah(position.receivable)"
                :icon="Receipt"
                :hint="`${position.receivable_count} tagihan · ${formatRupiah(position.overdue)} lewat jatuh tempo`"
                :href="invoices()"
            />
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <div
                class="rounded-xl border border-sidebar-border/70 bg-card p-4 xl:col-span-2 dark:border-sidebar-border"
            >
                <div class="mb-4">
                    <h3 class="text-sm font-medium">Uang Masuk vs Biaya</h3>
                    <p class="text-xs text-muted-foreground">
                        12 bulan terakhir · masuk
                        <span class="font-medium text-foreground">{{
                            formatRupiah(trendTotals.received)
                        }}</span>
                        · laba bersih
                        <span class="font-medium text-foreground">{{
                            formatRupiah(trendTotals.net)
                        }}</span>
                        · klik batang untuk membuka Finance
                    </p>
                </div>
                <GroupedBarChart
                    :rows="trendRows"
                    :series="[
                        { key: 'received', label: 'Uang masuk' },
                        { key: 'cost', label: 'Biaya' },
                    ]"
                    :format-value="formatRupiah"
                    :footer="netFooter"
                    aria-label="Uang masuk dan biaya per bulan"
                    @select="router.visit(financeDashboard().url)"
                />
            </div>

            <div class="flex flex-col gap-4">
                <div class="grid grid-cols-2 gap-3">
                    <Link
                        :href="depositsIndex()"
                        class="rounded-xl border border-sidebar-border/70 bg-card p-3 transition-colors hover:bg-muted/50 dark:border-sidebar-border"
                    >
                        <p
                            class="flex items-center gap-1.5 text-xs text-muted-foreground"
                        >
                            <Banknote class="size-3.5" />
                            Dipegang collector
                        </p>
                        <p class="mt-1 font-semibold tabular-nums">
                            {{ formatRupiah(position.held_cash) }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ position.held_count }} pembayaran
                        </p>
                    </Link>
                    <Link
                        :href="payroll()"
                        class="rounded-xl border border-sidebar-border/70 bg-card p-3 transition-colors hover:bg-muted/50 dark:border-sidebar-border"
                    >
                        <p
                            class="flex items-center gap-1.5 text-xs text-muted-foreground"
                        >
                            <HandCoins class="size-3.5" />
                            Komisi terutang
                        </p>
                        <p class="mt-1 font-semibold tabular-nums">
                            {{ formatRupiah(position.commission_payable) }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ position.commission_payable_count }} komisi
                        </p>
                    </Link>
                    <div
                        class="col-span-2 rounded-xl border border-sidebar-border/70 bg-card p-3 dark:border-sidebar-border"
                    >
                        <p
                            class="flex items-center gap-1.5 text-xs text-muted-foreground"
                        >
                            <PiggyBank class="size-3.5" />
                            Pendapatan bulanan (MRR)
                        </p>
                        <p class="mt-1 font-semibold tabular-nums">
                            {{ formatRupiah(position.mrr) }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ position.active_clients }} client aktif ·
                            rata-rata {{ formatRupiah(position.arpu) }}/client
                        </p>
                    </div>
                </div>

                <div
                    class="flex-1 rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
                >
                    <h3
                        class="border-b border-sidebar-border/70 px-4 py-3 text-sm font-medium dark:border-sidebar-border"
                    >
                        Uang di tangan collector
                    </h3>
                    <p
                        v-if="finance.held_by_collectors.length === 0"
                        class="px-4 py-3 text-sm text-muted-foreground"
                    >
                        Semua uang sudah disetor ke kantor. 🎉
                    </p>
                    <ul
                        v-else
                        class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                    >
                        <li
                            v-for="row in finance.held_by_collectors"
                            :key="row.name"
                            class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium">
                                    {{ row.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ heldSince(row.oldest_paid_at) }}
                                    <template v-if="row.pending > 0">
                                        · {{ formatRupiah(row.pending) }}
                                        menunggu diterima
                                    </template>
                                </p>
                            </div>
                            <span class="font-medium tabular-nums">
                                {{ formatRupiah(row.amount) }}
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</template>
