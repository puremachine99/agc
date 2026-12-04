<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Banknote, Landmark } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InvoiceController from '@/actions/App/Http/Controllers/Billing/InvoiceController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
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
import { formatRupiah } from '@/lib/format';

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    /** Selected invoices that can still be paid (not paid, not Rp0, not on Midtrans). */
    invoiceIds: number[];
    /** What those invoices still owe in total. */
    owedTotal: number;
    /** Selected invoices that will be skipped, for the note. */
    skippedCount: number;
}>();

const emit = defineEmits<{ done: [] }>();

type Method = 'cash' | 'transfer';

function today(): string {
    const now = new Date();
    const offset = now.getTimezoneOffset() * 60_000;

    return new Date(now.getTime() - offset).toISOString().slice(0, 10);
}

const method = ref<Method>('cash');
const paidAt = ref(today());
const reference = ref('');
const processing = ref(false);
const errorMessage = ref<string | null>(null);

watch(open, (isOpen) => {
    if (isOpen) {
        method.value = 'cash';
        paidAt.value = today();
        reference.value = '';
        errorMessage.value = null;
    }
});

const methods: {
    value: Method;
    label: string;
    hint: string;
    icon: typeof Banknote;
}[] = [
    {
        value: 'cash',
        label: 'Tunai',
        hint: 'Tercatat diterima oleh Anda, masuk kas yang belum disetor',
        icon: Banknote,
    },
    {
        value: 'transfer',
        label: 'Transfer',
        hint: 'Langsung masuk rekening, tanpa kolektor',
        icon: Landmark,
    },
];

const canSubmit = computed(
    () =>
        !processing.value &&
        props.invoiceIds.length > 0 &&
        paidAt.value !== '' &&
        paidAt.value <= today(),
);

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

    router.patch(
        InvoiceController.bulkMarkPaid.url(),
        {
            invoice_ids: props.invoiceIds,
            method: method.value,
            paid_at: paidAt.value,
            reference: reference.value.trim() || null,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                errorMessage.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal menandai lunas.';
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
                <DialogTitle>
                    Tandai {{ invoiceIds.length }} Invoice Lunas
                </DialogTitle>
                <DialogDescription>
                    Pembayaran sebesar sisa tagihan dibuat otomatis untuk setiap
                    invoice, dan komisi sales ikut tercatat.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-5">
                <div
                    class="flex items-baseline justify-between rounded-lg bg-muted/50 px-4 py-3"
                >
                    <span class="text-sm text-muted-foreground">
                        Total pembayaran
                    </span>
                    <span class="text-xl font-semibold tabular-nums">
                        {{ formatRupiah(owedTotal) }}
                    </span>
                </div>

                <div class="grid gap-2">
                    <Label>Metode pembayaran</Label>
                    <div
                        class="grid grid-cols-2 gap-2"
                        role="radiogroup"
                        aria-label="Metode pembayaran"
                    >
                        <button
                            v-for="option in methods"
                            :key="option.value"
                            type="button"
                            role="radio"
                            :aria-checked="method === option.value"
                            class="flex flex-col items-start gap-1 rounded-lg border p-3 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                method === option.value
                                    ? 'border-primary bg-primary/5'
                                    : 'hover:bg-muted/50'
                            "
                            @click="method = option.value"
                        >
                            <span
                                class="flex items-center gap-2 text-sm font-medium"
                            >
                                <component :is="option.icon" class="size-4" />
                                {{ option.label }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                {{ option.hint }}
                            </span>
                        </button>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="bulk-paid-at">Tanggal bayar</Label>
                    <Input
                        id="bulk-paid-at"
                        v-model="paidAt"
                        type="date"
                        :max="today()"
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="bulk-paid-reference">
                        Catatan
                        <span class="font-normal text-muted-foreground"
                            >(opsional)</span
                        >
                    </Label>
                    <Input
                        id="bulk-paid-reference"
                        v-model="reference"
                        placeholder="mis. Transfer BCA, bayar di kantor"
                        maxlength="255"
                    />
                </div>

                <p
                    v-if="skippedCount > 0"
                    class="text-xs text-amber-600 dark:text-amber-400"
                >
                    {{ skippedCount }} invoice terpilih lain dilewati (sudah
                    lunas, Rp0, atau menunggu Midtrans).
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
                    Tandai Lunas
                </Button>
            </DialogFooter>

            <ConfirmPasswordDialog
                v-model:open="isConfirmOpen"
                @confirmed="handleConfirmed"
            />
        </DialogContent>
    </Dialog>
</template>
