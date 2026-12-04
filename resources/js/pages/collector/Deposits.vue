<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Banknote,
    CheckCircle2,
    ChevronDown,
    Clock,
    History,
    Hourglass,
    ImageIcon,
    Landmark,
    Send,
    Users,
    Wallet,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CashDepositController from '@/actions/App/Http/Controllers/Billing/CashDepositController';
import PaymentCancelAction from '@/components/billing/PaymentCancelAction.vue';
import PaymentCancellationPanel from '@/components/billing/PaymentCancellationPanel.vue';
import type { PaymentCancellation } from '@/components/billing/PaymentCancellationPanel.vue';
import RequestPaymentCancellationDialog from '@/components/billing/RequestPaymentCancellationDialog.vue';
import KpiCard from '@/components/data-view/KpiCard.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';
import { index as depositsIndex } from '@/routes/collector/deposits';

type DepositPayment = {
    id: number;
    collector_id: number | null;
    client: string;
    village: string | null;
    period_month: number | null;
    period_year: number | null;
    method: 'cash' | 'transfer' | 'midtrans';
    amount: number;
    paid_at: string;
    reference: string | null;
};

type Deposit = {
    id: number;
    collector_id: number | null;
    collector_name: string;
    method: 'transfer' | 'cash';
    amount: number;
    payments_count: number;
    status: 'pending' | 'approved' | 'rejected';
    notes: string | null;
    proof_url: string | null;
    submitted_at: string;
    reviewed_at: string | null;
    reviewer_name: string | null;
    review_note: string | null;
    payments: DepositPayment[];
};

type Balance = {
    collector_id: number;
    collector_name: string;
    available: number;
    available_count: number;
    pending: number;
    pending_count: number;
    total: number;
    oldest_paid_at: string | null;
};

const props = defineProps<{
    canReview: boolean;
    canSubmit: boolean;
    selectedYear: number;
    selectedMonth: number;
    selectedCollector: number | null;
    myBalance: {
        available: number;
        available_count: number;
        pending: number;
        pending_count: number;
    };
    myPayments: DepositPayment[];
    balances: Balance[];
    pending: Deposit[];
    history: Deposit[];
    canRequestCancellation: boolean;
    canReviewCancellations: boolean;
    cancellationRequests: PaymentCancellation[];
    collectorOptions: { id: number; name: string }[];
}>();

/* ---------- Cancellation requests (collector/sales → admin) ---------- */

const page = usePage();
const currentUserId = computed(() => page.props.auth.user?.id ?? null);

const requestedPaymentIds = computed(
    () =>
        new Set(
            props.cancellationRequests
                .filter((request) => request.status === 'pending')
                .map((request) => request.payment_id),
        ),
);

/** Only the one who recorded a payment can ask for it to be cancelled. */
function canRequestCancellationFor(payment: DepositPayment): boolean {
    return (
        props.canRequestCancellation &&
        payment.method !== 'midtrans' &&
        payment.collector_id !== null &&
        payment.collector_id === currentUserId.value
    );
}

const cancellationTarget = ref<DepositPayment | null>(null);
const cancellationOpen = ref(false);

function openCancellation(payment: DepositPayment) {
    cancellationTarget.value = payment;
    cancellationOpen.value = true;
}

const expandedHistory = ref<number | null>(null);

function toggleHistory(id: number) {
    expandedHistory.value = expandedHistory.value === id ? null : id;
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Setoran', href: depositsIndex() }],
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

const ALL = 'all';

const periodLabel = computed(
    () => `${monthNames[props.selectedMonth - 1]} ${props.selectedYear}`,
);

const yearOptions = computed(() => {
    const current = new Date().getFullYear();

    return Array.from({ length: 4 }, (_, index) => current - index);
});

function goTo(changes: {
    year?: number;
    month?: number;
    collector?: number | null;
}) {
    const collector =
        'collector' in changes ? changes.collector : props.selectedCollector;

    router.get(
        depositsIndex().url,
        {
            year: String(changes.year ?? props.selectedYear),
            month: String(changes.month ?? props.selectedMonth),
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

function periodOf(payment: DepositPayment): string {
    return payment.period_month && payment.period_year
        ? formatPeriod(payment.period_month, payment.period_year)
        : '-';
}

function methodLabel(method: string): string {
    return method === 'transfer' ? 'Transfer' : 'Tunai';
}

function showFirstError(errors: Record<string, string>) {
    toast.error(
        Object.values(errors)[0] ?? 'Gagal menyimpan, silakan coba lagi.',
    );
}

/* ---------- Totals (reviewer) ---------- */

const heldTotal = computed(() =>
    props.balances.reduce((sum, row) => sum + row.total, 0),
);

const pendingTotal = computed(() =>
    props.pending.reduce((sum, deposit) => sum + deposit.amount, 0),
);

const approvedThisPeriod = computed(() =>
    props.history
        .filter((deposit) => deposit.status === 'approved')
        .reduce((sum, deposit) => sum + deposit.amount, 0),
);

/* ---------- Submit a setoran (collector) ---------- */

const selectedIds = ref<Set<number>>(new Set());

watch(
    () => props.myPayments,
    (payments) => {
        selectedIds.value = new Set(payments.map((payment) => payment.id));
    },
    { immediate: true },
);

const selectedPayments = computed(() =>
    props.myPayments.filter((payment) => selectedIds.value.has(payment.id)),
);

const selectedTotal = computed(() =>
    selectedPayments.value.reduce((sum, payment) => sum + payment.amount, 0),
);

const allSelected = computed(
    () =>
        props.myPayments.length > 0 &&
        selectedIds.value.size === props.myPayments.length,
);

function toggleAll(checked: boolean) {
    selectedIds.value = new Set(
        checked ? props.myPayments.map((payment) => payment.id) : [],
    );
}

function togglePayment(id: number, checked: boolean) {
    const next = new Set(selectedIds.value);

    if (checked) {
        next.add(id);
    } else {
        next.delete(id);
    }

    selectedIds.value = next;
}

const submitForm = useForm<{
    payment_ids: number[];
    method: 'transfer' | 'cash';
    expected_total: number;
    proof: File | null;
    notes: string;
}>({
    payment_ids: [],
    method: 'transfer',
    expected_total: 0,
    proof: null,
    notes: '',
});

/** Bumped to remount (and so clear) the file input. */
const proofInputKey = ref(0);
const proofPreview = ref<string | null>(null);

function onProofChange(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    submitForm.proof = file;

    if (proofPreview.value) {
        URL.revokeObjectURL(proofPreview.value);
    }

    proofPreview.value = file ? URL.createObjectURL(file) : null;
}

function resetProof() {
    submitForm.proof = null;

    if (proofPreview.value) {
        URL.revokeObjectURL(proofPreview.value);
    }

    proofPreview.value = null;

    proofInputKey.value++;
}

/** Form first, then a read-only review before it is sent. */
const depositReviewOpen = ref(false);

function openDepositReview() {
    if (selectedPayments.value.length === 0) {
        toast.error('Pilih minimal satu pembayaran yang disetor.');

        return;
    }

    if (submitForm.method === 'transfer' && !submitForm.proof) {
        submitForm.setError('proof', 'Unggah foto/screenshot bukti transfer.');

        return;
    }

    submitForm.clearErrors();
    depositReviewOpen.value = true;
}

function submitDeposit() {
    submitForm
        .transform((data) => ({
            ...data,
            payment_ids: selectedPayments.value.map((payment) => payment.id),
            expected_total: selectedTotal.value,
        }))
        .post(CashDepositController.submit.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                depositReviewOpen.value = false;
                submitForm.reset('notes');
                resetProof();
            },
            onError: () => {
                // Close the review so the message shows next to its field.
                depositReviewOpen.value = false;
            },
        });
}

/* ---------- Review (boss) ---------- */

const expandedDeposit = ref<number | null>(null);

function toggleDeposit(id: number) {
    expandedDeposit.value = expandedDeposit.value === id ? null : id;
}

const busyDeposit = ref<number | null>(null);

async function approve(deposit: Deposit) {
    if (
        !(await confirmAction({
            title: `Terima setoran ${deposit.collector_name}?`,
            description: `${formatRupiah(deposit.amount)} dari ${deposit.payments_count} pembayaran. Pastikan uangnya sudah masuk ke rekening/kas kantor dan jumlahnya cocok dengan bukti.`,
            confirmLabel: `Terima ${formatRupiah(deposit.amount)}`,
        }))
    ) {
        return;
    }

    busyDeposit.value = deposit.id;
    router.patch(
        CashDepositController.approve.url(deposit.id),
        {},
        {
            preserveScroll: true,
            onError: showFirstError,
            onFinish: () => (busyDeposit.value = null),
        },
    );
}

const rejectTarget = ref<Deposit | null>(null);
const rejectOpen = ref(false);
const rejectForm = useForm({ reason: '' });

function openReject(deposit: Deposit) {
    rejectTarget.value = deposit;
    rejectForm.reset();
    rejectForm.clearErrors();
    rejectOpen.value = true;
}

function submitReject() {
    if (!rejectTarget.value) {
        return;
    }

    rejectForm.patch(CashDepositController.reject.url(rejectTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            rejectOpen.value = false;
        },
    });
}

async function cancel(deposit: Deposit) {
    if (
        !(await confirmAction({
            title: 'Batalkan setoran ini?',
            description: `${formatRupiah(deposit.amount)} kembali ke saldo Anda dan bisa disetor ulang.`,
            confirmLabel: 'Batalkan setoran',
            destructive: true,
        }))
    ) {
        return;
    }

    busyDeposit.value = deposit.id;
    router.delete(CashDepositController.cancel.url(deposit.id), {
        preserveScroll: true,
        onError: showFirstError,
        onFinish: () => (busyDeposit.value = null),
    });
}

async function receiveCash(row: Balance) {
    if (
        !(await confirmAction({
            title: `Terima tunai dari ${row.collector_name}?`,
            description: `${formatRupiah(row.available)} dari ${row.available_count} pembayaran yang belum disetor. Pakai ini hanya jika uangnya diserahkan langsung ke Anda dan jumlahnya cocok.`,
            confirmLabel: `Terima ${formatRupiah(row.available)}`,
        }))
    ) {
        return;
    }

    router.post(
        CashDepositController.store.url(row.collector_id),
        { expected_total: row.available },
        { preserveScroll: true, onError: showFirstError },
    );
}

const statusMeta = {
    pending: {
        label: 'Menunggu',
        icon: Hourglass,
        class: 'border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    },
    approved: {
        label: 'Diterima',
        icon: CheckCircle2,
        class: 'border-emerald-500/50 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    rejected: {
        label: 'Ditolak',
        icon: XCircle,
        class: 'border-destructive/50 bg-destructive/10 text-destructive',
    },
} as const;
</script>

<template>
    <Head title="Setoran" />

    <div class="flex flex-col gap-6 p-4">
        <div>
            <h1 class="text-lg font-semibold">Setoran</h1>
            <p class="text-sm text-muted-foreground">
                <template v-if="canReview">
                    Saldo yang masih dipegang tiap kolektor (tunai dan transfer
                    client ke rekening kolektor), setoran yang menunggu
                    verifikasi, dan riwayatnya.
                </template>
                <template v-else>
                    Uang yang Anda terima dari client (tunai atau transfer ke
                    rekening Anda) wajib disetor ke kantor. Pilih pembayaran,
                    unggah bukti transfer, lalu tunggu verifikasi.
                </template>
            </p>
        </div>

        <!-- KPIs -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <template v-if="canReview">
                <KpiCard
                    label="Dipegang Semua Kolektor"
                    :value="formatRupiah(heldTotal)"
                    :icon="Users"
                    :hint="`${balances.length} kolektor masih memegang uang`"
                />
                <KpiCard
                    label="Menunggu Verifikasi"
                    :value="formatRupiah(pendingTotal)"
                    :icon="Hourglass"
                    :hint="`${pending.length} setoran perlu dicek`"
                />
                <KpiCard
                    label="Diterima"
                    :value="formatRupiah(approvedThisPeriod)"
                    :icon="Landmark"
                    :hint="`Setoran diterima ${periodLabel}`"
                />
            </template>
            <template v-if="canSubmit">
                <KpiCard
                    label="Saldo Saya Belum Disetor"
                    :value="formatRupiah(myBalance.available)"
                    :icon="Wallet"
                    :hint="`${myBalance.available_count} pembayaran`"
                />
                <KpiCard
                    v-if="!canReview"
                    label="Setoran Saya Menunggu"
                    :value="formatRupiah(myBalance.pending)"
                    :icon="Hourglass"
                    :hint="`${myBalance.pending_count} pembayaran sedang diverifikasi`"
                />
            </template>
        </div>

        <!-- Submit a setoran -->
        <section
            v-if="canSubmit && myPayments.length > 0"
            class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
            aria-labelledby="setor-heading"
        >
            <h2
                id="setor-heading"
                class="flex items-center gap-1.5 text-sm font-semibold"
            >
                <Send class="size-4" />
                Setor ke Kantor
            </h2>
            <p class="mt-1 text-xs text-muted-foreground">
                Transfer uangnya ke rekening kantor, lalu pilih pembayaran yang
                Anda setor dan unggah bukti transfernya.
            </p>

            <form
                class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]"
                @submit.prevent="openDepositReview"
            >
                <div
                    class="overflow-hidden rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
                >
                    <div class="max-h-96 overflow-auto">
                        <table class="w-full text-xs">
                            <thead
                                class="sticky top-0 bg-muted text-left text-muted-foreground"
                            >
                                <tr>
                                    <th class="w-8 px-3 py-2">
                                        <Checkbox
                                            :model-value="allSelected"
                                            aria-label="Pilih semua"
                                            @update:model-value="
                                                (v) => toggleAll(v === true)
                                            "
                                        />
                                    </th>
                                    <th class="px-2 py-2 font-medium">
                                        Diterima
                                    </th>
                                    <th class="px-2 py-2 font-medium">
                                        Pelanggan
                                    </th>
                                    <th class="px-2 py-2 font-medium">Cara</th>
                                    <th
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Jumlah
                                    </th>
                                    <th
                                        v-if="canRequestCancellation"
                                        class="px-3 py-2"
                                    >
                                        <span class="sr-only">Aksi</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="payment in myPayments"
                                    :key="payment.id"
                                    class="cursor-pointer border-t border-sidebar-border/70 hover:bg-muted/40 dark:border-sidebar-border"
                                    @click="
                                        togglePayment(
                                            payment.id,
                                            !selectedIds.has(payment.id),
                                        )
                                    "
                                >
                                    <td class="px-3 py-2" @click.stop>
                                        <Checkbox
                                            :model-value="
                                                selectedIds.has(payment.id)
                                            "
                                            :aria-label="`Pilih ${payment.client}`"
                                            @update:model-value="
                                                (v) =>
                                                    togglePayment(
                                                        payment.id,
                                                        v === true,
                                                    )
                                            "
                                        />
                                    </td>
                                    <td class="px-2 py-2 whitespace-nowrap">
                                        {{ formatDate(payment.paid_at) }}
                                    </td>
                                    <td class="px-2 py-2">
                                        {{ payment.client }}
                                        <span
                                            class="block text-muted-foreground"
                                        >
                                            {{ periodOf(payment) }}
                                            <template v-if="payment.village">
                                                · {{ payment.village }}
                                            </template>
                                        </span>
                                    </td>
                                    <td class="px-2 py-2">
                                        {{ methodLabel(payment.method) }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right font-medium tabular-nums"
                                    >
                                        {{ formatRupiah(payment.amount) }}
                                    </td>
                                    <td
                                        v-if="canRequestCancellation"
                                        class="px-3 py-2 text-right"
                                        @click.stop
                                    >
                                        <PaymentCancelAction
                                            v-if="
                                                canRequestCancellationFor(
                                                    payment,
                                                )
                                            "
                                            :is-requested="
                                                requestedPaymentIds.has(
                                                    payment.id,
                                                )
                                            "
                                            @request="openCancellation(payment)"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        class="flex items-center justify-between border-t bg-muted/30 px-3 py-2 text-sm font-medium"
                    >
                        <span>
                            {{ selectedPayments.length }} dari
                            {{ myPayments.length }} dipilih
                        </span>
                        <span class="tabular-nums">
                            {{ formatRupiah(selectedTotal) }}
                        </span>
                    </div>
                </div>

                <div class="flex flex-col gap-4">
                    <div class="grid gap-2">
                        <Label>Cara setor</Label>
                        <div class="grid grid-cols-2 gap-2" role="radiogroup">
                            <Button
                                v-for="option in [
                                    { value: 'transfer', label: 'Transfer' },
                                    { value: 'cash', label: 'Tunai langsung' },
                                ] as const"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    submitForm.method === option.value
                                "
                                :variant="
                                    submitForm.method === option.value
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="submitForm.method = option.value"
                            >
                                {{ option.label }}
                            </Button>
                        </div>
                        <InputError :message="submitForm.errors.method" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="proof">
                            Bukti transfer
                            <span
                                v-if="submitForm.method === 'cash'"
                                class="font-normal text-muted-foreground"
                            >
                                (opsional)
                            </span>
                        </Label>
                        <Input
                            id="proof"
                            :key="proofInputKey"
                            type="file"
                            accept="image/*"
                            @change="onProofChange"
                        />
                        <img
                            v-if="proofPreview"
                            :src="proofPreview"
                            alt="Pratinjau bukti transfer"
                            class="max-h-48 w-fit rounded-md border object-contain"
                        />
                        <InputError :message="submitForm.errors.proof" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="notes">
                            Catatan
                            <span class="font-normal text-muted-foreground">
                                (opsional)
                            </span>
                        </Label>
                        <Input
                            id="notes"
                            v-model="submitForm.notes"
                            placeholder="Mis. transfer dari BCA a.n. Budi"
                        />
                        <InputError :message="submitForm.errors.notes" />
                    </div>

                    <InputError
                        :message="
                            submitForm.errors.payment_ids ??
                            submitForm.errors.expected_total
                        "
                    />

                    <Button
                        type="submit"
                        :disabled="
                            submitForm.processing ||
                            selectedPayments.length === 0
                        "
                    >
                        Periksa &amp; Setor {{ formatRupiah(selectedTotal) }}
                    </Button>
                </div>
            </form>
        </section>
        <p
            v-else-if="canSubmit && !canReview"
            class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
        >
            Tidak ada uang yang perlu disetor saat ini.
        </p>

        <!-- Balance per collector -->
        <section
            v-if="canReview"
            class="overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
        >
            <div class="p-4 pb-3">
                <h2 class="flex items-center gap-1.5 text-sm font-semibold">
                    <Wallet class="size-4" />
                    Saldo per Kolektor
                </h2>
                <p class="text-xs text-muted-foreground">
                    Uang client yang masih di tangan kolektor (tunai + transfer
                    ke rekening kolektor), semua periode.
                </p>
            </div>
            <p
                v-if="balances.length === 0"
                class="px-4 pb-4 text-sm text-muted-foreground"
            >
                Tidak ada uang yang dipegang kolektor. Semua sudah disetor.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="border-y bg-muted/40 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2 font-medium">Kolektor</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Belum Disetor
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Menunggu Verifikasi
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Total Dipegang
                            </th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="row in balances" :key="row.collector_id">
                            <td class="px-4 py-2.5 font-medium">
                                {{ row.collector_name }}
                                <span
                                    v-if="row.oldest_paid_at"
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    tertua {{ formatDate(row.oldest_paid_at) }}
                                    <span
                                        v-if="daysSince(row.oldest_paid_at) > 3"
                                        class="font-medium text-destructive"
                                    >
                                        ({{ daysSince(row.oldest_paid_at) }}
                                        hari)
                                    </span>
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ formatRupiah(row.available) }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.available_count }} pembayaran
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ formatRupiah(row.pending) }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.pending_count }} pembayaran
                                </span>
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-semibold tabular-nums"
                            >
                                {{ formatRupiah(row.total) }}
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <Button
                                    v-if="row.available > 0"
                                    size="sm"
                                    variant="outline"
                                    @click="receiveCash(row)"
                                >
                                    <Banknote class="size-4" />
                                    Terima Tunai
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Pending verification -->
        <section
            class="rounded-xl border border-amber-500/40 bg-amber-500/5 p-4"
            aria-labelledby="pending-heading"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2
                        id="pending-heading"
                        class="flex items-center gap-1.5 text-sm font-semibold"
                    >
                        <Hourglass class="size-4" />
                        Menunggu Verifikasi
                    </h2>
                    <p class="mt-1 text-xs text-muted-foreground">
                        <template v-if="canReview">
                            Cocokkan bukti transfer dengan mutasi rekening
                            kantor, lalu terima atau tolak.
                        </template>
                        <template v-else>
                            Setoran Anda yang belum dicek kantor. Selama belum
                            dicek, Anda masih bisa membatalkannya.
                        </template>
                    </p>
                </div>
                <span class="text-lg font-semibold tabular-nums">
                    {{ formatRupiah(pendingTotal) }}
                </span>
            </div>

            <ul v-if="pending.length > 0" class="mt-3 flex flex-col gap-2">
                <li
                    v-for="deposit in pending"
                    :key="deposit.id"
                    class="rounded-lg border border-sidebar-border/70 bg-background dark:border-sidebar-border"
                >
                    <div class="flex flex-wrap items-start gap-3 p-3">
                        <a
                            v-if="deposit.proof_url"
                            :href="deposit.proof_url"
                            target="_blank"
                            rel="noopener"
                            class="shrink-0"
                            title="Buka bukti transfer"
                        >
                            <img
                                :src="deposit.proof_url"
                                alt="Bukti transfer"
                                class="size-20 rounded-md border object-cover"
                                loading="lazy"
                            />
                        </a>
                        <div
                            v-else
                            class="flex size-20 shrink-0 items-center justify-center rounded-md border border-dashed text-muted-foreground"
                            title="Tanpa bukti"
                        >
                            <ImageIcon class="size-6" />
                        </div>

                        <div class="min-w-0 flex-1 text-sm">
                            <p class="font-medium">
                                {{ deposit.collector_name }}
                                <Badge variant="outline" class="ml-1">
                                    {{ methodLabel(deposit.method) }}
                                </Badge>
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <Clock class="inline size-3" />
                                {{ formatDateTime(deposit.submitted_at) }} ·
                                {{ deposit.payments_count }} pembayaran
                            </p>
                            <p v-if="deposit.notes" class="mt-1 text-xs">
                                “{{ deposit.notes }}”
                            </p>
                            <button
                                type="button"
                                class="mt-1 flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                                :aria-expanded="expandedDeposit === deposit.id"
                                @click="toggleDeposit(deposit.id)"
                            >
                                <ChevronDown
                                    class="size-3 transition-transform"
                                    :class="{
                                        'rotate-180':
                                            expandedDeposit === deposit.id,
                                    }"
                                />
                                Rincian pembayaran
                            </button>
                        </div>

                        <div class="flex flex-col items-end gap-2">
                            <span class="text-base font-semibold tabular-nums">
                                {{ formatRupiah(deposit.amount) }}
                            </span>
                            <div class="flex gap-2">
                                <template v-if="canReview">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        :disabled="busyDeposit === deposit.id"
                                        @click="openReject(deposit)"
                                    >
                                        Tolak
                                    </Button>
                                    <Button
                                        size="sm"
                                        :disabled="busyDeposit === deposit.id"
                                        @click="approve(deposit)"
                                    >
                                        <Spinner
                                            v-if="busyDeposit === deposit.id"
                                        />
                                        Terima
                                    </Button>
                                </template>
                                <Button
                                    v-else
                                    size="sm"
                                    variant="outline"
                                    :disabled="busyDeposit === deposit.id"
                                    @click="cancel(deposit)"
                                >
                                    Batalkan
                                </Button>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="expandedDeposit === deposit.id"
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
                                    <th class="px-3 py-2 font-medium">Cara</th>
                                    <th class="px-3 py-2 font-medium">
                                        Catatan
                                    </th>
                                    <th
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Jumlah
                                    </th>
                                    <th
                                        v-if="canRequestCancellation"
                                        class="px-3 py-2"
                                    >
                                        <span class="sr-only">Aksi</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="payment in deposit.payments"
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
                                        {{ periodOf(payment) }}
                                    </td>
                                    <td class="px-3 py-2">
                                        {{ methodLabel(payment.method) }}
                                    </td>
                                    <td class="px-3 py-2 text-muted-foreground">
                                        {{ payment.reference ?? '-' }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right font-medium tabular-nums"
                                    >
                                        {{ formatRupiah(payment.amount) }}
                                    </td>
                                    <td
                                        v-if="canRequestCancellation"
                                        class="px-3 py-2 text-right"
                                    >
                                        <PaymentCancelAction
                                            v-if="
                                                canRequestCancellationFor(
                                                    payment,
                                                )
                                            "
                                            :is-requested="
                                                requestedPaymentIds.has(
                                                    payment.id,
                                                )
                                            "
                                            @request="openCancellation(payment)"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </li>
            </ul>
            <p v-else class="mt-3 text-sm text-muted-foreground">
                Tidak ada setoran yang menunggu verifikasi.
            </p>
        </section>

        <PaymentCancellationPanel
            v-if="canReviewCancellations || cancellationRequests.length > 0"
            :requests="cancellationRequests"
            :can-review="canReviewCancellations"
        />

        <!-- History -->
        <section
            class="overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
        >
            <div
                class="flex flex-wrap items-start justify-between gap-3 p-4 pb-3"
            >
                <div>
                    <h2 class="flex items-center gap-1.5 text-sm font-medium">
                        <History class="size-4 text-muted-foreground" />
                        Riwayat Setoran · {{ periodLabel }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Setoran yang sudah diterima atau ditolak, menurut
                        tanggal verifikasi.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Select v-model="monthModel">
                        <SelectTrigger class="w-36" aria-label="Bulan">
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
                        <SelectTrigger class="w-24" aria-label="Tahun">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="year in yearOptions"
                                :key="year"
                                :value="String(year)"
                            >
                                {{ year }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-if="canReview" v-model="collectorModel">
                        <SelectTrigger class="w-44" aria-label="Kolektor">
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
            </div>
            <p
                v-if="history.length === 0"
                class="px-4 pb-4 text-sm text-muted-foreground"
            >
                Belum ada setoran yang diverifikasi pada {{ periodLabel }}.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="border-y bg-muted/40 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2 font-medium">Status</th>
                            <th class="px-3 py-2 font-medium">Kolektor</th>
                            <th class="px-3 py-2 font-medium">Dikirim</th>
                            <th class="px-3 py-2 font-medium">Diverifikasi</th>
                            <th class="px-3 py-2 font-medium">Bukti</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Jumlah
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <template v-for="deposit in history" :key="deposit.id">
                            <tr>
                                <td class="px-4 py-2.5">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            statusMeta[deposit.status].class
                                        "
                                    >
                                        <component
                                            :is="
                                                statusMeta[deposit.status].icon
                                            "
                                            class="size-3"
                                        />
                                        {{ statusMeta[deposit.status].label }}
                                    </Badge>
                                    <span
                                        v-if="deposit.review_note"
                                        class="mt-1 block max-w-56 text-xs text-muted-foreground"
                                    >
                                        {{ deposit.review_note }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 font-medium">
                                    {{ deposit.collector_name }}
                                    <span
                                        class="block text-xs font-normal text-muted-foreground"
                                    >
                                        {{ methodLabel(deposit.method) }}
                                        <template v-if="deposit.notes">
                                            · {{ deposit.notes }}
                                        </template>
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    {{ formatDateTime(deposit.submitted_at) }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <template v-if="deposit.reviewed_at">
                                        {{
                                            formatDateTime(deposit.reviewed_at)
                                        }}
                                        <span
                                            class="block text-xs text-muted-foreground"
                                        >
                                            oleh
                                            {{ deposit.reviewer_name ?? '-' }}
                                        </span>
                                    </template>
                                </td>
                                <td class="px-3 py-2.5">
                                    <a
                                        v-if="deposit.proof_url"
                                        :href="deposit.proof_url"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex items-center gap-1 text-xs text-primary underline-offset-4 hover:underline"
                                    >
                                        <ImageIcon class="size-3.5" />
                                        Lihat
                                    </a>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                        >-</span
                                    >
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums">
                                    <span class="font-medium">{{
                                        formatRupiah(deposit.amount)
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{ deposit.payments_count }} pembayaran
                                    </span>
                                    <button
                                        v-if="deposit.payments.length > 0"
                                        type="button"
                                        class="mt-0.5 inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                                        :aria-expanded="
                                            expandedHistory === deposit.id
                                        "
                                        @click="toggleHistory(deposit.id)"
                                    >
                                        <ChevronDown
                                            class="size-3 transition-transform"
                                            :class="{
                                                'rotate-180':
                                                    expandedHistory ===
                                                    deposit.id,
                                            }"
                                        />
                                        Rincian
                                    </button>
                                </td>
                            </tr>
                            <tr
                                v-if="expandedHistory === deposit.id"
                                class="bg-muted/20"
                            >
                                <td colspan="6" class="px-4 py-2">
                                    <table class="w-full text-xs">
                                        <tbody>
                                            <tr
                                                v-for="payment in deposit.payments"
                                                :key="payment.id"
                                                class="border-t border-sidebar-border/70 first:border-t-0 dark:border-sidebar-border"
                                            >
                                                <td
                                                    class="py-1.5 pr-3 whitespace-nowrap"
                                                >
                                                    {{
                                                        formatDateTime(
                                                            payment.paid_at,
                                                        )
                                                    }}
                                                </td>
                                                <td class="py-1.5 pr-3">
                                                    {{ payment.client }}
                                                    <span
                                                        class="text-muted-foreground"
                                                    >
                                                        ·
                                                        {{ periodOf(payment) }}
                                                    </span>
                                                </td>
                                                <td class="py-1.5 pr-3">
                                                    {{
                                                        methodLabel(
                                                            payment.method,
                                                        )
                                                    }}
                                                </td>
                                                <td
                                                    class="py-1.5 pr-3 text-right font-medium tabular-nums"
                                                >
                                                    {{
                                                        formatRupiah(
                                                            payment.amount,
                                                        )
                                                    }}
                                                </td>
                                                <td
                                                    v-if="
                                                        canRequestCancellation
                                                    "
                                                    class="py-1.5 text-right"
                                                >
                                                    <PaymentCancelAction
                                                        v-if="
                                                            canRequestCancellationFor(
                                                                payment,
                                                            )
                                                        "
                                                        :is-requested="
                                                            requestedPaymentIds.has(
                                                                payment.id,
                                                            )
                                                        "
                                                        @request="
                                                            openCancellation(
                                                                payment,
                                                            )
                                                        "
                                                    />
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Reject dialog -->
        <Dialog v-model:open="rejectOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Tolak setoran</DialogTitle>
                    <DialogDescription v-if="rejectTarget">
                        {{ rejectTarget.collector_name }} ·
                        {{ formatRupiah(rejectTarget.amount) }}. Pembayarannya
                        kembali ke saldo kolektor dan bisa disetor ulang.
                    </DialogDescription>
                </DialogHeader>
                <form class="grid gap-2" @submit.prevent="submitReject">
                    <Label for="reject-reason">Alasan</Label>
                    <Input
                        id="reject-reason"
                        v-model="rejectForm.reason"
                        placeholder="Mis. dana belum masuk / nominal tidak sesuai"
                        autofocus
                    />
                    <InputError
                        :message="
                            rejectForm.errors.reason ??
                            (rejectForm.errors as Record<string, string>)
                                .deposit
                        "
                    />
                    <DialogFooter class="mt-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                Batal
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="rejectForm.processing"
                        >
                            <Spinner v-if="rejectForm.processing" />
                            Tolak Setoran
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Review a setoran before sending it -->
        <Dialog v-model:open="depositReviewOpen">
            <DialogContent class="sm:max-w-lg">
                <form class="space-y-4" @submit.prevent="submitDeposit">
                    <DialogHeader>
                        <DialogTitle>Periksa Setoran</DialogTitle>
                        <DialogDescription>
                            Pastikan pembayaran, jumlah, dan bukti sudah benar
                            sebelum dikirim ke kantor.
                        </DialogDescription>
                    </DialogHeader>

                    <dl
                        class="grid grid-cols-3 gap-x-3 gap-y-1.5 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
                    >
                        <dt class="text-muted-foreground">Cara setor</dt>
                        <dd class="col-span-2">
                            {{
                                submitForm.method === 'transfer'
                                    ? 'Transfer'
                                    : 'Tunai langsung'
                            }}
                        </dd>
                        <template v-if="submitForm.notes">
                            <dt class="text-muted-foreground">Catatan</dt>
                            <dd class="col-span-2 wrap-break-word">
                                {{ submitForm.notes }}
                            </dd>
                        </template>
                        <template v-if="proofPreview">
                            <dt class="text-muted-foreground">Bukti</dt>
                            <dd class="col-span-2">
                                <img
                                    :src="proofPreview"
                                    alt="Bukti transfer"
                                    class="max-h-32 w-fit rounded-md border object-contain"
                                />
                            </dd>
                        </template>
                    </dl>

                    <div>
                        <p class="mb-1.5 text-sm font-medium">
                            {{ selectedPayments.length }} pembayaran disetor
                        </p>
                        <div
                            class="max-h-56 divide-y divide-sidebar-border/70 overflow-auto rounded-md border border-sidebar-border/70 text-xs dark:divide-sidebar-border dark:border-sidebar-border"
                        >
                            <div
                                v-for="payment in selectedPayments"
                                :key="payment.id"
                                class="flex items-center justify-between gap-3 px-3 py-1.5"
                            >
                                <span class="min-w-0">
                                    <span class="font-medium">
                                        {{ payment.client }}
                                    </span>
                                    <span class="text-muted-foreground">
                                        · {{ periodOf(payment) }} ·
                                        {{ methodLabel(payment.method) }}
                                    </span>
                                </span>
                                <span class="shrink-0 tabular-nums">
                                    {{ formatRupiah(payment.amount) }}
                                </span>
                            </div>
                        </div>
                        <div
                            class="mt-1.5 flex items-center justify-between rounded-md bg-muted/50 px-3 py-1.5 text-sm font-semibold"
                        >
                            <span>Total</span>
                            <span class="tabular-nums">
                                {{ formatRupiah(selectedTotal) }}
                            </span>
                        </div>
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button
                                type="button"
                                variant="secondary"
                                :disabled="submitForm.processing"
                            >
                                Ubah
                            </Button>
                        </DialogClose>
                        <Button type="submit" :disabled="submitForm.processing">
                            <Spinner v-if="submitForm.processing" />
                            Konfirmasi &amp; Setor
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <RequestPaymentCancellationDialog
            v-model:open="cancellationOpen"
            :payment="cancellationTarget"
        />
    </div>
</template>
