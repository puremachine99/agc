<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InvoiceController from '@/actions/App/Http/Controllers/Billing/InvoiceController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import MoneyInput from '@/components/MoneyInput.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { formatRupiah } from '@/lib/format';

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    invoiceIds: number[];
    /** How many of the selected are paid / partly paid, to warn about it. */
    paidCount: number;
    partlyPaidCount: number;
}>();

const emit = defineEmits<{ done: [] }>();

const changeAmount = ref(false);
const changeDueDate = ref(false);
const amount = ref('');
const dueDate = ref('');
const processing = ref(false);
const errorMessage = ref<string | null>(null);

watch(open, (isOpen) => {
    if (isOpen) {
        changeAmount.value = false;
        changeDueDate.value = false;
        amount.value = '';
        dueDate.value = '';
        errorMessage.value = null;
    }
});

const canSubmit = computed(
    () =>
        !processing.value &&
        (changeAmount.value || changeDueDate.value) &&
        (!changeAmount.value || amount.value !== '') &&
        (!changeDueDate.value || dueDate.value !== ''),
);

// Changing what clients owe is sensitive: only sent once the password was
// (recently) confirmed, like a single edit.
const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function submit() {
    if (canSubmit.value) {
        withConfirmedPassword(send);
    }
}

function send() {
    processing.value = true;
    errorMessage.value = null;

    router.put(
        InvoiceController.bulkUpdate.url(),
        {
            invoice_ids: props.invoiceIds,
            amount: changeAmount.value ? Number(amount.value) : null,
            due_date: changeDueDate.value ? dueDate.value : null,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                errorMessage.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal mengubah invoice.';
            },
            onSuccess: () => {
                open.value = false;
                emit('done');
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
            <DialogHeader>
                <DialogTitle>Ubah {{ invoiceIds.length }} Invoice</DialogTitle>
                <DialogDescription>
                    Centang yang mau diubah. Yang tidak dicentang tetap seperti
                    nilai masing-masing invoice.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-5">
                <div class="space-y-2">
                    <Label class="flex items-center gap-2 font-medium">
                        <Checkbox v-model="changeAmount" />
                        Ubah jumlah tagihan
                    </Label>
                    <div v-if="changeAmount" class="space-y-1.5 pl-6">
                        <MoneyInput
                            v-model="amount"
                            placeholder="mis. 100.000"
                            aria-label="Jumlah baru (Rp)"
                        />
                        <p
                            v-if="amount !== ''"
                            class="text-xs text-muted-foreground"
                        >
                            Semua invoice terpilih jadi
                            {{ formatRupiah(Number(amount)) }}.
                        </p>
                        <p
                            v-if="paidCount > 0"
                            class="text-xs text-amber-600 dark:text-amber-400"
                        >
                            {{ paidCount }} invoice sudah lunas: pembayarannya
                            ikut disesuaikan. Yang dibayar lebih dari sekali
                            atau tunainya sudah disetor akan dilewati.
                        </p>
                        <p
                            v-if="partlyPaidCount > 0"
                            class="text-xs text-amber-600 dark:text-amber-400"
                        >
                            {{ partlyPaidCount }} invoice sudah dibayar
                            sebagian: dilewati kalau jumlah baru tidak lebih
                            dari yang sudah dibayar.
                        </p>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label class="flex items-center gap-2 font-medium">
                        <Checkbox v-model="changeDueDate" />
                        Ubah jatuh tempo
                    </Label>
                    <div v-if="changeDueDate" class="pl-6">
                        <Input
                            v-model="dueDate"
                            type="date"
                            aria-label="Jatuh tempo baru"
                        />
                    </div>
                </div>

                <p
                    class="rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground"
                >
                    Invoice yang sedang menunggu pembayaran Midtrans tidak bisa
                    diubah dan akan dilewati; sisanya tetap diproses.
                </p>

                <p v-if="errorMessage" class="text-sm text-destructive">
                    {{ errorMessage }}
                </p>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button variant="secondary" type="button">Batal</Button>
                </DialogClose>
                <Button type="button" :disabled="!canSubmit" @click="submit">
                    <Spinner v-if="processing" />
                    Simpan {{ invoiceIds.length }} Invoice
                </Button>
            </DialogFooter>

            <ConfirmPasswordDialog
                v-model:open="isConfirmOpen"
                @confirmed="handleConfirmed"
            />
        </DialogContent>
    </Dialog>
</template>
