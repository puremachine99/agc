<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Plus, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InvoiceController from '@/actions/App/Http/Controllers/Billing/InvoiceController';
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
import { usePermissions } from '@/composables/usePermissions';
import { formatPeriod, formatRupiah } from '@/lib/format';

type InvoiceStatus = 'unpaid' | 'pending' | 'paid' | 'failed';

type ClientInvoiceSummary = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
};

type PayableInvoice = {
    id: number;
    client: {
        name: string;
        package: { price: number } | null;
        invoices: ClientInvoiceSummary[];
    };
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    invoice: PayableInvoice | null;
}>();

type Row = {
    key: string;
    invoiceId: number | null;
    periodMonth: number;
    periodYear: number;
    amount: number;
    checked: boolean;
    removable: boolean;
};

type PaymentAccount = {
    id: number;
    owner_type: 'admin' | 'collector';
    bank: string;
    account_number: string;
    account_name: string;
};

const page = usePage<{
    paymentAccounts: {
        items: PaymentAccount[];
        default_id: number | null;
    } | null;
}>();
const { can } = usePermissions();

const accounts = computed(() => page.props.paymentAccounts?.items ?? []);

const rows = ref<Row[]>([]);
const reference = ref('');
/** Transfer = the client paid into a bank account instead of handing over cash. */
const method = ref<'cash' | 'transfer'>('cash');
/** A saved account (its id), or 'new' to type one that is saved with this payment. */
const accountChoice = ref('');
/** Owner of a new account: the collector's own money must be handed in, an admin's must not. */
const newOwner = ref<'collector' | 'admin'>('collector');
const transferBank = ref('');
const transferAccountNumber = ref('');
const transferAccountName = ref('');
const proof = ref<File | null>(null);
const processing = ref(false);
const errorMessage = ref<string | null>(null);
/** Form first, then a read-only review before it is recorded. */
const step = ref<'form' | 'review'>('form');

function periodKey(period: {
    period_month: number;
    period_year: number;
}): number {
    return period.period_year * 100 + period.period_month;
}

function nextPeriodAfter(key: number): { month: number; year: number } {
    const year = Math.floor(key / 100);
    const month = key % 100;

    return month >= 12
        ? { month: 1, year: year + 1 }
        : { month: month + 1, year };
}

function buildRows(invoice: PayableInvoice): Row[] {
    return invoice.client.invoices
        .filter((i) => i.status !== 'paid')
        .sort((a, b) => periodKey(a) - periodKey(b))
        .map((i) => ({
            key: `existing-${i.id}`,
            invoiceId: i.id,
            periodMonth: i.period_month,
            periodYear: i.period_year,
            amount: i.amount,
            checked: true,
            removable: false,
        }));
}

watch(
    () => props.invoice,
    (invoice) => {
        rows.value = invoice ? buildRows(invoice) : [];
        reference.value = '';
        method.value = 'cash';
        const defaultId = page.props.paymentAccounts?.default_id ?? null;
        accountChoice.value = defaultId
            ? String(defaultId)
            : accounts.value.length === 0
              ? 'new'
              : '';
        newOwner.value = 'collector';
        transferBank.value = '';
        transferAccountNumber.value = '';
        transferAccountName.value = '';
        proof.value = null;
        errorMessage.value = null;
        resetReview();
    },
    { immediate: true },
);

watch(open, (isOpen) => {
    if (!isOpen) {
        resetReview();
    }
});

function resetReview() {
    step.value = 'form';
}

function addNextMonth() {
    if (!props.invoice) {
        return;
    }

    const knownPeriods = [
        ...props.invoice.client.invoices.map((i) => periodKey(i)),
        ...rows.value.map((r) =>
            periodKey({
                period_month: r.periodMonth,
                period_year: r.periodYear,
            }),
        ),
    ];

    const next = nextPeriodAfter(Math.max(0, ...knownPeriods));

    rows.value.push({
        key: `new-${next.year}-${next.month}-${rows.value.length}`,
        invoiceId: null,
        periodMonth: next.month,
        periodYear: next.year,
        amount: props.invoice.client.package?.price ?? 0,
        checked: true,
        removable: true,
    });
}

function removeRow(key: string) {
    rows.value = rows.value.filter((r) => r.key !== key);
}

const total = computed(() =>
    rows.value
        .filter((r) => r.checked)
        .reduce((sum, r) => sum + Number(r.amount || 0), 0),
);

const checkedRows = computed(() => rows.value.filter((r) => r.checked));

const selectedAccount = computed(
    () =>
        accounts.value.find((a) => String(a.id) === accountChoice.value) ??
        null,
);

/** Whose account got the transfer: decides whether the collector must hand it in. */
const heldBy = computed<'collector' | 'admin'>(() =>
    accountChoice.value === 'new'
        ? newOwner.value
        : (selectedAccount.value?.owner_type ?? 'collector'),
);

const accountSummary = computed(() =>
    accountChoice.value === 'new'
        ? `${transferBank.value} ${transferAccountNumber.value} a.n. ${transferAccountName.value}`
        : selectedAccount.value
          ? `${selectedAccount.value.bank} ${selectedAccount.value.account_number} a.n. ${selectedAccount.value.account_name}`
          : '',
);

const methodLabel = computed(() => {
    if (method.value !== 'transfer') {
        return 'Tunai';
    }

    return heldBy.value === 'admin'
        ? 'Transfer ke rekening admin'
        : 'Transfer ke rekening saya';
});

function onProofChange(event: Event) {
    proof.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}

/** Step 1 → 2: check the form, then show what will be recorded. */
function review() {
    if (checkedRows.value.length === 0) {
        errorMessage.value = 'Pilih minimal satu tagihan.';

        return;
    }

    if (checkedRows.value.some((r) => !(Number(r.amount) > 0))) {
        errorMessage.value = 'Nominal setiap tagihan harus lebih dari 0.';

        return;
    }

    if (method.value === 'transfer' && accountChoice.value === '') {
        errorMessage.value = 'Pilih rekening tujuan transfer.';

        return;
    }

    if (
        method.value === 'transfer' &&
        accountChoice.value === 'new' &&
        (!transferBank.value.trim() ||
            !transferAccountNumber.value.trim() ||
            !transferAccountName.value.trim())
    ) {
        errorMessage.value =
            'Isi bank, nomor rekening, dan nama pemilik rekening tujuan.';

        return;
    }

    if (method.value === 'transfer' && !proof.value) {
        errorMessage.value = 'Unggah bukti transfer.';

        return;
    }

    errorMessage.value = null;
    step.value = 'review';
}

function submit() {
    if (!props.invoice) {
        return;
    }

    const items = checkedRows.value.map((r) =>
        r.invoiceId !== null
            ? { invoice_id: r.invoiceId, amount: Number(r.amount) }
            : {
                  period_month: r.periodMonth,
                  period_year: r.periodYear,
                  amount: Number(r.amount),
              },
    );

    processing.value = true;
    errorMessage.value = null;

    router.post(
        InvoiceController.payCash.url(props.invoice.id),
        {
            items,
            method: method.value,
            reference: reference.value || null,
            ...(method.value === 'transfer'
                ? {
                      proof: proof.value,
                      ...(accountChoice.value === 'new'
                          ? {
                                new_account: {
                                    owner_type: newOwner.value,
                                    bank: transferBank.value,
                                    account_number: transferAccountNumber.value,
                                    account_name: transferAccountName.value,
                                },
                            }
                          : {
                                payment_account_id: Number(accountChoice.value),
                            }),
                  }
                : {}),
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) => {
                // Back to the form so the data can be fixed.
                errorMessage.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal menyimpan pembayaran.';
                step.value = 'form';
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
        <DialogContent class="sm:max-w-lg">
            <template v-if="invoice && step === 'review'">
                <form class="space-y-4" @submit.prevent="submit">
                    <DialogHeader>
                        <DialogTitle>Periksa Pembayaran</DialogTitle>
                        <DialogDescription>
                            Pastikan data di bawah sudah benar. Setelah
                            disimpan, tagihan langsung tercatat lunas.
                        </DialogDescription>
                    </DialogHeader>

                    <dl
                        class="grid grid-cols-3 gap-x-3 gap-y-1.5 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
                    >
                        <dt class="text-muted-foreground">Pelanggan</dt>
                        <dd class="col-span-2 font-medium">
                            {{ invoice.client.name }}
                        </dd>
                        <dt class="text-muted-foreground">Cara bayar</dt>
                        <dd class="col-span-2">{{ methodLabel }}</dd>
                        <template v-if="method === 'transfer'">
                            <dt class="text-muted-foreground">Rekening</dt>
                            <dd class="col-span-2 wrap-break-word">
                                {{ accountSummary }}
                            </dd>
                            <dt class="text-muted-foreground">Bukti</dt>
                            <dd class="col-span-2 wrap-break-word">
                                {{ proof?.name }}
                            </dd>
                            <dt class="text-muted-foreground">Setoran</dt>
                            <dd class="col-span-2">
                                {{
                                    heldBy === 'admin'
                                        ? 'Tidak perlu setor, uang sudah di admin'
                                        : 'Uang dipegang Anda, harus disetor'
                                }}
                            </dd>
                        </template>
                        <template v-if="reference">
                            <dt class="text-muted-foreground">Catatan</dt>
                            <dd class="col-span-2 wrap-break-word">
                                {{ reference }}
                            </dd>
                        </template>
                    </dl>

                    <div>
                        <p class="mb-1.5 text-sm font-medium">
                            {{ checkedRows.length }} bulan dibayar
                        </p>
                        <div
                            class="divide-y divide-sidebar-border/70 rounded-md border border-sidebar-border/70 text-sm dark:divide-sidebar-border dark:border-sidebar-border"
                        >
                            <div
                                v-for="row in checkedRows"
                                :key="row.key"
                                class="flex items-center justify-between px-3 py-1.5"
                            >
                                <span>
                                    {{
                                        formatPeriod(
                                            row.periodMonth,
                                            row.periodYear,
                                        )
                                    }}
                                    <span
                                        v-if="row.invoiceId === null"
                                        class="text-xs text-muted-foreground"
                                    >
                                        (bulan baru)
                                    </span>
                                </span>
                                <span class="tabular-nums">
                                    {{ formatRupiah(Number(row.amount)) }}
                                </span>
                            </div>
                            <div
                                class="flex items-center justify-between bg-muted/50 px-3 py-1.5 font-semibold"
                            >
                                <span>Total</span>
                                <span class="tabular-nums">
                                    {{ formatRupiah(total) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            variant="secondary"
                            type="button"
                            :disabled="processing"
                            @click="step = 'form'"
                        >
                            <ArrowLeft class="size-4" />
                            Ubah
                        </Button>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Konfirmasi & Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </template>

            <template v-else-if="invoice">
                <DialogHeader>
                    <DialogTitle>Catat Pembayaran</DialogTitle>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="grid gap-2">
                        <Label>Dibayar dengan</Label>
                        <div
                            class="grid grid-cols-2 gap-2"
                            role="radiogroup"
                            aria-label="Cara bayar"
                        >
                            <Button
                                v-for="option in [
                                    { value: 'cash', label: 'Tunai' },
                                    { value: 'transfer', label: 'Transfer' },
                                ] as const"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="method === option.value"
                                :variant="
                                    method === option.value
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="method = option.value"
                            >
                                {{ option.label }}
                            </Button>
                        </div>
                        <p
                            v-if="method === 'cash'"
                            class="text-xs text-muted-foreground"
                        >
                            Uang tunai dicatat sebagai saldo yang harus disetor
                            ke kantor (menu Setoran).
                        </p>
                    </div>

                    <div
                        v-if="method === 'transfer'"
                        class="space-y-3 rounded-md border border-sidebar-border/70 p-3 dark:border-sidebar-border"
                    >
                        <div class="grid gap-2">
                            <Label for="transfer-account">
                                Rekening tujuan
                            </Label>
                            <Select v-model="accountChoice">
                                <SelectTrigger id="transfer-account">
                                    <SelectValue placeholder="Pilih rekening" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="account in accounts"
                                        :key="account.id"
                                        :value="String(account.id)"
                                    >
                                        {{
                                            account.owner_type === 'admin'
                                                ? 'Admin'
                                                : 'Saya'
                                        }}
                                        · {{ account.bank }}
                                        {{ account.account_number }} a.n.
                                        {{ account.account_name }}
                                    </SelectItem>
                                    <SelectItem value="new">
                                        + Rekening baru
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p
                                v-if="accountChoice !== ''"
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    heldBy === 'admin'
                                        ? 'Uang sudah masuk ke admin, tidak perlu disetor. Anda hanya mendapat komisi.'
                                        : 'Uang ada di rekening Anda, jadi harus disetor ke kantor (menu Setoran).'
                                }}
                            </p>
                        </div>

                        <template v-if="accountChoice === 'new'">
                            <div
                                v-if="can('payments.update')"
                                class="grid gap-2"
                            >
                                <Label>Rekening milik</Label>
                                <div class="grid grid-cols-2 gap-2">
                                    <Button
                                        v-for="option in [
                                            {
                                                value: 'collector',
                                                label: 'Saya',
                                            },
                                            {
                                                value: 'admin',
                                                label: 'Admin',
                                            },
                                        ] as const"
                                        :key="option.value"
                                        type="button"
                                        :variant="
                                            newOwner === option.value
                                                ? 'default'
                                                : 'outline'
                                        "
                                        @click="newOwner = option.value"
                                    >
                                        {{ option.label }}
                                    </Button>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div class="grid gap-1.5">
                                    <Label for="transfer-bank">Bank</Label>
                                    <Input
                                        id="transfer-bank"
                                        v-model="transferBank"
                                        placeholder="mis. BCA"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="transfer-account-number">
                                        No. rekening
                                    </Label>
                                    <Input
                                        id="transfer-account-number"
                                        v-model="transferAccountNumber"
                                        inputmode="numeric"
                                    />
                                </div>
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="transfer-account-name">
                                    Nama pemilik rekening
                                </Label>
                                <Input
                                    id="transfer-account-name"
                                    v-model="transferAccountName"
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Rekening disimpan, jadi lain kali tinggal
                                dipilih.
                            </p>
                        </template>

                        <div class="grid gap-1.5">
                            <Label for="transfer-proof">Bukti transfer</Label>
                            <Input
                                id="transfer-proof"
                                type="file"
                                accept="image/*"
                                @change="onProofChange"
                            />
                        </div>
                    </div>

                    <div class="flex flex-col gap-1">
                        <div
                            v-for="row in rows"
                            :key="row.key"
                            class="flex items-center gap-3 rounded-md border border-sidebar-border/70 p-2 dark:border-sidebar-border"
                        >
                            <Checkbox
                                :model-value="row.checked"
                                @update:model-value="
                                    (v) => (row.checked = v === true)
                                "
                            />
                            <div class="flex-1">
                                <p class="text-sm font-medium">
                                    {{
                                        formatPeriod(
                                            row.periodMonth,
                                            row.periodYear,
                                        )
                                    }}
                                    <span
                                        v-if="row.invoiceId === null"
                                        class="text-xs font-normal text-muted-foreground"
                                    >
                                        (bulan baru)
                                    </span>
                                </p>
                            </div>
                            <Input
                                type="number"
                                step="0.01"
                                class="w-32"
                                v-model="row.amount"
                                :disabled="!row.checked"
                            />
                            <Button
                                v-if="row.removable"
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-8"
                                @click="removeRow(row.key)"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>

                        <p
                            v-if="rows.length === 0"
                            class="p-2 text-center text-sm text-muted-foreground"
                        >
                            Tidak ada tagihan.
                        </p>
                    </div>

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addNextMonth"
                    >
                        <Plus class="size-4" />
                        Tambah bulan berikutnya
                    </Button>

                    <div class="grid gap-2">
                        <Label for="reference">Catatan/Referensi</Label>
                        <Input
                            id="reference"
                            v-model="reference"
                            :placeholder="
                                method === 'transfer'
                                    ? 'Opsional, mis. nama pengirim / bank'
                                    : 'Opsional'
                            "
                        />
                    </div>

                    <p class="text-sm">
                        Total:
                        <span class="font-semibold">{{
                            formatRupiah(total)
                        }}</span>
                    </p>

                    <p v-if="errorMessage" class="text-sm text-destructive">
                        {{ errorMessage }}
                    </p>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button type="button" @click="review">Lanjut</Button>
                </DialogFooter>
            </template>
        </DialogContent>
    </Dialog>
</template>
