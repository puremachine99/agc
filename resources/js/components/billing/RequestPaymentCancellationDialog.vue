<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import PaymentCancellationController from '@/actions/App/Http/Controllers/Billing/PaymentCancellationController';
import InputError from '@/components/InputError.vue';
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
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatPeriod, formatRupiah } from '@/lib/format';

export type CancellablePayment = {
    id: number;
    client: string;
    period_month: number | null;
    period_year: number | null;
    method: string;
    amount: number;
    paid_at: string;
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    payment: CancellablePayment | null;
}>();

const form = useForm({ reason: '' });

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
    }
});

function submit() {
    if (!props.payment) {
        return;
    }

    form.post(PaymentCancellationController.store.url(props.payment.id), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <form v-if="payment" class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Ajukan Pembatalan</DialogTitle>
                    <DialogDescription>
                        Admin akan memeriksa lalu membatalkan pembayaran ini.
                        Sampai disetujui, pembayaran tetap tercatat.
                    </DialogDescription>
                </DialogHeader>

                <dl
                    class="grid grid-cols-3 gap-x-3 gap-y-1.5 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
                >
                    <dt class="text-muted-foreground">Pelanggan</dt>
                    <dd class="col-span-2 font-medium">{{ payment.client }}</dd>
                    <dt class="text-muted-foreground">Periode</dt>
                    <dd class="col-span-2">
                        {{
                            payment.period_month && payment.period_year
                                ? formatPeriod(
                                      payment.period_month,
                                      payment.period_year,
                                  )
                                : '-'
                        }}
                    </dd>
                    <dt class="text-muted-foreground">Dicatat</dt>
                    <dd class="col-span-2">
                        {{ formatDateTime(payment.paid_at) }} ·
                        {{
                            payment.method === 'transfer' ? 'Transfer' : 'Tunai'
                        }}
                    </dd>
                    <dt class="text-muted-foreground">Jumlah</dt>
                    <dd class="col-span-2 font-semibold tabular-nums">
                        {{ formatRupiah(payment.amount) }}
                    </dd>
                </dl>

                <div class="grid gap-2">
                    <Label for="cancellation-reason">Alasan</Label>
                    <textarea
                        id="cancellation-reason"
                        v-model="form.reason"
                        rows="3"
                        required
                        placeholder="Mis. salah pilih bulan, pelanggan hanya bayar November"
                        class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                    ></textarea>
                    <InputError :message="form.errors.reason" />
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">Batal</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        Kirim Pengajuan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
