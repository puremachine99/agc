<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ArrowLeft, X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import PaymentHistoryController from '@/actions/App/Http/Controllers/Billing/PaymentHistoryController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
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
import { formatRupiah } from '@/lib/format';

export type HistoryClient = {
    id: number;
    name: string;
    phone: string | null;
    /** The sales that owns the client; tells apart clients sharing a name. */
    sales: { id: number; name: string } | null;
    package: { price: number } | null;
    /** Earliest backfilled period as YYYYMM, null when not yet input. */
    history_since: number | null;
    /** PIC of the client's collector list, default collector of the entry. */
    collector_id: number | null;
};

export type CollectorOption = { id: number; name: string };

/**
 * One month's payment. A past month follows its paid date; a month paid in
 * advance keeps its own `prepaidPeriod` ("YYYY-MM") and the date the money
 * actually came in.
 */
type Row = { key: number; paidAt: string; prepaidPeriod: string | null };

/** How far ahead a month may be paid in advance (mirrors the form request). */
const MAX_MONTHS_AHEAD = 24;

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    clients: HistoryClient[];
    collectorOptions: CollectorOption[];
}>();

const search = ref('');
const client = ref<HistoryClient | null>(null);
const rows = ref<Row[]>([]);
const method = ref<'cash' | 'transfer'>('cash');
const reference = ref('');
const collectorId = ref('none');
const processing = ref(false);
const errorMessage = ref<string | null>(null);
const savedCount = ref(0);
let rowKey = 0;

function toIso(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

const todayIso = toIso(new Date());

/** Same day one month earlier, clamped to the last day of a shorter month. */
function previousMonth(iso: string): string {
    const [year, month, day] = iso.split('-').map(Number);
    const lastDay = new Date(year, month - 1, 0).getDate();

    return toIso(new Date(year, month - 2, Math.min(day, lastDay)));
}

/** "YYYY-MM" shifted by a number of months. */
function shiftPeriod(period: string, months: number): string {
    const [year, month] = period.split('-').map(Number);
    const date = new Date(year, month - 1 + months, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

function periodOf(row: Row): string {
    return row.prepaidPeriod ?? row.paidAt.slice(0, 7);
}

const latestAllowedPeriod = shiftPeriod(todayIso.slice(0, 7), MAX_MONTHS_AHEAD);

function resetForm() {
    rowKey = 0;
    rows.value = [{ key: rowKey++, paidAt: todayIso, prepaidPeriod: null }];
    errorMessage.value = null;
}

watch(open, (isOpen) => {
    if (isOpen) {
        search.value = '';
        client.value = null;
        method.value = 'cash';
        reference.value = '';
        savedCount.value = 0;
        resetForm();
    }
});

/**
 * "−N bulan": past months before the earliest one, each paid on the same
 * day of its own month (adjust the dates per row as needed).
 */
function addEarlierMonths(count: number) {
    for (let i = 0; i < count; i++) {
        const pastRows = rows.value.filter((row) => !row.prepaidPeriod);
        const earliest = pastRows.reduce<Row | null>(
            (found, row) => (!found || row.paidAt < found.paidAt ? row : found),
            null,
        );

        rows.value.push({
            key: rowKey++,
            paidAt: earliest ? previousMonth(earliest.paidAt) : todayIso,
            prepaidPeriod: null,
        });
    }
}

/**
 * "+N bulan": months paid in advance after the latest one — the client
 * pays several months at once, so they share the latest row's paid date.
 */
function addLaterMonths(count: number) {
    errorMessage.value = null;

    for (let i = 0; i < count; i++) {
        const latest = rows.value.reduce<Row | null>(
            (found, row) =>
                !found || periodOf(row) > periodOf(found) ? row : found,
            null,
        );
        const period = shiftPeriod(
            latest ? periodOf(latest) : todayIso.slice(0, 7),
            1,
        );

        if (period > latestAllowedPeriod) {
            errorMessage.value = `Bayar di muka paling jauh ${MAX_MONTHS_AHEAD} bulan ke depan.`;

            return;
        }

        rows.value.push({
            key: rowKey++,
            paidAt: latest?.paidAt ?? todayIso,
            prepaidPeriod: period,
        });
    }
}

function removeRow(key: number) {
    rows.value = rows.value.filter((row) => row.key !== key);
}

/** Newest month on top, so months paid in advance sit above this month. */
const sortedRows = computed(() =>
    [...rows.value].sort((a, b) => periodOf(b).localeCompare(periodOf(a))),
);

const prepaidCount = computed(
    () => rows.value.filter((row) => row.prepaidPeriod).length,
);

const filteredClients = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.clients
        .filter(
            (c) =>
                !term ||
                c.name.toLowerCase().includes(term) ||
                (c.phone ?? '').includes(term) ||
                (c.sales?.name ?? '').toLowerCase().includes(term),
        )
        .sort(
            (a, b) =>
                Number(a.history_since !== null) -
                Number(b.history_since !== null),
        );
});

const pendingCount = computed(
    () => props.clients.filter((c) => c.history_since === null).length,
);

function pickClient(picked: HistoryClient) {
    client.value = picked;
    collectorId.value = picked.collector_id
        ? String(picked.collector_id)
        : 'none';
    resetForm();
}

function backToList() {
    client.value = null;
    nextTick(() => document.getElementById('history-search')?.focus());
}

function periodLabel(period: string): string {
    if (!period) {
        return '-';
    }

    const [year, month] = period.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', {
        month: 'long',
        year: 'numeric',
    }).format(new Date(year, month - 1, 1));
}

function sinceLabel(since: number): string {
    return new Intl.DateTimeFormat('id-ID', {
        month: 'short',
        year: 'numeric',
    }).format(new Date(Math.floor(since / 100), (since % 100) - 1, 1));
}

const total = computed(
    () => rows.value.length * (client.value?.package?.price ?? 0),
);

function submit(continueToNext: boolean) {
    if (!client.value || rows.value.length === 0) {
        errorMessage.value = 'Tambahkan minimal satu baris.';

        return;
    }

    processing.value = true;
    errorMessage.value = null;

    router.post(
        PaymentHistoryController.store.url(client.value.id),
        {
            rows: rows.value.map((row) => ({
                paid_at: row.paidAt,
                period: row.prepaidPeriod,
            })),
            method: method.value,
            reference: reference.value || null,
            collector_id:
                collectorId.value === 'none' ? null : Number(collectorId.value),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                errorMessage.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal menyimpan riwayat.';
            },
            onSuccess: () => {
                savedCount.value++;

                if (continueToNext) {
                    search.value = '';
                    backToList();
                } else {
                    open.value = false;
                }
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
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <Button
                        v-if="client"
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        @click="backToList"
                    >
                        <ArrowLeft class="size-4" />
                    </Button>
                    {{ client ? client.name : 'Input Riwayat Pembayaran' }}
                </DialogTitle>
            </DialogHeader>

            <!-- Step 1: pick a client -->
            <div v-if="!client" class="space-y-3">
                <Input
                    id="history-search"
                    v-model="search"
                    placeholder="Cari nama / no. HP client / sales…"
                />
                <p class="text-xs text-muted-foreground">
                    {{ pendingCount }} client belum diinput
                    <template v-if="savedCount">
                        · {{ savedCount }} tersimpan sesi ini
                    </template>
                </p>
                <div class="flex max-h-80 flex-col gap-1 overflow-y-auto">
                    <button
                        v-for="c in filteredClients"
                        :key="c.id"
                        type="button"
                        class="flex items-center justify-between gap-3 rounded-md border p-2 text-left text-sm hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-transparent"
                        :disabled="c.history_since !== null"
                        @click="pickClient(c)"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium">
                                {{ c.name }}
                            </span>
                            <span class="block text-xs text-muted-foreground">
                                {{ c.phone ?? 'No. HP belum diisi' }} · ID
                                {{ c.id }}
                            </span>
                        </span>
                        <span class="flex shrink-0 flex-col items-end gap-1">
                            <span class="text-xs text-muted-foreground">
                                Sales:
                                <span class="font-medium text-foreground">{{
                                    c.sales?.name ?? '-'
                                }}</span>
                            </span>
                            <Badge
                                v-if="c.history_since !== null"
                                variant="secondary"
                            >
                                Lunas mulai {{ sinceLabel(c.history_since) }}
                            </Badge>
                        </span>
                    </button>
                    <p
                        v-if="filteredClients.length === 0"
                        class="p-2 text-center text-sm text-muted-foreground"
                    >
                        Client tidak ditemukan.
                    </p>
                </div>
            </div>

            <!-- Step 2: one row per month, past months and months paid in advance -->
            <div v-else class="space-y-3">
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
                        :variant="method === 'transfer' ? 'default' : 'outline'"
                        @click="method = 'transfer'"
                    >
                        Transfer
                    </Button>
                </div>

                <div class="flex max-h-72 flex-col gap-1 overflow-y-auto">
                    <div
                        v-for="(row, index) in sortedRows"
                        :key="row.key"
                        class="flex items-center gap-2 rounded-md border p-2"
                        :class="row.prepaidPeriod ? 'border-dashed' : ''"
                    >
                        <span class="w-6 text-xs text-muted-foreground">
                            {{ index + 1 }}
                        </span>
                        <Input
                            v-model="row.paidAt"
                            type="date"
                            class="w-40"
                            :max="todayIso"
                            :title="
                                row.prepaidPeriod
                                    ? 'Tanggal uangnya diterima'
                                    : 'Tanggal bayar'
                            "
                        />
                        <span class="flex flex-1 flex-col text-sm">
                            {{ periodLabel(periodOf(row)) }}
                            <span
                                v-if="row.prepaidPeriod"
                                class="text-xs text-muted-foreground"
                            >
                                Bayar di muka
                            </span>
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :disabled="rows.length === 1"
                            @click="removeRow(row.key)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs text-muted-foreground">Mundur</span>
                    <Button
                        v-for="count in [2, 1]"
                        :key="`back-${count}`"
                        type="button"
                        variant="outline"
                        size="sm"
                        :title="`Tambah ${count} bulan sebelumnya`"
                        @click="addEarlierMonths(count)"
                    >
                        −{{ count }} bulan
                    </Button>

                    <span class="ml-2 text-xs text-muted-foreground">Maju</span>
                    <Button
                        v-for="count in [1, 2, 12]"
                        :key="`ahead-${count}`"
                        type="button"
                        variant="outline"
                        size="sm"
                        :title="`Bayar di muka ${count} bulan berikutnya`"
                        @click="addLaterMonths(count)"
                    >
                        +{{ count }} bulan
                    </Button>
                </div>

                <p
                    v-if="prepaidCount > 0"
                    class="rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
                >
                    {{ prepaidCount }} bulan dibayar di muka: tagihannya
                    langsung terbit dan berstatus lunas. Saat bulannya tiba,
                    client tidak ditagih lagi.
                </p>

                <div class="grid gap-2">
                    <Label for="history-collector">Collector</Label>
                    <Select v-model="collectorId">
                        <SelectTrigger id="history-collector">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none"
                                >Tanpa collector</SelectItem
                            >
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

                <Input v-model="reference" placeholder="Catatan (opsional)" />

                <p class="text-sm">
                    {{ rows.length }} bulan ×
                    {{ formatRupiah(client.package?.price ?? 0) }} =
                    <span class="font-semibold">{{ formatRupiah(total) }}</span>
                </p>
            </div>

            <p v-if="errorMessage" class="text-sm text-destructive">
                {{ errorMessage }}
            </p>

            <DialogFooter v-if="client">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="processing"
                    @click="submit(false)"
                >
                    Simpan &amp; Tutup
                </Button>
                <Button
                    type="button"
                    :disabled="processing"
                    @click="submit(true)"
                >
                    <Spinner v-if="processing" />
                    Simpan &amp; Client Berikutnya
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
