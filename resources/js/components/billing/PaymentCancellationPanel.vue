<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Ban, CheckCircle2, Hourglass, XCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import PaymentCancellationController from '@/actions/App/Http/Controllers/Billing/PaymentCancellationController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { formatPeriod, formatRupiah } from '@/lib/format';

export type DepositStatus = 'held' | 'pending' | 'deposited';

export type PaymentCancellation = {
    id: number;
    payment_id: number | null;
    requested_by: number | null;
    requester_name: string;
    reason: string;
    snapshot: {
        client: string;
        period_month: number | null;
        period_year: number | null;
        method: string;
        amount: number;
        paid_at: string;
        collector: string | null;
        deposit_status: DepositStatus;
    };
    /** Where the money is now; null once the payment is gone. */
    deposit_status: DepositStatus | null;
    status: 'pending' | 'approved' | 'rejected';
    requested_at: string;
    reviewer_name: string | null;
    reviewed_at: string | null;
    review_note: string | null;
};

const props = defineProps<{
    requests: PaymentCancellation[];
    /** An admin who carries cancellations out (sees everyone's). */
    canReview: boolean;
}>();

const pendingCount = computed(
    () => props.requests.filter((r) => r.status === 'pending').length,
);

const depositLabel: Record<DepositStatus, string> = {
    held: 'Belum disetor',
    pending: 'Dalam setoran (menunggu verifikasi)',
    deposited: 'Sudah disetor ke kantor',
};

const statusMeta = {
    pending: {
        label: 'Menunggu admin',
        icon: Hourglass,
        class: 'border-amber-500/50 text-amber-700 dark:text-amber-400',
    },
    approved: {
        label: 'Dibatalkan',
        icon: CheckCircle2,
        class: 'border-green-600/50 text-green-700 dark:text-green-400',
    },
    rejected: {
        label: 'Ditolak',
        icon: XCircle,
        class: 'border-red-600/50 text-red-700 dark:text-red-400',
    },
} as const;

function periodOf(request: PaymentCancellation): string {
    const { period_month: month, period_year: year } = request.snapshot;

    return month && year ? formatPeriod(month, year) : '-';
}

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}

/* ---------- Approve (admin) ---------- */

const busyId = ref<number | null>(null);
const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

async function approve(request: PaymentCancellation) {
    const deposited = request.deposit_status === 'deposited';

    if (
        !(await confirmAction({
            title: `Batalkan pembayaran ${request.snapshot.client} (${periodOf(request)})?`,
            description: `${formatRupiah(request.snapshot.amount)} dihapus: tagihannya kembali belum lunas dan komisi yang belum cair dibatalkan.${deposited ? ' Pembayaran ini sudah disetor, jadi total setorannya ikut dikurangi; pengembalian uangnya diurus di luar sistem.' : ''}`,
            confirmLabel: 'Setujui & Batalkan',
            destructive: true,
        }))
    ) {
        return;
    }

    withConfirmedPassword(() => {
        busyId.value = request.id;
        router.patch(
            PaymentCancellationController.approve.url(request.id),
            {},
            {
                preserveScroll: true,
                onError: (errors) =>
                    toast.error(
                        Object.values(errors)[0] ??
                            'Gagal membatalkan pembayaran.',
                    ),
                onFinish: () => (busyId.value = null),
            },
        );
    });
}

/* ---------- Reject (admin) ---------- */

const rejectTarget = ref<PaymentCancellation | null>(null);
const rejectOpen = ref(false);
const rejectForm = useForm({ note: '' });

function openReject(request: PaymentCancellation) {
    rejectTarget.value = request;
    rejectForm.reset();
    rejectForm.clearErrors();
    rejectOpen.value = true;
}

function submitReject() {
    if (!rejectTarget.value) {
        return;
    }

    rejectForm.patch(
        PaymentCancellationController.reject.url(rejectTarget.value.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                rejectOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <section
        class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
        aria-labelledby="cancellation-heading"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2
                    id="cancellation-heading"
                    class="flex items-center gap-1.5 text-sm font-semibold"
                >
                    <Ban class="size-4" />
                    Pengajuan Pembatalan Pembayaran
                    <Badge
                        v-if="pendingCount > 0"
                        variant="outline"
                        :class="statusMeta.pending.class"
                    >
                        {{ pendingCount }} menunggu
                    </Badge>
                </h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    <template v-if="canReview">
                        Kolektor &amp; sales minta pembayaran yang salah input
                        dibatalkan. Setujui untuk menghapusnya (invoice, komisi
                        &amp; setoran ikut disesuaikan) atau tolak dengan
                        alasan.
                    </template>
                    <template v-else>
                        Pengajuan Anda. Pembayaran baru batal setelah disetujui
                        admin.
                    </template>
                </p>
            </div>
        </div>

        <ul v-if="requests.length > 0" class="mt-3 flex flex-col gap-2">
            <li
                v-for="request in requests"
                :key="request.id"
                class="flex flex-wrap items-start gap-3 rounded-lg border border-sidebar-border/70 bg-background p-3 text-sm dark:border-sidebar-border"
            >
                <div class="min-w-0 flex-1">
                    <p class="font-medium">
                        {{ request.snapshot.client }}
                        <span class="font-normal text-muted-foreground">
                            · {{ periodOf(request) }} ·
                            {{
                                request.snapshot.method === 'transfer'
                                    ? 'Transfer'
                                    : 'Tunai'
                            }}
                        </span>
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Diajukan {{ request.requester_name }} ·
                        {{ formatDateTime(request.requested_at) }}
                        <template v-if="request.deposit_status">
                            · {{ depositLabel[request.deposit_status] }}
                        </template>
                    </p>
                    <p class="mt-1 text-xs">“{{ request.reason }}”</p>
                    <p
                        v-if="request.status !== 'pending'"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{ statusMeta[request.status].label }} oleh
                        {{ request.reviewer_name ?? '-' }}
                        <template v-if="request.reviewed_at">
                            · {{ formatDateTime(request.reviewed_at) }}
                        </template>
                        <template v-if="request.review_note">
                            — {{ request.review_note }}
                        </template>
                    </p>
                </div>

                <div class="flex flex-col items-end gap-2">
                    <span class="font-semibold tabular-nums">
                        {{ formatRupiah(request.snapshot.amount) }}
                    </span>
                    <div
                        v-if="canReview && request.status === 'pending'"
                        class="flex gap-2"
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="busyId === request.id"
                            @click="openReject(request)"
                        >
                            Tolak
                        </Button>
                        <Button
                            size="sm"
                            variant="destructive"
                            :disabled="busyId === request.id"
                            @click="approve(request)"
                        >
                            <Spinner v-if="busyId === request.id" />
                            Setujui
                        </Button>
                    </div>
                    <Badge
                        v-else
                        variant="outline"
                        :class="statusMeta[request.status].class"
                    >
                        <component
                            :is="statusMeta[request.status].icon"
                            class="size-3"
                        />
                        {{ statusMeta[request.status].label }}
                    </Badge>
                </div>
            </li>
        </ul>
        <p v-else class="mt-3 text-sm text-muted-foreground">
            Belum ada pengajuan pembatalan.
        </p>

        <Dialog v-model:open="rejectOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Tolak pengajuan pembatalan</DialogTitle>
                    <DialogDescription v-if="rejectTarget">
                        {{ rejectTarget.snapshot.client }} ·
                        {{ formatRupiah(rejectTarget.snapshot.amount) }}.
                        Pembayarannya tetap tercatat.
                    </DialogDescription>
                </DialogHeader>
                <form class="grid gap-2" @submit.prevent="submitReject">
                    <Label for="cancellation-reject-note">Alasan</Label>
                    <Input
                        id="cancellation-reject-note"
                        v-model="rejectForm.note"
                        placeholder="Mis. pelanggan memang bayar 3 bulan"
                        autofocus
                    />
                    <InputError
                        :message="
                            rejectForm.errors.note ??
                            (rejectForm.errors as Record<string, string>)
                                .cancellation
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
                            Tolak Pengajuan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />
    </section>
</template>
