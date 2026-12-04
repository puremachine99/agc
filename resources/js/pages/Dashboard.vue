<script setup lang="ts">
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Bell,
    CalendarDays,
    CheckCircle2,
    ClipboardList,
    HandCoins,
    MessageCircleWarning,
    Network,
    Plus,
    Receipt,
    RefreshCw,
    TrendingUp,
    UserPlus,
    Users,
    UsersRound,
    Wallet,
    Wrench,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import MonthlyTrendChart from '@/components/charts/MonthlyTrendChart.vue';
import AttentionQueue from '@/components/dashboard/AttentionQueue.vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import FinanceOverview from '@/components/dashboard/FinanceOverview.vue';
import NetworkOverview from '@/components/dashboard/NetworkOverview.vue';
import PeopleOverview from '@/components/dashboard/PeopleOverview.vue';
import ScheduleCalendar from '@/components/dashboard/ScheduleCalendar.vue';
import type {
    AttentionItem,
    FinanceOverview as FinanceOverviewData,
    NetworkOverview as NetworkOverviewData,
    PeopleOverview as PeopleOverviewData,
    Schedule,
} from '@/components/dashboard/types';
import KpiCard from '@/components/data-view/KpiCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatRupiah } from '@/lib/format';
import { dashboard } from '@/routes';
import { invoices } from '@/routes/billing';
import { index as clientsIndex } from '@/routes/clients';
import { index as collectorIndex } from '@/routes/collector';
import { index as complaintsIndex } from '@/routes/complaints';
import {
    dashboard as financeDashboard,
    operasional as financeOperasional,
} from '@/routes/finance';
import { commissions } from '@/routes/sales';
import { index as salesClientsIndex } from '@/routes/sales/clients';
import { index as workOrdersIndex } from '@/routes/teknisi/work-orders';

type TrendPoint = { label: string; paid: number; pending: number };

type AdminSummary = {
    active_clients: number;
    new_clients_this_month: number;
    new_clients_last_month: number;
    invoices: {
        count: number;
        paid_count: number;
        paid_total: number;
        unpaid_count: number;
        unpaid_total: number;
    };
    overdue_count: number;
    income_this_month: number;
    income_last_month: number;
    income_trend: TrendPoint[];
    open_complaints: number;
    active_work_orders: number;
    overdue_invoices: {
        id: number;
        amount: number;
        due_date: string;
        period_month: number;
        period_year: number;
        client: { id: number; name: string };
    }[];
    latest_complaints: {
        id: number;
        subject: string;
        status: 'open' | 'in_progress' | 'closed';
        created_at: string;
        client: { id: number; name: string };
    }[];
};

type SalesSummary = {
    clients_count: number;
    active_clients: number;
    revenue: number;
    commission: number;
    setoran: number;
};

type TeknisiSummary = {
    pending: number;
    in_progress: number;
    completed_this_month: number;
    upcoming: {
        id: number;
        type: 'maintenance' | 'psb' | 'jaringan';
        status: 'pending' | 'in_progress';
        scheduled_at: string | null;
        client: { id: number; name: string } | null;
    }[];
};

type CollectorSummary = {
    due_count: number;
    due_total: number;
    cash_this_month: number;
    due_list: {
        id: number;
        amount: number;
        due_date: string;
        client: { id: number; name: string; phone: string | null };
    }[];
};

const props = defineProps<{
    finance: FinanceOverviewData | null;
    people: PeopleOverviewData | null;
    schedule: Schedule | null;
    attention: AttentionItem[];
    network: NetworkOverviewData | null;
    admin: AdminSummary | null;
    sales: SalesSummary | null;
    teknisi: TeknisiSummary | null;
    collector: CollectorSummary | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const page = usePage();
const userName = computed(() => page.props.auth.user.name);

const lastUpdated = ref(new Date());
const isRefreshing = ref(false);

usePoll(60_000, {
    onSuccess: () => {
        lastUpdated.value = new Date();
    },
});

function refresh() {
    isRefreshing.value = true;
    router.reload({
        onSuccess: () => {
            lastUpdated.value = new Date();
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

const greeting = computed(() => {
    const hour = lastUpdated.value.getHours();

    if (hour < 11) {
        return 'Selamat pagi';
    }

    if (hour < 15) {
        return 'Selamat siang';
    }

    if (hour < 18) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
});

const todayLabel = computed(() =>
    new Intl.DateTimeFormat('id-ID', { dateStyle: 'full' }).format(
        lastUpdated.value,
    ),
);

const updatedLabel = computed(() =>
    new Intl.DateTimeFormat('id-ID', { timeStyle: 'short' }).format(
        lastUpdated.value,
    ),
);

function formatShortDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(
        new Date(date),
    );
}

function percentChange(current: number, previous: number): number | null {
    if (previous === 0) {
        return null;
    }

    return ((current - previous) / previous) * 100;
}

function daysFromToday(date: string): number {
    const target = new Date(date);
    target.setHours(0, 0, 0, 0);
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return Math.round((target.getTime() - today.getTime()) / 86_400_000);
}

function dueLabel(date: string): string {
    const days = daysFromToday(date);

    if (days < 0) {
        return `Terlambat ${Math.abs(days)} hari`;
    }

    return days === 0 ? 'Hari ini' : `H-${days}`;
}

const trendRange = ref<6 | 12>(6);

const trendData = computed(
    () => props.admin?.income_trend.slice(-trendRange.value) ?? [],
);

const trendTotal = computed(() =>
    trendData.value.reduce((sum, point) => sum + point.paid, 0),
);

const collection = computed(() => {
    const invoicesSummary = props.admin?.invoices;

    if (!invoicesSummary || invoicesSummary.count === 0) {
        return { rate: 0, paidShare: 0 };
    }

    const total = invoicesSummary.paid_total + invoicesSummary.unpaid_total;

    return {
        rate: Math.round(
            (invoicesSummary.paid_count / invoicesSummary.count) * 100,
        ),
        paidShare: total > 0 ? (invoicesSummary.paid_total / total) * 100 : 0,
    };
});

const attentionTab = ref<'overdue' | 'complaints'>('overdue');

const complaintStatusLabel = {
    open: 'Baru',
    in_progress: 'Diproses',
    closed: 'Selesai',
} as const;

function openFinance() {
    router.visit(financeDashboard().url);
}

const hasMoney = computed(
    () => !!(props.finance || props.admin || props.sales || props.collector),
);
const hasPeople = computed(() => !!(props.people || props.sales));
const hasAttention = computed(
    () =>
        props.attention.length > 0 ||
        !!props.admin ||
        (props.collector?.due_list.length ?? 0) > 0,
);
const hasAnything = computed(
    () =>
        hasMoney.value ||
        hasPeople.value ||
        !!props.schedule ||
        !!props.teknisi ||
        hasAttention.value ||
        !!props.network,
);
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    {{ greeting }}, {{ userName }} 👋
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ todayLabel }}
                </p>
            </div>
            <div class="flex items-center gap-2 text-xs text-muted-foreground">
                <span>Diperbarui {{ updatedLabel }}</span>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="isRefreshing"
                    @click="refresh"
                >
                    <RefreshCw
                        class="size-3.5"
                        :class="{ 'animate-spin': isRefreshing }"
                    />
                    Perbarui
                </Button>
            </div>
        </div>

        <template v-if="admin">
            <div class="flex flex-wrap gap-2">
                <Button as-child size="sm">
                    <Link :href="clientsIndex()">
                        <UserPlus class="size-4" />
                        Tambah Client
                    </Link>
                </Button>
                <Button as-child size="sm" variant="outline">
                    <Link :href="workOrdersIndex()">
                        <Wrench class="size-4" />
                        Buat Work Order
                    </Link>
                </Button>
                <Button as-child size="sm" variant="outline">
                    <Link :href="invoices()">
                        <Receipt class="size-4" />
                        Kelola Invoice
                    </Link>
                </Button>
                <Button as-child size="sm" variant="outline">
                    <Link :href="financeOperasional()">
                        <Plus class="size-4" />
                        Catat Pengeluaran
                    </Link>
                </Button>
            </div>
        </template>

        <DashboardSection
            v-if="hasMoney"
            title="Uang"
            :icon="Wallet"
            description="Uang masuk, biaya, dan tagihan"
        >
            <FinanceOverview v-if="finance" :finance="finance" />
            <template v-else-if="admin">
                <div
                    class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
                >
                    <KpiCard
                        label="Pemasukan Bulan Ini"
                        :value="formatRupiah(admin.income_this_month)"
                        :icon="Wallet"
                        :delta="
                            percentChange(
                                admin.income_this_month,
                                admin.income_last_month,
                            )
                        "
                        :href="financeDashboard()"
                    />
                    <KpiCard
                        label="Client Aktif"
                        :value="admin.active_clients.toLocaleString('id-ID')"
                        :icon="Users"
                        :hint="`+${admin.new_clients_this_month} baru bulan ini`"
                        :delta="
                            percentChange(
                                admin.new_clients_this_month,
                                admin.new_clients_last_month,
                            )
                        "
                        delta-label="client baru vs bulan lalu"
                        :href="clientsIndex()"
                    />
                    <KpiCard
                        label="Tagihan Lunas"
                        :value="formatRupiah(admin.invoices.paid_total)"
                        :icon="CheckCircle2"
                        :hint="`${admin.invoices.paid_count} dari ${admin.invoices.count} tagihan`"
                        :href="invoices()"
                    />
                    <KpiCard
                        label="Belum Lunas"
                        :value="formatRupiah(admin.invoices.unpaid_total)"
                        :icon="AlertTriangle"
                        :hint="`${admin.invoices.unpaid_count} tagihan · ${admin.overdue_count} lewat jatuh tempo`"
                        :href="invoices()"
                    />
                </div>
            </template>

            <div v-if="admin" class="grid grid-cols-1 gap-4 xl:grid-cols-3">
                <template v-if="!finance">
                    <div
                        class="rounded-xl border border-sidebar-border/70 bg-card p-4 xl:col-span-2 dark:border-sidebar-border"
                    >
                        <div
                            class="mb-4 flex flex-wrap items-start justify-between gap-2"
                        >
                            <div>
                                <h2 class="text-sm font-medium">
                                    Tren Pemasukan
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Total {{ trendRange }} bulan:
                                    <span class="font-medium text-foreground">
                                        {{ formatRupiah(trendTotal) }}
                                    </span>
                                    · klik batang untuk membuka Finance
                                </p>
                            </div>
                            <div class="inline-flex rounded-lg bg-muted p-0.5">
                                <button
                                    v-for="range in [6, 12] as const"
                                    :key="range"
                                    type="button"
                                    class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                                    :class="
                                        trendRange === range
                                            ? 'bg-background shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="trendRange = range"
                                >
                                    {{ range }} bln
                                </button>
                            </div>
                        </div>
                        <MonthlyTrendChart
                            :data="trendData"
                            :format-value="formatRupiah"
                            paid-label="Pemasukan"
                            :show-pending="false"
                            aria-label="Tren pemasukan bulanan"
                            @select="openFinance"
                        />
                    </div>
                </template>
                <div
                    class="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
                >
                    <div>
                        <h2 class="text-sm font-medium">Penagihan Bulan Ini</h2>
                        <p class="text-xs text-muted-foreground">
                            Tagihan periode berjalan yang sudah tertagih
                        </p>
                    </div>
                    <p
                        class="text-4xl font-semibold tracking-tight tabular-nums"
                    >
                        {{ collection.rate }}%
                        <span class="text-sm font-normal text-muted-foreground">
                            tertagih
                        </span>
                    </p>
                    <div
                        class="flex h-3 w-full gap-0.5 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full bg-[#2a78d6] transition-all duration-500 dark:bg-[#3987e5]"
                            :style="{ width: `${collection.paidShare}%` }"
                            :title="`Lunas: ${formatRupiah(admin.invoices.paid_total)}`"
                        />
                        <div
                            class="h-full flex-1 bg-[#eb6834] dark:bg-[#d95926]"
                            :title="`Belum lunas: ${formatRupiah(admin.invoices.unpaid_total)}`"
                        />
                    </div>
                    <dl class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <dt
                                class="flex items-center gap-1.5 text-muted-foreground"
                            >
                                <span
                                    class="size-2.5 rounded-sm bg-[#2a78d6] dark:bg-[#3987e5]"
                                />
                                Lunas
                            </dt>
                            <dd class="mt-0.5 font-medium tabular-nums">
                                {{ formatRupiah(admin.invoices.paid_total) }}
                            </dd>
                        </div>
                        <div>
                            <dt
                                class="flex items-center gap-1.5 text-muted-foreground"
                            >
                                <span
                                    class="size-2.5 rounded-sm bg-[#eb6834] dark:bg-[#d95926]"
                                />
                                Belum lunas
                            </dt>
                            <dd class="mt-0.5 font-medium tabular-nums">
                                {{ formatRupiah(admin.invoices.unpaid_total) }}
                            </dd>
                        </div>
                    </dl>
                    <div class="mt-auto grid grid-cols-2 gap-2">
                        <Link
                            :href="complaintsIndex()"
                            class="rounded-lg bg-muted/60 p-3 transition-colors hover:bg-muted"
                        >
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <MessageCircleWarning class="size-3.5" />
                                Komplain terbuka
                            </p>
                            <p class="text-lg font-semibold">
                                {{ admin.open_complaints }}
                            </p>
                        </Link>
                        <Link
                            :href="workOrdersIndex()"
                            class="rounded-lg bg-muted/60 p-3 transition-colors hover:bg-muted"
                        >
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Wrench class="size-3.5" />
                                WO aktif
                            </p>
                            <p class="text-lg font-semibold">
                                {{ admin.active_work_orders }}
                            </p>
                        </Link>
                    </div>
                </div>
            </div>

            <template v-if="sales">
                <h3 class="text-sm font-medium text-muted-foreground">
                    Penjualan saya — bulan ini
                </h3>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <KpiCard
                        label="Revenue"
                        :value="formatRupiah(sales.revenue)"
                        :icon="TrendingUp"
                        hint="Tagihan client Anda yang lunas"
                    />
                    <KpiCard
                        label="Komisi"
                        :value="formatRupiah(sales.commission)"
                        :icon="HandCoins"
                        :href="commissions()"
                    />
                    <KpiCard
                        label="Setoran"
                        :value="formatRupiah(sales.setoran)"
                        :icon="Wallet"
                        hint="Revenue dikurangi komisi"
                    />
                </div>
            </template>

            <template v-if="collector">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium text-muted-foreground">
                        Penagihan saya
                    </h3>
                    <Button as-child size="sm">
                        <Link :href="collectorIndex()"
                            >Buka tugas penagihan</Link
                        >
                    </Button>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <KpiCard
                        label="Perlu Ditagih"
                        :value="collector.due_count"
                        :icon="AlertTriangle"
                        hint="Jatuh tempo ≤ 3 hari atau sudah lewat"
                        :href="collectorIndex()"
                    />
                    <KpiCard
                        label="Nominal Perlu Ditagih"
                        :value="formatRupiah(collector.due_total)"
                        :icon="Receipt"
                    />
                    <KpiCard
                        label="Setoran Tunai Bulan Ini"
                        :value="formatRupiah(collector.cash_this_month)"
                        :icon="Wallet"
                    />
                </div>
            </template>
        </DashboardSection>

        <DashboardSection
            v-if="hasPeople"
            title="Manusia"
            :icon="UsersRound"
            description="Client dan tim"
        >
            <template v-if="sales" #actions>
                <div class="flex gap-2">
                    <Button as-child size="sm">
                        <Link :href="salesClientsIndex()">
                            <UserPlus class="size-4" />
                            Tambah Client
                        </Link>
                    </Button>
                    <Button as-child size="sm" variant="outline">
                        <Link :href="commissions()">Riwayat komisi</Link>
                    </Button>
                </div>
            </template>
            <PeopleOverview v-if="people" :people="people" />
            <div
                v-if="sales"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <KpiCard
                    label="Client Saya"
                    :value="sales.clients_count"
                    :icon="Users"
                    :hint="`${sales.active_clients} aktif`"
                    :href="salesClientsIndex()"
                />
            </div>
        </DashboardSection>

        <DashboardSection
            v-if="schedule || teknisi"
            title="Jadwal Teknisi"
            :icon="CalendarDays"
            :description="
                teknisi && !people
                    ? 'Pekerjaan yang ditugaskan ke Anda'
                    : 'Work order yang sudah dijadwalkan'
            "
        >
            <template #actions>
                <Button as-child size="sm" variant="outline">
                    <Link :href="workOrdersIndex()">Semua work order</Link>
                </Button>
            </template>
            <template v-if="teknisi">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <KpiCard
                        label="Pending"
                        :value="teknisi.pending"
                        :icon="ClipboardList"
                        :href="workOrdersIndex()"
                    />
                    <KpiCard
                        label="Sedang Dikerjakan"
                        :value="teknisi.in_progress"
                        :icon="Wrench"
                        :href="workOrdersIndex()"
                    />
                    <KpiCard
                        label="Selesai Bulan Ini"
                        :value="teknisi.completed_this_month"
                        :icon="CheckCircle2"
                    />
                </div>
            </template>
            <ScheduleCalendar v-if="schedule" :schedule="schedule" />
        </DashboardSection>

        <DashboardSection
            v-if="hasAttention"
            title="Perlu Perhatian"
            :icon="Bell"
            description="Yang menunggu ditindaklanjuti"
        >
            <AttentionQueue v-if="attention.length > 0" :items="attention" />
            <div
                v-if="admin"
                class="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-sidebar-border/70 p-4 dark:border-sidebar-border"
                >
                    <h2 class="text-sm font-medium">Perlu Perhatian</h2>
                    <div class="inline-flex rounded-lg bg-muted p-0.5">
                        <button
                            type="button"
                            class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                            :class="
                                attentionTab === 'overdue'
                                    ? 'bg-background shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="attentionTab = 'overdue'"
                        >
                            Tunggakan ({{ admin.overdue_count }})
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                            :class="
                                attentionTab === 'complaints'
                                    ? 'bg-background shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="attentionTab = 'complaints'"
                        >
                            Komplain ({{ admin.open_complaints }})
                        </button>
                    </div>
                </div>

                <ul
                    v-if="attentionTab === 'overdue'"
                    class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                >
                    <li
                        v-if="admin.overdue_invoices.length === 0"
                        class="p-4 text-sm text-muted-foreground"
                    >
                        Tidak ada tagihan yang lewat jatuh tempo. 🎉
                    </li>
                    <li
                        v-for="invoice in admin.overdue_invoices"
                        :key="invoice.id"
                    >
                        <Link
                            :href="invoices()"
                            class="flex items-center justify-between gap-4 px-4 py-3 text-sm transition-colors hover:bg-muted/50"
                        >
                            <div>
                                <p class="font-medium">
                                    {{ invoice.client.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Jatuh tempo
                                    {{ formatShortDate(invoice.due_date) }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-medium tabular-nums">
                                    {{ formatRupiah(invoice.amount) }}
                                </span>
                                <Badge variant="destructive">
                                    {{ dueLabel(invoice.due_date) }}
                                </Badge>
                            </div>
                        </Link>
                    </li>
                </ul>

                <ul
                    v-else
                    class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                >
                    <li
                        v-if="admin.latest_complaints.length === 0"
                        class="p-4 text-sm text-muted-foreground"
                    >
                        Tidak ada komplain yang terbuka. 🎉
                    </li>
                    <li
                        v-for="complaint in admin.latest_complaints"
                        :key="complaint.id"
                    >
                        <Link
                            :href="complaintsIndex()"
                            class="flex items-center justify-between gap-4 px-4 py-3 text-sm transition-colors hover:bg-muted/50"
                        >
                            <div>
                                <p class="font-medium">
                                    {{ complaint.subject }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ complaint.client.name }} ·
                                    {{ formatShortDate(complaint.created_at) }}
                                </p>
                            </div>
                            <Badge
                                :variant="
                                    complaint.status === 'open'
                                        ? 'destructive'
                                        : 'secondary'
                                "
                            >
                                {{ complaintStatusLabel[complaint.status] }}
                            </Badge>
                        </Link>
                    </li>
                </ul>
            </div>
            <div
                v-if="collector"
                class="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
            >
                <h3
                    class="border-b border-sidebar-border/70 p-4 text-sm font-medium dark:border-sidebar-border"
                >
                    Prioritas Hari Ini
                </h3>
                <p
                    v-if="collector.due_list.length === 0"
                    class="p-4 text-sm text-muted-foreground"
                >
                    Semua tagihan aman. 🎉
                </p>
                <ul
                    v-else
                    class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                >
                    <li v-for="invoice in collector.due_list" :key="invoice.id">
                        <Link
                            :href="collectorIndex()"
                            class="flex items-center justify-between gap-4 px-4 py-3 text-sm transition-colors hover:bg-muted/50"
                        >
                            <div>
                                <p class="font-medium">
                                    {{ invoice.client.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        invoice.client.phone ??
                                        'No. HP belum diisi'
                                    }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-medium tabular-nums">
                                    {{ formatRupiah(invoice.amount) }}
                                </span>
                                <Badge
                                    :variant="
                                        daysFromToday(invoice.due_date) < 0
                                            ? 'destructive'
                                            : 'secondary'
                                    "
                                >
                                    {{ dueLabel(invoice.due_date) }}
                                </Badge>
                            </div>
                        </Link>
                    </li>
                </ul>
            </div>
        </DashboardSection>

        <DashboardSection
            v-if="network"
            title="Jaringan"
            :icon="Network"
            description="Perangkat, kapasitas port, dan kualitas sinyal"
        >
            <NetworkOverview :network="network" />
        </DashboardSection>

        <p v-if="!hasAnything" class="text-sm text-muted-foreground">
            Belum ada ringkasan untuk akun Anda.
        </p>
    </div>
</template>
