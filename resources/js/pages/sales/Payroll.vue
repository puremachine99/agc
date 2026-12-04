<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { AlertTriangle, Download, Send } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import InputError from '@/components/InputError.vue';
import PayrollHistorySection from '@/components/sales/PayrollHistorySection.vue';
import type { HistorySales } from '@/components/sales/PayrollHistorySection.vue';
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
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { usePermissions } from '@/composables/usePermissions';
import { formatRupiah } from '@/lib/format';
import { payroll as index } from '@/routes/sales';
import { exportMethod, pay } from '@/routes/sales/payroll';

type PayrollStatus = 'paid' | 'partial' | 'unpaid';

type PayrollRow = {
    sales_id: number;
    name: string;
    status: 'active' | 'inactive';
    bank_name: string | null;
    bank_account_number: string | null;
    bank_account_name: string | null;
    has_bank_account: boolean;
    earned_in_period: number;
    outstanding: number;
    outstanding_count: number;
    arrears: number;
    history_outstanding: number;
    paid_in_period: number;
    last_paid_at: string | null;
    payroll_status: PayrollStatus;
};

type Payout = {
    id: number;
    amount: number;
    commissions_count: number;
    method: 'transfer' | 'external';
    bank_name: string | null;
    bank_account_number: string | null;
    reference: string | null;
    paid_at: string;
    sales: { id: number; name: string } | null;
    paid_by: { id: number; name: string } | null;
};

const props = defineProps<{
    selectedYear: number;
    selectedMonth: number;
    periodLabel: string;
    availableYears: number[];
    isFuturePeriod: boolean;
    rows: PayrollRow[];
    history: HistorySales[];
    payouts: Payout[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Payroll Komisi', href: index() }],
    },
});

const { can } = usePermissions();

const monthOptions = [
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
].map((label, i) => ({ value: String(i + 1), label }));

function goTo(year: number | string, month: number | string) {
    router.get(
        index().url,
        { year: String(year), month: String(month) },
        { preserveScroll: true },
    );
}

function formatDate(value: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}

const statusLabel: Record<PayrollStatus, string> = {
    paid: 'Sudah dibayar',
    partial: 'Sebagian',
    unpaid: 'Belum dibayar',
};

const statusVariant: Record<
    PayrollStatus,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    paid: 'default',
    partial: 'secondary',
    unpaid: 'destructive',
};

const totalOutstanding = computed(() =>
    props.rows.reduce((sum, row) => sum + row.outstanding, 0),
);
const totalPaid = computed(() =>
    props.rows.reduce((sum, row) => sum + row.paid_in_period, 0),
);
const unpaidCount = computed(
    () => props.rows.filter((row) => row.outstanding > 0).length,
);
const missingBank = computed(() =>
    props.rows.filter((row) => row.outstanding > 0 && !row.has_bank_account),
);
const exportable = computed(() =>
    props.rows.filter((row) => row.outstanding > 0 && row.has_bank_account),
);

/** Sales picked for "Tandai sudah ditransfer"; only those still owed money. */
const selected = ref<Set<number>>(new Set());
const payable = computed(() => props.rows.filter((row) => row.outstanding > 0));

watch(
    () => props.rows,
    () => {
        selected.value = new Set();
    },
);

const allSelected = computed(
    () =>
        payable.value.length > 0 &&
        payable.value.every((row) => selected.value.has(row.sales_id)),
);

function toggleAll(checked: boolean) {
    selected.value = new Set(
        checked ? payable.value.map((row) => row.sales_id) : [],
    );
}

function toggle(salesId: number, checked: boolean) {
    const next = new Set(selected.value);

    if (checked) {
        next.add(salesId);
    } else {
        next.delete(salesId);
    }

    selected.value = next;
}

const selectedRows = computed(() =>
    props.rows.filter((row) => selected.value.has(row.sales_id)),
);
const selectedTotal = computed(() =>
    selectedRows.value.reduce((sum, row) => sum + row.outstanding, 0),
);
const selectedHistoryTotal = computed(() =>
    selectedRows.value.reduce((sum, row) => sum + row.history_outstanding, 0),
);

const canPay = computed(
    () => can('commission_payroll.pay') && !props.isFuturePeriod,
);

const columns = computed(() => [
    ...(canPay.value ? [{ key: 'select', label: '', class: 'w-10' }] : []),
    { key: 'name', label: 'Sales', sortable: true },
    { key: 'bank', label: 'Rekening' },
    {
        key: 'earned_in_period',
        label: 'Komisi Bulan Ini',
        sortable: true,
        sortValue: (row: PayrollRow) => row.earned_in_period,
    },
    {
        key: 'outstanding',
        label: 'Harus Dibayar',
        sortable: true,
        sortValue: (row: PayrollRow) => row.outstanding,
    },
    {
        key: 'paid_in_period',
        label: 'Sudah Ditransfer',
        sortable: true,
        sortValue: (row: PayrollRow) => row.paid_in_period,
    },
    { key: 'payroll_status', label: 'Status' },
]);

const payoutColumns = [
    { key: 'paid_at', label: 'Waktu' },
    { key: 'sales', label: 'Sales' },
    { key: 'amount', label: 'Nominal' },
    { key: 'account', label: 'Cara Bayar / Rekening' },
    { key: 'reference', label: 'Referensi' },
    { key: 'paid_by', label: 'Oleh' },
];

const isPayDialogOpen = ref(false);
const reference = ref('');
const payErrors = ref<Record<string, string>>({});
const isPaying = ref(false);

function openPayDialog() {
    reference.value = '';
    payErrors.value = {};
    isPayDialogOpen.value = true;
}

const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function submitPay() {
    withConfirmedPassword(() => {
        router.post(
            pay().url,
            {
                year: props.selectedYear,
                month: props.selectedMonth,
                sales_ids: [...selected.value],
                reference: reference.value || null,
            },
            {
                preserveScroll: true,
                onStart: () => (isPaying.value = true),
                onFinish: () => (isPaying.value = false),
                onSuccess: () => (isPayDialogOpen.value = false),
                onError: (errors) => (payErrors.value = errors),
            },
        );
    });
}

const exportUrl = computed(
    () =>
        exportMethod({
            query: {
                year: String(props.selectedYear),
                month: String(props.selectedMonth),
            },
        }).url,
);
</script>

<template>
    <Head title="Payroll Komisi" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Payroll Komisi</h1>
                <p class="max-w-2xl text-sm text-muted-foreground">
                    Komisi yang harus ditransfer ke tiap sales untuk periode
                    ini, termasuk sisa bulan sebelumnya yang belum dibayar.
                    Unduh file untuk bank, proses transfernya, lalu tandai sales
                    yang sudah ditransfer.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <Select
                    :model-value="String(selectedMonth)"
                    @update:model-value="(v) => goTo(selectedYear, v as string)"
                >
                    <SelectTrigger class="w-36">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="month in monthOptions"
                            :key="month.value"
                            :value="month.value"
                        >
                            {{ month.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select
                    :model-value="String(selectedYear)"
                    @update:model-value="
                        (v) => goTo(v as string, selectedMonth)
                    "
                >
                    <SelectTrigger class="w-28">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="year in availableYears"
                            :key="year"
                            :value="String(year)"
                        >
                            {{ year }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatTile
                :label="`Harus Dibayar — ${periodLabel}`"
                :value="formatRupiah(totalOutstanding)"
            />
            <StatTile
                label="Sudah Ditransfer"
                :value="formatRupiah(totalPaid)"
            />
            <StatTile label="Sales Belum Dibayar" :value="unpaidCount" />
            <StatTile
                label="Tanpa Rekening"
                :value="missingBank.length"
                hint="Sales yang punya komisi tapi rekeningnya belum diisi di Data Sales; tidak ikut file bank."
            />
        </div>

        <div
            v-if="missingBank.length > 0"
            class="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0" />
            <p>
                Rekening belum diisi untuk:
                <strong>{{
                    missingBank.map((row) => row.name).join(', ')
                }}</strong
                >. Lengkapi di Data Sales supaya ikut file bank.
            </p>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <template v-if="can('commission_payroll.export')">
                <Button v-if="exportable.length > 0" as-child variant="outline">
                    <a :href="exportUrl" download>
                        <Download class="size-4" />
                        Unduh file bank ({{ exportable.length }})
                    </a>
                </Button>
                <Button v-else variant="outline" disabled>
                    <Download class="size-4" />
                    Unduh file bank (0)
                </Button>
            </template>
            <Button
                v-if="canPay"
                :disabled="selected.size === 0"
                @click="openPayDialog"
            >
                <Send class="size-4" />
                Tandai sudah ditransfer ({{ selected.size }})
            </Button>
        </div>

        <DataTable
            :columns="columns"
            :rows="rows"
            :row-key="(row) => row.sales_id"
        >
            <template #header-select>
                <Checkbox
                    :model-value="allSelected"
                    :disabled="payable.length === 0"
                    @update:model-value="(v) => toggleAll(v === true)"
                />
            </template>
            <template #cell-select="{ row }">
                <Checkbox
                    v-if="row.outstanding > 0"
                    :model-value="selected.has(row.sales_id)"
                    @update:model-value="
                        (v) => toggle(row.sales_id, v === true)
                    "
                />
            </template>
            <template #cell-name="{ row }">
                <div class="flex flex-col">
                    <span class="font-medium">{{ row.name }}</span>
                    <span
                        v-if="row.status === 'inactive'"
                        class="text-xs text-muted-foreground"
                        >Nonaktif</span
                    >
                </div>
            </template>
            <template #cell-bank="{ row }">
                <div v-if="row.has_bank_account" class="flex flex-col text-sm">
                    <span
                        >{{ row.bank_name }} ·
                        {{ row.bank_account_number }}</span
                    >
                    <span class="text-xs text-muted-foreground"
                        >a.n. {{ row.bank_account_name }}</span
                    >
                </div>
                <span v-else class="text-xs text-amber-600 dark:text-amber-400"
                    >Belum diisi</span
                >
            </template>
            <template #cell-earned_in_period="{ row }">
                {{ formatRupiah(row.earned_in_period) }}
            </template>
            <template #cell-outstanding="{ row }">
                <div class="flex flex-col">
                    <span class="font-medium">{{
                        formatRupiah(row.outstanding)
                    }}</span>
                    <span
                        v-if="row.arrears > 0"
                        class="text-xs text-muted-foreground"
                        >termasuk sisa bulan lalu
                        {{ formatRupiah(row.arrears) }}</span
                    >
                    <span
                        v-if="row.history_outstanding > 0"
                        class="text-xs text-amber-700 dark:text-amber-400"
                        >{{ formatRupiah(row.history_outstanding) }} dari data
                        lama</span
                    >
                </div>
            </template>
            <template #cell-paid_in_period="{ row }">
                <div class="flex flex-col">
                    <span>{{ formatRupiah(row.paid_in_period) }}</span>
                    <span
                        v-if="row.last_paid_at"
                        class="text-xs text-muted-foreground"
                        >{{ formatDate(row.last_paid_at) }}</span
                    >
                </div>
            </template>
            <template #cell-payroll_status="{ row }">
                <Badge :variant="statusVariant[row.payroll_status]">
                    {{ statusLabel[row.payroll_status] }}
                </Badge>
            </template>
            <template #empty>
                Tidak ada komisi untuk {{ periodLabel }}.
            </template>
        </DataTable>

        <PayrollHistorySection
            v-if="history.length > 0"
            :history="history"
            :selected-year="selectedYear"
            :selected-month="selectedMonth"
            :period-label="periodLabel"
            :can-settle="canPay"
        />

        <div v-if="payouts.length > 0" class="flex flex-col gap-3">
            <h2 class="font-semibold">Riwayat pembayaran {{ periodLabel }}</h2>
            <DataTable
                :columns="payoutColumns"
                :rows="payouts"
                :row-key="(row) => row.id"
            >
                <template #cell-paid_at="{ row }">
                    {{ formatDate(row.paid_at) }}
                </template>
                <template #cell-sales="{ row }">
                    {{ row.sales?.name ?? '-' }}
                </template>
                <template #cell-amount="{ row }">
                    {{ formatRupiah(row.amount) }}
                    <span class="text-xs text-muted-foreground"
                        >({{ row.commissions_count }} komisi)</span
                    >
                </template>
                <template #cell-account="{ row }">
                    <Badge v-if="row.method === 'external'" variant="outline"
                        >Di luar aplikasi (data lama)</Badge
                    >
                    <span v-else-if="row.bank_account_number"
                        >{{ row.bank_name }} ·
                        {{ row.bank_account_number }}</span
                    >
                    <span v-else class="text-muted-foreground">-</span>
                </template>
                <template #cell-reference="{ row }">
                    {{ row.reference ?? '-' }}
                </template>
                <template #cell-paid_by="{ row }">
                    {{ row.paid_by?.name ?? '-' }}
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="isPayDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Tandai sudah ditransfer</DialogTitle>
                    <DialogDescription>
                        {{ selectedRows.length }} sales, total
                        {{ formatRupiah(selectedTotal) }} untuk
                        {{ periodLabel }}. Semua komisi yang belum dibayar
                        sampai akhir periode ini akan ditandai lunas dan sales
                        mendapat notifikasi.
                        <template v-if="selectedHistoryTotal > 0">
                            Termasuk
                            {{ formatRupiah(selectedHistoryTotal) }} komisi data
                            lama. Kalau itu dulu sudah dibayar, tandai dulu di
                            bagian Komisi dari Data Lama.
                        </template>
                    </DialogDescription>
                </DialogHeader>

                <ul
                    class="max-h-48 divide-y overflow-y-auto rounded-md border text-sm"
                >
                    <li
                        v-for="row in selectedRows"
                        :key="row.sales_id"
                        class="flex justify-between gap-3 px-3 py-2"
                    >
                        <span>{{ row.name }}</span>
                        <span class="font-medium">{{
                            formatRupiah(row.outstanding)
                        }}</span>
                    </li>
                </ul>

                <div class="grid gap-2">
                    <Label for="payroll-reference"
                        >Referensi transfer (opsional)</Label
                    >
                    <Input
                        id="payroll-reference"
                        v-model="reference"
                        maxlength="255"
                        placeholder="mis. nomor batch payroll dari bank"
                    />
                    <InputError :message="payErrors.reference" />
                    <InputError :message="payErrors.sales_ids" />
                    <InputError :message="payErrors.month" />
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button :disabled="isPaying" @click="submitPay">
                        <Spinner v-if="isPaying" />
                        Tandai sudah ditransfer
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />
    </div>
</template>
