<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CheckCheck, ChevronDown, History } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { formatRupiah } from '@/lib/format';
import { settleHistory } from '@/routes/sales/payroll';

type SettlementStatus = 'paid' | 'partial' | 'unpaid';

type Totals = {
    total: number;
    pending: number;
    settled_external: number;
    settled_transfer: number;
    status: SettlementStatus;
};

export type HistoryClient = Totals & {
    client_id: number;
    name: string;
    invoices_count: number;
    invoice_total: number;
    first_period: string | null;
    last_period: string | null;
};

export type HistorySales = Totals & {
    sales_id: number;
    name: string;
    clients_count: number;
    invoices_count: number;
    first_period: string | null;
    last_period: string | null;
    clients: HistoryClient[];
};

const props = defineProps<{
    history: HistorySales[];
    selectedYear: number;
    selectedMonth: number;
    periodLabel: string;
    canSettle: boolean;
}>();

/** "2026-08" → "Agu 2026". */
function formatPeriod(period: string): string {
    const [year, month] = period.split('-').map(Number);

    return new Date(year, month - 1, 1).toLocaleDateString('id-ID', {
        month: 'short',
        year: 'numeric',
    });
}

function periodRange(first: string | null, last: string | null): string {
    if (!first || !last) {
        return '-';
    }

    return first === last
        ? formatPeriod(first)
        : `${formatPeriod(first)} – ${formatPeriod(last)}`;
}

/** Plain-language status: who still has to be paid, and how the rest was settled. */
function statusText(row: Totals): string {
    if (row.status === 'unpaid') {
        return 'Belum dibayar';
    }

    if (row.status === 'partial') {
        return 'Sebagian dibayar';
    }

    if (row.settled_external >= row.total) {
        return 'Lunas di luar aplikasi';
    }

    if (row.settled_transfer >= row.total) {
        return 'Lunas via transfer';
    }

    return 'Lunas';
}

const statusVariant: Record<
    SettlementStatus,
    'default' | 'secondary' | 'destructive'
> = {
    paid: 'default',
    partial: 'secondary',
    unpaid: 'destructive',
};

const totals = computed(() => ({
    total: props.history.reduce((sum, row) => sum + row.total, 0),
    pending: props.history.reduce((sum, row) => sum + row.pending, 0),
    settled: props.history.reduce(
        (sum, row) => sum + row.settled_external + row.settled_transfer,
        0,
    ),
    clients: props.history.reduce((sum, row) => sum + row.clients_count, 0),
}));

const expanded = ref<Set<number>>(new Set());

function toggleExpanded(salesId: number) {
    const next = new Set(expanded.value);

    if (next.has(salesId)) {
        next.delete(salesId);
    } else {
        next.add(salesId);
    }

    expanded.value = next;
}

const selected = ref<Set<number>>(new Set());
const settleable = computed(() =>
    props.history.filter((row) => row.pending > 0),
);

watch(
    () => props.history,
    () => {
        selected.value = new Set();
    },
);

const allSelected = computed(
    () =>
        settleable.value.length > 0 &&
        settleable.value.every((row) => selected.value.has(row.sales_id)),
);

function toggleAll(checked: boolean) {
    selected.value = new Set(
        checked ? settleable.value.map((row) => row.sales_id) : [],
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
    props.history.filter((row) => selected.value.has(row.sales_id)),
);
const selectedTotal = computed(() =>
    selectedRows.value.reduce((sum, row) => sum + row.pending, 0),
);

const isDialogOpen = ref(false);
const note = ref('');
const errors = ref<Record<string, string>>({});
const isSubmitting = ref(false);

function openDialog() {
    note.value = '';
    errors.value = {};
    isDialogOpen.value = true;
}

const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function submit() {
    withConfirmedPassword(() => {
        router.post(
            settleHistory().url,
            {
                year: props.selectedYear,
                month: props.selectedMonth,
                sales_ids: [...selected.value],
                reference: note.value || null,
            },
            {
                preserveScroll: true,
                onStart: () => (isSubmitting.value = true),
                onFinish: () => (isSubmitting.value = false),
                onSuccess: () => (isDialogOpen.value = false),
                onError: (response) => (errors.value = response),
            },
        );
    });
}
</script>

<template>
    <section
        class="flex flex-col gap-4 rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <div
                    class="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted"
                >
                    <History class="size-4 text-muted-foreground" />
                </div>
                <div>
                    <h2 class="font-semibold">Komisi dari Data Lama</h2>
                    <p class="max-w-2xl text-sm text-muted-foreground">
                        Komisi dari tagihan lama yang diinput lewat
                        <strong>Input Riwayat</strong> (data spreadsheet sebelum
                        pakai aplikasi), sampai akhir {{ periodLabel }}. Kalau
                        dulu sudah dibayar ke sales, pilih salesnya lalu tandai
                        <em>sudah dibayar di luar aplikasi</em>. Kalau belum,
                        biarkan saja: komisinya sudah ikut
                        <strong>Harus Dibayar</strong> di tabel payroll.
                    </p>
                </div>
            </div>

            <Button
                v-if="canSettle"
                variant="outline"
                :disabled="selected.size === 0"
                @click="openDialog"
            >
                <CheckCheck class="size-4" />
                Tandai dibayar di luar aplikasi ({{ selected.size }})
            </Button>
        </div>

        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div class="rounded-md bg-muted/50 px-3 py-2">
                <dt class="text-xs text-muted-foreground">Client</dt>
                <dd class="font-semibold">{{ totals.clients }}</dd>
            </div>
            <div class="rounded-md bg-muted/50 px-3 py-2">
                <dt class="text-xs text-muted-foreground">Total komisi</dt>
                <dd class="font-semibold">{{ formatRupiah(totals.total) }}</dd>
            </div>
            <div class="rounded-md bg-muted/50 px-3 py-2">
                <dt class="text-xs text-muted-foreground">Belum dibayar</dt>
                <dd
                    class="font-semibold"
                    :class="
                        totals.pending > 0
                            ? 'text-red-600 dark:text-red-400'
                            : ''
                    "
                >
                    {{ formatRupiah(totals.pending) }}
                </dd>
            </div>
            <div class="rounded-md bg-muted/50 px-3 py-2">
                <dt class="text-xs text-muted-foreground">Sudah lunas</dt>
                <dd class="font-semibold">
                    {{ formatRupiah(totals.settled) }}
                </dd>
            </div>
        </dl>

        <div class="overflow-x-auto rounded-md border">
            <table class="w-full min-w-[720px] text-sm">
                <thead
                    class="bg-muted/40 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th v-if="canSettle" class="w-10 px-3 py-2">
                            <Checkbox
                                :model-value="allSelected"
                                :disabled="settleable.length === 0"
                                aria-label="Pilih semua sales"
                                @update:model-value="
                                    (v) => toggleAll(v === true)
                                "
                            />
                        </th>
                        <th class="px-3 py-2 font-medium">Sales</th>
                        <th class="px-3 py-2 font-medium">Tagihan lama</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Total komisi
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Belum dibayar
                        </th>
                        <th class="px-3 py-2 font-medium">Status</th>
                        <th class="w-10 px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <template v-for="row in history" :key="row.sales_id">
                        <tr class="align-top">
                            <td v-if="canSettle" class="px-3 py-3">
                                <Checkbox
                                    v-if="row.pending > 0"
                                    :model-value="selected.has(row.sales_id)"
                                    :aria-label="`Pilih ${row.name}`"
                                    @update:model-value="
                                        (v) => toggle(row.sales_id, v === true)
                                    "
                                />
                            </td>
                            <td class="px-3 py-3">
                                <button
                                    type="button"
                                    class="text-left font-medium hover:underline"
                                    @click="toggleExpanded(row.sales_id)"
                                >
                                    {{ row.name }}
                                </button>
                                <p class="text-xs text-muted-foreground">
                                    {{ row.clients_count }} client
                                </p>
                            </td>
                            <td class="px-3 py-3">
                                <p>{{ row.invoices_count }} bulan lunas</p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        periodRange(
                                            row.first_period,
                                            row.last_period,
                                        )
                                    }}
                                </p>
                            </td>
                            <td class="px-3 py-3 text-right">
                                {{ formatRupiah(row.total) }}
                            </td>
                            <td class="px-3 py-3 text-right font-medium">
                                {{ formatRupiah(row.pending) }}
                            </td>
                            <td class="px-3 py-3">
                                <Badge :variant="statusVariant[row.status]">
                                    {{ statusText(row) }}
                                </Badge>
                            </td>
                            <td class="px-3 py-3">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-7"
                                    :aria-label="
                                        expanded.has(row.sales_id)
                                            ? `Tutup rincian ${row.name}`
                                            : `Lihat rincian ${row.name}`
                                    "
                                    @click="toggleExpanded(row.sales_id)"
                                >
                                    <ChevronDown
                                        class="size-4 transition-transform"
                                        :class="
                                            expanded.has(row.sales_id)
                                                ? 'rotate-180'
                                                : ''
                                        "
                                    />
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="expanded.has(row.sales_id)">
                            <td
                                :colspan="canSettle ? 7 : 6"
                                class="bg-muted/20 px-3 py-3"
                            >
                                <table class="w-full text-xs">
                                    <thead
                                        class="text-left text-muted-foreground"
                                    >
                                        <tr>
                                            <th class="py-1 pr-3 font-medium">
                                                Client
                                            </th>
                                            <th class="py-1 pr-3 font-medium">
                                                Periode lunas
                                            </th>
                                            <th
                                                class="py-1 pr-3 text-right font-medium"
                                            >
                                                Nilai tagihan
                                            </th>
                                            <th
                                                class="py-1 pr-3 text-right font-medium"
                                            >
                                                Komisi
                                            </th>
                                            <th class="py-1 font-medium">
                                                Status
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/60">
                                        <tr
                                            v-for="client in row.clients"
                                            :key="client.client_id"
                                        >
                                            <td class="py-1.5 pr-3 font-medium">
                                                {{ client.name }}
                                            </td>
                                            <td class="py-1.5 pr-3">
                                                {{
                                                    periodRange(
                                                        client.first_period,
                                                        client.last_period,
                                                    )
                                                }}
                                                <span
                                                    class="text-muted-foreground"
                                                    >({{
                                                        client.invoices_count
                                                    }}
                                                    bln)</span
                                                >
                                            </td>
                                            <td class="py-1.5 pr-3 text-right">
                                                {{
                                                    formatRupiah(
                                                        client.invoice_total,
                                                    )
                                                }}
                                            </td>
                                            <td class="py-1.5 pr-3 text-right">
                                                {{ formatRupiah(client.total) }}
                                            </td>
                                            <td class="py-1.5">
                                                <span
                                                    :class="
                                                        client.status === 'paid'
                                                            ? 'text-muted-foreground'
                                                            : 'font-medium text-red-600 dark:text-red-400'
                                                    "
                                                    >{{
                                                        statusText(client)
                                                    }}</span
                                                >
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

        <Dialog v-model:open="isDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Tandai dibayar di luar aplikasi</DialogTitle>
                    <DialogDescription>
                        Komisi data lama {{ selectedRows.length }} sales, total
                        {{ formatRupiah(selectedTotal) }}, dicatat sudah dibayar
                        sebelum pakai aplikasi. Tidak ada transfer, tidak masuk
                        file bank, dan sales tidak dapat notifikasi. Komisi dari
                        tagihan baru tidak ikut.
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
                            formatRupiah(row.pending)
                        }}</span>
                    </li>
                </ul>

                <div class="grid gap-2">
                    <Label for="history-settle-note">Catatan (opsional)</Label>
                    <Input
                        id="history-settle-note"
                        v-model="note"
                        maxlength="255"
                        placeholder="mis. sudah dibayar tunai s/d Okt 2026"
                    />
                    <InputError :message="errors.reference" />
                    <InputError :message="errors.sales_ids" />
                    <InputError :message="errors.month" />
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button :disabled="isSubmitting" @click="submit">
                        <Spinner v-if="isSubmitting" />
                        Tandai lunas
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />
    </section>
</template>
