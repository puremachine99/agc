<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InvoiceController from '@/actions/App/Http/Controllers/Billing/InvoiceController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import MoneyInput from '@/components/MoneyInput.vue';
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
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { formatPeriod, formatRupiah } from '@/lib/format';

export type EditableInvoice = {
    id: number;
    amount: number;
    due_date: string;
    period_month: number;
    period_year: number;
    /** What was already paid towards it (cash in parts). */
    paid: number;
    status: 'unpaid' | 'pending' | 'paid' | 'failed';
    client: { name: string };
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    invoice: EditableInvoice | null;
}>();

const amount = ref('');
const dueDate = ref('');
const processing = ref(false);
const errorMessage = ref<string | null>(null);

watch(open, (isOpen) => {
    if (!isOpen || !props.invoice) {
        return;
    }

    amount.value = String(Math.round(props.invoice.amount));
    dueDate.value = props.invoice.due_date.slice(0, 10);
    errorMessage.value = null;
});

// Changing what a client owes is sensitive: only sent once the password
// was (recently) confirmed.
const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function submit() {
    if (!props.invoice || amount.value === '' || !dueDate.value) {
        return;
    }

    withConfirmedPassword(sendChange);
}

function sendChange() {
    if (!props.invoice) {
        return;
    }

    processing.value = true;
    errorMessage.value = null;

    router.put(
        InvoiceController.update.url(props.invoice.id),
        { amount: Number(amount.value), due_date: dueDate.value },
        {
            preserveScroll: true,
            onError: (errors) => {
                errorMessage.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal menyimpan invoice.';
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
            <template v-if="invoice">
                <DialogHeader>
                    <DialogTitle>
                        Edit Invoice — {{ invoice.client.name }}
                    </DialogTitle>
                    <DialogDescription>
                        Periode
                        {{
                            formatPeriod(
                                invoice.period_month,
                                invoice.period_year,
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="grid gap-2">
                        <Label for="edit-invoice-amount">Jumlah (Rp)</Label>
                        <MoneyInput id="edit-invoice-amount" v-model="amount" />
                        <p class="text-xs text-muted-foreground">
                            <template v-if="invoice.status === 'paid'">
                                Invoice ini sudah lunas. Kalau jumlahnya diubah,
                                pembayarannya ({{ formatRupiah(invoice.paid) }})
                                ikut disesuaikan dan tetap lunas.
                            </template>
                            <template v-else-if="invoice.paid > 0">
                                Sudah dibayar
                                {{ formatRupiah(invoice.paid) }}; jumlah baru
                                harus lebih dari itu.
                            </template>
                            <template v-else>
                                Isi 0 untuk menggratiskan bulan ini; invoice Rp0
                                tidak ditampilkan dan tidak ditagih.
                            </template>
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="edit-invoice-due">Jatuh Tempo</Label>
                        <Input
                            id="edit-invoice-due"
                            v-model="dueDate"
                            type="date"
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
                        :disabled="processing || amount === '' || !dueDate"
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
