<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlarmClock,
    CalendarClock,
    CalendarDays,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Search,
    TriangleAlert,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CollectionAttemptDialog from '@/components/billing/CollectionAttemptDialog.vue';
import CollectionBillCard from '@/components/billing/CollectionBillCard.vue';
import InvoiceDetailDialog from '@/components/billing/InvoiceDetailDialog.vue';
import PayCashDialog from '@/components/billing/PayCashDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useInvoiceClientHistory } from '@/composables/useInvoiceClientHistory';
import type { WithClientHistory } from '@/composables/useInvoiceClientHistory';
import { formatRupiah } from '@/lib/format';
import { index, schedule } from '@/routes/collector';
import type { Paginated } from '@/types';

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

type Attempt = {
    id: number;
    note: string;
    next_visit_on: string;
    created_at: string;
    collector: { id: number; name: string } | null;
};

type Invoice = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
    due_date: string;
    collect_on: string | null;
    /** "YYYY-MM-DD": the agreed day after a failed visit, else the due date. */
    collection_date: string;
    paid_at: string | null;
    paid_amount: number | string | null;
    collection_attempts: Attempt[];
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

type Bucket = 'late' | 'today' | 'soon';

type CalendarDay = {
    date: string;
    open_count: number;
    open_total: number;
    paid_count: number;
};

const props = defineProps<{
    /** "YYYY-MM" on the calendar. */
    month: string;
    /** "YYYY-MM-DD" by the server's clock. */
    today: string;
    soonDays: number;
    filters: { date: string | null; search: string | null };
    /** Per day of the month, totals only. */
    calendar: CalendarDay[];
    summary: Record<Bucket, { count: number; total: number }>;
    /** One page: the picked day's bills, or the agenda. */
    bills: Paginated<Invoice>;
    seesAllLists: boolean;
    selectedCollector: number | null;
    collectorOptions: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tagih Pelanggan', href: index() },
            { title: 'Jadwal Penagihan', href: schedule() },
        ],
    },
});

const ALL = 'all';
const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

/* ---------- Dates ---------- */

function parseDay(date: string): Date {
    const [year, month, day] = date.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, day);
}

function toDay(date: Date): string {
    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

/** Whole days from today to a date: negative when it has passed. */
function daysFromToday(date: string): number {
    return Math.round(
        (parseDay(date).getTime() - parseDay(props.today).getTime()) /
            86_400_000,
    );
}

function longDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(parseDay(date));
}

const monthTitle = computed(() =>
    new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(
        parseDay(`${props.month}-01`),
    ),
);

/* ---------- Bills ---------- */

function remainingOf(invoice: Invoice): number {
    return Math.max(0, invoice.amount - Number(invoice.paid_amount ?? 0));
}

function bucketOf(invoice: Invoice): Bucket | null {
    if (invoice.status === 'paid') {
        return null;
    }

    const days = daysFromToday(invoice.collection_date);

    if (days < 0) {
        return 'late';
    }

    return days === 0 ? 'today' : 'soon';
}

const bucketMeta: Record<
    Bucket,
    { label: string; hint: string; tone: string; icon: typeof AlarmClock }
> = {
    late: {
        label: 'Terlambat',
        hint: 'Lewat jadwal, belum lunas',
        tone: 'border-red-300 bg-red-50 text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100',
        icon: TriangleAlert,
    },
    today: {
        label: 'Hari ini',
        hint: 'Jadwal tagih hari ini',
        tone: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100',
        icon: AlarmClock,
    },
    soon: {
        label: `${props.soonDays} hari ke depan`,
        hint: 'Siapkan kunjungan / kirim pengingat',
        tone: 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-900/60 dark:bg-sky-950/40 dark:text-sky-100',
        icon: CalendarClock,
    },
};

/* ---------- Calendar ---------- */

type DayCell = {
    date: string;
    day: number;
    inMonth: boolean;
    openCount: number;
    openTotal: number;
    paidCount: number;
};

const byDate = computed(
    () => new Map(props.calendar.map((day) => [day.date, day])),
);

const weeks = computed<DayCell[][]>(() => {
    const first = parseDay(`${props.month}-01`);
    // Weeks start on Monday.
    const start = new Date(first);
    start.setDate(1 - ((first.getDay() + 6) % 7));

    const last = new Date(first.getFullYear(), first.getMonth() + 1, 0);
    const end = new Date(last);
    end.setDate(last.getDate() + ((7 - last.getDay()) % 7));

    const result: DayCell[][] = [];

    for (const cursor = new Date(start); cursor <= end;) {
        const week: DayCell[] = [];

        for (let i = 0; i < 7; i++) {
            const date = toDay(cursor);
            const inMonth = cursor.getMonth() === first.getMonth();
            const totals = inMonth ? byDate.value.get(date) : undefined;

            week.push({
                date,
                day: cursor.getDate(),
                inMonth,
                openCount: totals?.open_count ?? 0,
                openTotal: totals?.open_total ?? 0,
                paidCount: totals?.paid_count ?? 0,
            });
            cursor.setDate(cursor.getDate() + 1);
        }

        result.push(week);
    }

    return result;
});

const monthSummary = computed(() => {
    const open = props.calendar.reduce((sum, day) => sum + day.open_count, 0);
    const paid = props.calendar.reduce((sum, day) => sum + day.paid_count, 0);

    return {
        total: open + paid,
        paid,
        open,
        outstanding: props.calendar.reduce(
            (sum, day) => sum + day.open_total,
            0,
        ),
    };
});

function dayTone(cell: DayCell): string {
    if (cell.openCount === 0) {
        return '';
    }

    const days = daysFromToday(cell.date);

    if (days < 0) {
        return 'bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-200';
    }

    if (days === 0) {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200';
    }

    return days <= props.soonDays
        ? 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-200'
        : 'bg-muted text-foreground';
}

function compactRupiah(amount: number): string {
    if (amount >= 1_000_000) {
        return `${(amount / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}jt`;
    }

    return amount >= 1000 ? `${Math.round(amount / 1000)}rb` : String(amount);
}

/* ---------- The list beside the calendar ---------- */

const listPanel = ref<HTMLElement | null>(null);
const listBody = ref<HTMLElement | null>(null);
const listLoading = ref(false);

/** The day picked on the calendar (kept in the URL), or null for the agenda. */
const selectedDate = computed(() => props.filters.date);
const search = ref(props.filters.search ?? '');

let searchTimer: ReturnType<typeof setTimeout> | undefined;

/** Reload only the list; the calendar and the cards stay as they are. */
function loadList(changes: { date?: string | null; page?: number }) {
    clearTimeout(searchTimer);

    const date = changes.date === undefined ? props.filters.date : changes.date;
    const term = search.value.trim();
    const page = changes.page ?? 1;

    router.get(
        schedule.url({
            query: {
                month: props.month,
                collector: props.selectedCollector ?? undefined,
                date: date ?? undefined,
                search: term || undefined,
                page: page > 1 ? page : undefined,
            },
        }),
        {},
        {
            only: ['bills', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (listLoading.value = true),
            onFinish: () => {
                listLoading.value = false;
                listBody.value?.scrollTo({ top: 0 });
            },
        },
    );
}

function pickDay(cell: DayCell) {
    loadList({ date: selectedDate.value === cell.date ? null : cell.date });

    // On a phone the list sits below the calendar: bring it into view.
    const panel = listPanel.value;

    if (panel && panel.getBoundingClientRect().top > window.innerHeight * 0.6) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function showAgenda() {
    if (selectedDate.value) {
        loadList({ date: null });
    }
}

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadList({}), 350);
});

/** This page's bills, grouped into late / today / soon for the agenda. */
const agendaGroups = computed(() => {
    const groups: Record<Bucket, Invoice[]> = { late: [], today: [], soon: [] };

    for (const invoice of props.bills.data) {
        const bucket = bucketOf(invoice);

        if (bucket) {
            groups[bucket].push(invoice);
        }
    }

    return (['late', 'today', 'soon'] as Bucket[])
        .map((bucket) => ({
            bucket,
            ...bucketMeta[bucket],
            invoices: groups[bucket],
        }))
        .filter((group) => group.invoices.length > 0);
});

/* ---------- Navigation ---------- */

function shiftMonth(offset: number): string {
    const date = parseDay(`${props.month}-01`);
    date.setMonth(date.getMonth() + offset);

    return toDay(date).slice(0, 7);
}

/** Open another month or collector; the picked day and search start over. */
function visit(query: { month?: string; collector?: number | null }) {
    router.get(
        schedule.url({
            query: {
                month: query.month ?? props.month,
                collector:
                    (query.collector === undefined
                        ? props.selectedCollector
                        : query.collector) ?? undefined,
            },
        }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                search.value = props.filters.search ?? '';
                // Resetting the box must not trigger another reload.
                setTimeout(() => clearTimeout(searchTimer));
            },
        },
    );
}

const collectorFilter = computed({
    get: () =>
        props.selectedCollector === null
            ? ALL
            : String(props.selectedCollector),
    set: (value: string) =>
        visit({ collector: value === ALL ? null : Number(value) }),
});

/* ---------- Dialogs ---------- */

const detailOpen = ref(false);
const detailTarget = ref<WithClientHistory<Invoice> | null>(null);
const cashDialogOpen = ref(false);
const cashTarget = ref<WithClientHistory<Invoice> | null>(null);
const { withClientHistory } = useInvoiceClientHistory();
const attemptOpen = ref(false);
const attemptTarget = ref<Invoice | null>(null);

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

function openAttempt(invoice: Invoice) {
    attemptTarget.value = invoice;
    attemptOpen.value = true;
}

function payFromDetail() {
    if (detailTarget.value) {
        const invoice = detailTarget.value;
        detailOpen.value = false;
        showCashDialog(invoice);
    }
}
</script>

<template>
    <Head title="Jadwal Penagihan" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Jadwal Penagihan</h1>
                <p class="max-w-2xl text-sm text-muted-foreground">
                    Siapa ditagih kapan. Tagihan jatuh tempo di tanggal pasang
                    pelanggan; bila penagihan gagal, catat alasannya lewat
                    <strong>Gagal Tagih</strong> dan tagihan pindah ke tanggal
                    yang disepakati.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Select v-if="seesAllLists" v-model="collectorFilter">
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
                <Button as-child size="sm" variant="outline">
                    <Link :href="index()">
                        <ClipboardList class="size-4" />
                        Daftar Tagihan
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Warnings: what needs doing now -->
        <div class="grid gap-3 sm:grid-cols-3">
            <button
                v-for="bucket in ['late', 'today', 'soon'] as Bucket[]"
                :key="bucket"
                type="button"
                class="flex items-start gap-3 rounded-xl border p-4 text-left transition hover:shadow-sm"
                :class="bucketMeta[bucket].tone"
                @click="showAgenda"
            >
                <component
                    :is="bucketMeta[bucket].icon"
                    class="mt-0.5 size-5 shrink-0"
                />
                <div class="min-w-0">
                    <p class="text-sm font-medium">
                        {{ bucketMeta[bucket].label }}
                    </p>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ summary[bucket].count }}
                        <span class="text-sm font-normal">pelanggan</span>
                    </p>
                    <p class="text-xs opacity-80">
                        {{ formatRupiah(summary[bucket].total) }} ·
                        {{ bucketMeta[bucket].hint }}
                    </p>
                </div>
            </button>
        </div>

        <div
            class="grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] lg:items-start"
        >
            <!-- Calendar -->
            <section
                class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-2"
                >
                    <div>
                        <h2
                            class="flex items-center gap-2 font-medium capitalize"
                        >
                            <CalendarDays class="size-4" />
                            {{ monthTitle }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ monthSummary.total }} tagihan ·
                            {{ monthSummary.paid }} lunas ·
                            {{ monthSummary.open }} belum ({{
                                formatRupiah(monthSummary.outstanding)
                            }})
                        </p>
                    </div>
                    <div class="flex items-center gap-1">
                        <Button
                            size="icon-sm"
                            variant="outline"
                            aria-label="Bulan sebelumnya"
                            @click="visit({ month: shiftMonth(-1) })"
                        >
                            <ChevronLeft class="size-4" />
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="month === today.slice(0, 7)"
                            @click="visit({ month: today.slice(0, 7) })"
                        >
                            Bulan ini
                        </Button>
                        <Button
                            size="icon-sm"
                            variant="outline"
                            aria-label="Bulan berikutnya"
                            @click="visit({ month: shiftMonth(1) })"
                        >
                            <ChevronRight class="size-4" />
                        </Button>
                    </div>
                </div>

                <div
                    class="grid grid-cols-7 gap-1 text-center text-xs font-medium text-muted-foreground"
                >
                    <div
                        v-for="weekday in WEEKDAYS"
                        :key="weekday"
                        class="py-1"
                    >
                        {{ weekday }}
                    </div>
                </div>

                <div class="grid gap-1">
                    <div
                        v-for="(week, weekIndex) in weeks"
                        :key="weekIndex"
                        class="grid grid-cols-7 gap-1"
                    >
                        <button
                            v-for="cell in week"
                            :key="cell.date"
                            type="button"
                            class="flex min-h-14 flex-col items-stretch gap-0.5 rounded-md border p-1 text-left text-xs transition hover:border-primary/60 sm:min-h-20 sm:p-1.5"
                            :class="[
                                cell.inMonth
                                    ? 'border-sidebar-border/70 dark:border-sidebar-border'
                                    : 'border-transparent opacity-40',
                                selectedDate === cell.date &&
                                    'border-primary ring-2 ring-primary/30',
                            ]"
                            :aria-label="`${longDate(cell.date)}: ${cell.openCount} perlu ditagih, ${cell.paidCount} lunas`"
                            :aria-pressed="selectedDate === cell.date"
                            @click="pickDay(cell)"
                        >
                            <span
                                class="flex size-6 items-center justify-center self-start rounded-full tabular-nums"
                                :class="
                                    cell.date === today
                                        ? 'bg-primary font-semibold text-primary-foreground'
                                        : ''
                                "
                            >
                                {{ cell.day }}
                            </span>
                            <span
                                v-if="cell.openCount"
                                class="truncate rounded px-1 py-0.5 font-medium tabular-nums"
                                :class="dayTone(cell)"
                            >
                                {{ cell.openCount }}
                                <span class="hidden sm:inline"
                                    >· {{ compactRupiah(cell.openTotal) }}</span
                                >
                            </span>
                            <span
                                v-if="cell.paidCount"
                                class="flex items-center gap-0.5 truncate px-1 text-green-700 dark:text-green-400"
                            >
                                <CheckCircle2 class="size-3 shrink-0" />
                                {{ cell.paidCount }}
                            </span>
                        </button>
                    </div>
                </div>

                <div
                    class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                >
                    <span class="flex items-center gap-1"
                        ><span class="size-2.5 rounded-sm bg-red-400" />
                        Terlambat</span
                    >
                    <span class="flex items-center gap-1"
                        ><span class="size-2.5 rounded-sm bg-amber-400" /> Hari
                        ini</span
                    >
                    <span class="flex items-center gap-1"
                        ><span class="size-2.5 rounded-sm bg-sky-400" />
                        {{ soonDays }} hari ke depan</span
                    >
                    <span class="flex items-center gap-1"
                        ><span
                            class="size-2.5 rounded-sm bg-muted-foreground/40"
                        />
                        Nanti</span
                    >
                    <span class="flex items-center gap-1"
                        ><CheckCircle2 class="size-3 text-green-600" />
                        Lunas</span
                    >
                </div>
            </section>

            <!-- Agenda or the picked day: scrolls inside, as tall as the window -->
            <section
                ref="listPanel"
                class="flex max-h-[calc(100svh-7rem)] min-h-80 scroll-mt-4 flex-col overflow-hidden rounded-xl border border-sidebar-border/70 lg:sticky lg:top-4 dark:border-sidebar-border"
            >
                <div
                    class="flex flex-col gap-2 border-b border-sidebar-border/70 p-3 dark:border-sidebar-border"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 font-medium">
                            {{
                                selectedDate
                                    ? longDate(selectedDate)
                                    : 'Perlu ditagih'
                            }}
                            <span
                                class="text-xs font-normal text-muted-foreground"
                            >
                                ({{ bills.total }})
                            </span>
                            <Spinner v-if="listLoading" class="size-4" />
                        </h2>
                        <Button
                            v-if="selectedDate"
                            size="sm"
                            variant="ghost"
                            @click="showAgenda"
                        >
                            Kembali ke agenda
                        </Button>
                    </div>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            placeholder="Cari nama, ID, desa, alamat, no. HP"
                            aria-label="Cari pelanggan"
                            class="pr-8 pl-8"
                        />
                        <button
                            v-if="search"
                            type="button"
                            class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-0.5 text-muted-foreground hover:text-foreground"
                            aria-label="Hapus pencarian"
                            @click="search = ''"
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                </div>

                <div
                    ref="listBody"
                    class="flex-1 overflow-y-auto overscroll-contain p-3 transition-opacity"
                    :class="listLoading && 'opacity-60'"
                >
                    <template v-if="selectedDate">
                        <p
                            v-if="bills.data.length === 0"
                            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
                        >
                            {{
                                search
                                    ? 'Tidak ada pelanggan yang cocok di tanggal ini.'
                                    : 'Tidak ada jadwal penagihan di tanggal ini.'
                            }}
                        </p>
                        <div v-else class="flex flex-col gap-2">
                            <CollectionBillCard
                                v-for="invoice in bills.data"
                                :key="invoice.id"
                                :invoice="invoice"
                                :today="today"
                                @pay="openCashDialog(invoice)"
                                @fail="openAttempt(invoice)"
                                @detail="openDetail(invoice)"
                            />
                        </div>
                    </template>

                    <template v-else>
                        <p
                            v-if="agendaGroups.length === 0"
                            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
                        >
                            <template v-if="search">
                                Tidak ada pelanggan yang cocok.
                            </template>
                            <template v-else>
                                Tidak ada yang perlu ditagih dalam
                                {{ soonDays }} hari ke depan. 🎉
                            </template>
                        </p>
                        <div class="flex flex-col gap-4">
                            <div
                                v-for="group in agendaGroups"
                                :key="group.bucket"
                                class="flex flex-col gap-2"
                            >
                                <h3
                                    class="sticky top-0 z-10 -mx-3 -mt-3 flex items-center gap-1.5 bg-background/95 px-3 pt-3 pb-1 text-sm font-medium text-muted-foreground backdrop-blur"
                                >
                                    <component
                                        :is="group.icon"
                                        class="size-4"
                                    />
                                    {{ group.label }}
                                    <template v-if="!filters.search">
                                        ({{ summary[group.bucket].count }})
                                    </template>
                                </h3>
                                <CollectionBillCard
                                    v-for="invoice in group.invoices"
                                    :key="invoice.id"
                                    :invoice="invoice"
                                    :today="today"
                                    @pay="openCashDialog(invoice)"
                                    @fail="openAttempt(invoice)"
                                    @detail="openDetail(invoice)"
                                />
                            </div>
                        </div>
                    </template>
                </div>

                <div
                    v-if="bills.last_page > 1"
                    class="flex items-center justify-between gap-2 border-t border-sidebar-border/70 px-3 py-2 dark:border-sidebar-border"
                >
                    <p class="text-xs text-muted-foreground">
                        {{ bills.from }}–{{ bills.to }} dari {{ bills.total }}
                    </p>
                    <div class="flex items-center gap-1">
                        <Button
                            size="icon-sm"
                            variant="outline"
                            aria-label="Halaman sebelumnya"
                            :disabled="bills.current_page <= 1 || listLoading"
                            @click="loadList({ page: bills.current_page - 1 })"
                        >
                            <ChevronLeft class="size-4" />
                        </Button>
                        <span class="px-1 text-xs text-muted-foreground">
                            {{ bills.current_page }} / {{ bills.last_page }}
                        </span>
                        <Button
                            size="icon-sm"
                            variant="outline"
                            aria-label="Halaman berikutnya"
                            :disabled="
                                bills.current_page >= bills.last_page ||
                                listLoading
                            "
                            @click="loadList({ page: bills.current_page + 1 })"
                        >
                            <ChevronRight class="size-4" />
                        </Button>
                    </div>
                </div>
            </section>
        </div>

        <CollectionAttemptDialog
            v-model:open="attemptOpen"
            :invoice="attemptTarget"
            :remaining="attemptTarget ? remainingOf(attemptTarget) : 0"
            :today="today"
        />

        <InvoiceDetailDialog
            v-model:open="detailOpen"
            :invoice="detailTarget"
            @pay-cash="payFromDetail"
        />

        <PayCashDialog v-model:open="cashDialogOpen" :invoice="cashTarget" />
    </div>
</template>
