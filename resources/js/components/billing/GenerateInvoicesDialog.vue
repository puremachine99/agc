<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InvoiceController from '@/actions/App/Http/Controllers/Billing/InvoiceController';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { formatPeriod, formatRupiah } from '@/lib/format';

/** What the invoice page knows up front: which years can be billed. */
export type GenerationInfo = {
    /** From this year back to the first client's installation year. */
    years: number[];
    current_year: number;
    current_month: number;
    /** Invoices this month still lacks (the button's badge). */
    current_missing: number;
};

type Preview = {
    missing_count: number;
    missing_total: number;
    without_package_count: number;
    /** Active clients on a Rp0 package: nothing to bill. */
    free_count: number;
    /** Joined less than a month before a period's due date. */
    too_new_count: number;
    months: { month: number; missing_count: number; missing_total: number }[];
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    generation: GenerationInfo;
}>();

const WHOLE_YEAR = 'all';

const monthNames = [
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
];

const year = ref(String(props.generation.current_year));
const month = ref(String(props.generation.current_month));
const processing = ref(false);
const errorMessage = ref<string | null>(null);

const http = useHttp();
const preview = ref<Preview | null>(null);
const previewError = ref<string | null>(null);
let latestRequest = 0;

const isWholeYear = computed(() => month.value === WHOLE_YEAR);

/**
 * "Sepanjang" this year only runs up to the current month (the server does
 * the same); a past year runs to December.
 */
const wholeYearRange = computed(() => {
    const lastMonth =
        Number(year.value) < props.generation.current_year
            ? 12
            : props.generation.current_month;

    return lastMonth === 1
        ? monthNames[0]
        : `${monthNames[0].slice(0, 3)}–${monthNames[lastMonth - 1].slice(0, 3)}`;
});

const periodLabel = computed(() =>
    isWholeYear.value
        ? `sepanjang ${year.value} (${wholeYearRange.value})`
        : formatPeriod(Number(month.value), Number(year.value)),
);

function queryParams(): Record<string, number> {
    return isWholeYear.value
        ? { year: Number(year.value) }
        : { year: Number(year.value), month: Number(month.value) };
}

async function loadPreview() {
    const request = ++latestRequest;
    preview.value = null;
    previewError.value = null;

    try {
        const result = (await http.submit(
            InvoiceController.generatePreview({ query: queryParams() }),
        )) as Preview;

        // A slower answer for an earlier choice must not overwrite this one.
        if (request === latestRequest) {
            preview.value = result;
        }
    } catch {
        if (request === latestRequest) {
            previewError.value = 'Gagal menghitung tagihan. Coba lagi.';
        }
    }
}

watch(open, (isOpen) => {
    if (isOpen) {
        year.value = String(props.generation.current_year);
        month.value = String(props.generation.current_month);
        errorMessage.value = null;
        loadPreview();
    }
});

watch([year, month], () => {
    if (open.value) {
        errorMessage.value = null;
        loadPreview();
    }
});

/** Months of a whole-year run that will actually get invoices. */
const monthsWithBills = computed(
    () => preview.value?.months.filter((row) => row.missing_count > 0) ?? [],
);

/** Billing a month already over: those bills start out overdue. */
const includesPastMonths = computed(() => {
    const selectedYear = Number(year.value);
    const { current_year: currentYear, current_month: currentMonth } =
        props.generation;

    if (selectedYear < currentYear) {
        return true;
    }

    if (selectedYear > currentYear) {
        return false;
    }

    return isWholeYear.value
        ? monthsWithBills.value.some((row) => row.month < currentMonth)
        : Number(month.value) < currentMonth;
});

function submit() {
    if (!preview.value || preview.value.missing_count === 0) {
        return;
    }

    processing.value = true;
    errorMessage.value = null;

    router.post(InvoiceController.generate.url(), queryParams(), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
        onError: (errors) =>
            (errorMessage.value =
                Object.values(errors)[0] ?? 'Tagihan gagal dibuat. Coba lagi.'),
        onFinish: () => (processing.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Buat Tagihan</DialogTitle>
                <DialogDescription>
                    Membuat invoice untuk client aktif mulai bulan setelah
                    tanggal pasangnya. Bulan yang sudah punya tagihan dilewati,
                    jadi tidak akan ada tagihan dobel.
                </DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-4">
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-2">
                        <Label for="generate-month">Bulan</Label>
                        <Select v-model="month">
                            <SelectTrigger id="generate-month">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="WHOLE_YEAR">
                                    Sepanjang {{ year }} ({{ wholeYearRange }})
                                </SelectItem>
                                <SelectItem
                                    v-for="(name, index) in monthNames"
                                    :key="name"
                                    :value="String(index + 1)"
                                >
                                    {{ name }} {{ year }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="generate-year">Tahun</Label>
                        <Select v-model="year">
                            <SelectTrigger id="generate-year">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in generation.years"
                                    :key="option"
                                    :value="String(option)"
                                >
                                    {{ option }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div
                    class="rounded-lg border border-sidebar-border/70 bg-muted/40 p-3 text-sm dark:border-sidebar-border"
                >
                    <p v-if="previewError" class="text-destructive">
                        {{ previewError }}
                    </p>

                    <div v-else-if="!preview" class="flex flex-col gap-2">
                        <Skeleton class="h-4 w-3/4" />
                        <Skeleton class="h-4 w-1/2" />
                    </div>

                    <template v-else>
                        <p v-if="preview.missing_count > 0">
                            Akan dibuat
                            <strong>{{ preview.missing_count }} tagihan</strong>
                            {{ periodLabel }} senilai
                            <strong>{{
                                formatRupiah(preview.missing_total)
                            }}</strong>
                            (harga paket client saat ini).
                        </p>
                        <p v-else class="text-muted-foreground">
                            Tidak ada tagihan {{ periodLabel }} yang perlu
                            dibuat: semua client aktif sudah punya, atau belum
                            dipasang saat itu.
                        </p>

                        <ul
                            v-if="isWholeYear && monthsWithBills.length > 0"
                            class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 border-t border-sidebar-border/70 pt-3 text-xs dark:border-sidebar-border"
                        >
                            <li
                                v-for="row in monthsWithBills"
                                :key="row.month"
                                class="flex justify-between gap-2"
                            >
                                <span>{{ monthNames[row.month - 1] }}</span>
                                <span
                                    class="text-muted-foreground tabular-nums"
                                >
                                    {{ row.missing_count }} ·
                                    {{ formatRupiah(row.missing_total) }}
                                </span>
                            </li>
                        </ul>

                        <p
                            v-if="preview.without_package_count > 0"
                            class="mt-2 text-xs text-amber-600 dark:text-amber-400"
                        >
                            {{ preview.without_package_count }} client aktif
                            belum punya paket dan dilewati. Atur paketnya dulu
                            di Data Client.
                        </p>
                        <p
                            v-if="preview.too_new_count > 0"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            Client yang dipasang atau diaktifkan kembali di
                            bulan itu (atau sesudahnya) dilewati; tagihan
                            pertamanya bulan berikutnya. Bulan saat client
                            nonaktif tidak ditagih mundur.
                        </p>
                        <p
                            v-if="preview.free_count > 0"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            {{ preview.free_count }} client dengan paket Rp0
                            dilewati.
                        </p>
                    </template>
                </div>

                <p
                    v-if="includesPastMonths"
                    class="rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs"
                >
                    Bulan yang sudah lewat langsung tercatat
                    <strong>menunggak</strong>. Kalau client sudah membayar
                    bulan itu di luar aplikasi, input dulu lewat
                    <strong>Input Riwayat</strong> sebelum membuat tagihan.
                </p>

                <p v-if="errorMessage" class="text-sm text-destructive">
                    {{ errorMessage }}
                </p>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button variant="outline" :disabled="processing">
                        Batal
                    </Button>
                </DialogClose>
                <Button
                    :disabled="
                        processing || !preview || preview.missing_count === 0
                    "
                    @click="submit"
                >
                    <Spinner v-if="processing" />
                    Buat {{ preview?.missing_count ?? 0 }} Tagihan
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
