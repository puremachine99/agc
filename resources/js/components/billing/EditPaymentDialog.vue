<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PaymentController from '@/actions/App/Http/Controllers/Billing/PaymentController';
import type { CollectorOption } from '@/components/billing/RecordHistoryDialog.vue';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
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
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';

export type EditablePayment = {
    id: number;
    method: 'midtrans' | 'cash' | 'transfer';
    reference: string | null;
    paid_at: string;
    collector_id: number | null;
    held_by?: 'collector' | 'admin';
    cash_deposit_id?: number | null;
    amount: number;
    is_history: boolean;
    deposited_at: string | null;
    invoice: { client: { name: string } };
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    payment: EditablePayment | null;
    collectorOptions: CollectorOption[];
}>();

const method = ref<'cash' | 'transfer'>('cash');
const heldBy = ref<'collector' | 'admin'>('collector');
const collectorId = ref('none');
const paidAt = ref('');
const reference = ref('');
const amount = ref('');
const processing = ref(false);
const errorMessage = ref<string | null>(null);

function toIso(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

const todayIso = toIso(new Date());

watch(open, (isOpen) => {
    if (!isOpen || !props.payment) {
        return;
    }

    method.value = props.payment.method === 'transfer' ? 'transfer' : 'cash';
    heldBy.value = props.payment.held_by ?? 'collector';
    collectorId.value = props.payment.collector_id
        ? String(props.payment.collector_id)
        : 'none';
    paidAt.value = toIso(new Date(props.payment.paid_at));
    reference.value = props.payment.reference ?? '';
    amount.value = String(props.payment.amount);
    errorMessage.value = null;
});

// Editing a payment is sensitive: only sent once the password was
// (recently) confirmed.
const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function submit() {
    if (!props.payment || !paidAt.value) {
        return;
    }

    withConfirmedPassword(sendChange);
}

function sendChange() {
    if (!props.payment) {
        return;
    }

    processing.value = true;
    errorMessage.value = null;

    router.put(
        PaymentController.update.url(props.payment.id),
        {
            method: method.value,
            ...(method.value === 'transfer' ? { held_by: heldBy.value } : {}),
            collector_id:
                collectorId.value === 'none' ? null : Number(collectorId.value),
            paid_at: paidAt.value,
            reference: reference.value || null,
            ...(props.payment.is_history
                ? {}
                : { amount: Number(amount.value) }),
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                errorMessage.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal menyimpan pembayaran.';
            },
            onSuccess: () => {
                open.value = false;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <template v-if="payment">
                <DialogHeader>
                    <DialogTitle>
                        Edit Pembayaran — {{ payment.invoice.client.name }}
                    </DialogTitle>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-2">
                        <Button
                            type="button"
                            :variant="method === 'cash' ? 'default' : 'outline'"
                            @click="method = 'cash'"
                        >
                            Cash
                        </Button>
                        <Button
                            type="button"
                            :variant="
                                method === 'transfer' ? 'default' : 'outline'
                            "
                            @click="method = 'transfer'"
                        >
                            Transfer
                        </Button>
                    </div>

                    <div v-if="method === 'transfer'" class="grid gap-2">
                        <Label>Rekening tujuan</Label>
                        <div class="grid grid-cols-2 gap-2">
                            <Button
                                type="button"
                                :variant="
                                    heldBy === 'collector'
                                        ? 'default'
                                        : 'outline'
                                "
                                :disabled="
                                    !!payment.deposited_at ||
                                    !!payment.cash_deposit_id
                                "
                                @click="heldBy = 'collector'"
                            >
                                Rekening collector
                            </Button>
                            <Button
                                type="button"
                                :variant="
                                    heldBy === 'admin' ? 'default' : 'outline'
                                "
                                :disabled="
                                    !!payment.deposited_at ||
                                    !!payment.cash_deposit_id
                                "
                                @click="heldBy = 'admin'"
                            >
                                Rekening admin
                            </Button>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Rekening admin: uang sudah di admin, collector tidak
                            perlu setor. Tidak bisa diubah kalau sudah masuk
                            setoran.
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="edit-collector">Collector</Label>
                        <Select v-model="collectorId">
                            <SelectTrigger id="edit-collector">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">
                                    Tanpa collector
                                </SelectItem>
                                <SelectItem
                                    v-for="option in collectorOptions"
                                    :key="option.id"
                                    :value="String(option.id)"
                                >
                                    {{ option.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label for="edit-amount">Nominal</Label>
                        <Input
                            id="edit-amount"
                            v-model="amount"
                            type="number"
                            min="1"
                            step="0.01"
                            :disabled="payment.is_history"
                        />
                        <p class="text-xs text-muted-foreground">
                            <template v-if="payment.is_history">
                                Nominal pembayaran riwayat tidak bisa diubah;
                                hapus lalu input ulang.
                            </template>
                            <template v-else>
                                Status lunas invoice, komisi sales<template
                                    v-if="payment.deposited_at"
                                >
                                    dan total setoran</template
                                >
                                ikut disesuaikan.
                            </template>
                        </p>
                    </div>

                    <p
                        v-if="payment.deposited_at"
                        class="rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs"
                    >
                        Pembayaran ini sudah disetor ke kantor. Bila nominal
                        diubah, selisih uangnya diurus di luar sistem.
                    </p>

                    <div class="grid gap-2">
                        <Label for="edit-paid-at">Tanggal Bayar</Label>
                        <Input
                            id="edit-paid-at"
                            v-model="paidAt"
                            type="date"
                            :max="todayIso"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="edit-reference">Catatan</Label>
                        <Input
                            id="edit-reference"
                            v-model="reference"
                            placeholder="Opsional"
                        />
                    </div>

                    <p v-if="errorMessage" class="text-sm text-destructive">
                        {{ errorMessage }}
                    </p>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="
                            processing || !paidAt || !(Number(amount) > 0)
                        "
                        @click="submit"
                    >
                        <Spinner v-if="processing" />
                        Simpan
                    </Button>
                </DialogFooter>
            </template>

            <ConfirmPasswordDialog
                v-model:open="isConfirmOpen"
                @confirmed="handleConfirmed"
            />
        </DialogContent>
    </Dialog>
</template>
