<script lang="ts">
export type Budget = {
    items: {
        id: number;
        category: string;
        label: string;
        amount: number;
        direction: 'max' | 'min';
        note: string | null;
        actual: number | null;
        is_mandatory: boolean;
        status: 'ok' | 'unpaid' | 'upcoming' | 'over' | 'under' | null;
    }[];
    unbudgeted: { category: string; label: string; actual: number }[];
};
</script>

<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    ClipboardList,
    Pencil,
    Plus,
    Sparkles,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BudgetItemController from '@/actions/App/Http/Controllers/Finance/BudgetItemController';
import type { ExpenseCategoryOption } from '@/components/finance/ExpenseCategoriesDialog.vue';
import InputError from '@/components/InputError.vue';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { formatRupiah } from '@/lib/format';

type Item = Budget['items'][number];

const props = defineProps<{
    budget: Budget;
    categories: ExpenseCategoryOption[];
    periodLabel: string;
    selectedYear: number;
    selectedMonth: number;
}>();

const { can } = usePermissions();

const comparing = computed(() => props.selectedMonth > 0);

const isRunningMonth = computed(() => {
    const today = new Date();

    return (
        props.selectedYear === today.getFullYear() &&
        props.selectedMonth === today.getMonth() + 1
    );
});

const sum = (values: number[]) => values.reduce((a, b) => a + b, 0);

const needsAction = (item: Item) =>
    item.status === 'unpaid' ||
    item.status === 'over' ||
    item.status === 'under';

/** Unpaid bills first, then other problems, then mandatory before optional. */
const rows = computed(() =>
    [...props.budget.items].sort(
        (a, b) =>
            Number(b.status === 'unpaid') - Number(a.status === 'unpaid') ||
            Number(needsAction(b)) - Number(needsAction(a)) ||
            Number(b.is_mandatory) - Number(a.is_mandatory) ||
            b.amount - a.amount,
    ),
);

const totals = computed(() => {
    const items = props.budget.items;
    const budget = sum(items.map((item) => item.amount));
    const actual =
        sum(items.map((item) => item.actual ?? 0)) +
        sum(props.budget.unbudgeted.map((row) => row.actual));
    const unpaid = items.filter((item) => item.status === 'unpaid');

    return {
        budget,
        actual,
        mandatory: sum(
            items.filter((i) => i.is_mandatory).map((i) => i.amount),
        ),
        unpaid: unpaid.length,
        unpaidAmount: sum(unpaid.map((item) => item.amount)),
        problems: items.filter(
            (item) => item.status === 'over' || item.status === 'under',
        ).length,
        healthy: items.filter((item) => item.status === 'ok').length,
        percent: budget > 0 ? Math.round((actual / budget) * 100) : 0,
    };
});

const percent = (item: Item) =>
    Math.round(((item.actual ?? 0) / item.amount) * 100);

const difference = (item: Item) => (item.actual ?? 0) - item.amount;

function signed(value: number): string {
    if (value === 0) {
        return formatRupiah(0);
    }

    return `${value > 0 ? '+' : '−'}${formatRupiah(Math.abs(value))}`;
}

const red = 'bg-red-500/15 text-red-700 dark:text-red-400';
const amber = 'bg-amber-500/15 text-amber-800 dark:text-amber-300';
const green = 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400';

/** An unpaid bill is only a warning while its month is still running. */
function look(item: Item) {
    switch (item.status) {
        case 'unpaid':
            return {
                label: 'Belum dibayar',
                badge: isRunningMonth.value ? amber : red,
                icon: CircleAlert,
            };
        case 'upcoming':
            return {
                label: 'Belum waktunya',
                badge: 'bg-muted text-muted-foreground',
                icon: CircleDashed,
            };
        case 'over':
            return { label: 'Over spend', badge: red, icon: CircleAlert };
        case 'under':
            return { label: 'Kurang', badge: red, icon: CircleAlert };
        default:
            return {
                label:
                    item.direction === 'min'
                        ? 'Tercapai'
                        : item.is_mandatory
                          ? 'Sudah dibayar'
                          : 'Sehat',
                badge: green,
                icon: CircleCheck,
            };
    }
}

/** The badge colours double as the text colour of the difference. */
const toneText = (item: Item) =>
    look(item)
        .badge.split(' ')
        .filter((name) => name.includes('text-'))
        .join(' ');

/** What was really spent per category in the selected month. */
function actualOf(category: string): number | null {
    if (!comparing.value) {
        return null;
    }

    return (
        props.budget.items.find((item) => item.category === category)?.actual ??
        props.budget.unbudgeted.find((row) => row.category === category)
            ?.actual ??
        0
    );
}

const groupOf = (category: string) =>
    props.categories.find((option) => option.key === category)?.group;

/* ---------- Add / edit one line ---------- */

const isFormOpen = ref(false);
const editing = ref<Item | null>(null);
const category = ref('');
const direction = ref<'max' | 'min'>('max');
const isMandatory = ref(false);
/** Follow the category's group until the user chooses for themselves. */
watch(category, (key) => {
    if (!editing.value) {
        isMandatory.value = groupOf(key) === 'fixed';
    }
});
const amount = ref<number | string>('');

/** Categories not yet in the template, plus the one being edited. */
const availableCategories = computed(() =>
    props.categories.filter(
        (option) =>
            option.key === editing.value?.category ||
            (option.is_active &&
                !props.budget.items.some(
                    (item) => item.category === option.key,
                )),
    ),
);

const formAction = computed(() =>
    editing.value
        ? BudgetItemController.update.form(editing.value.id)
        : BudgetItemController.store.form(),
);

const suggestion = computed(() =>
    category.value ? actualOf(category.value) : null,
);

function openForm(
    item: Item | null,
    preset?: { category: string; amount: number },
) {
    editing.value = item;
    category.value = item?.category ?? preset?.category ?? '';
    direction.value = item?.direction ?? 'max';
    isMandatory.value =
        item?.is_mandatory ?? groupOf(category.value) === 'fixed';
    amount.value = item?.amount ?? preset?.amount ?? '';
    isFormOpen.value = true;
}

async function destroyItem(item: Item) {
    if (
        !(await confirmAction({
            title: `Hapus budget ${item.label}?`,
            description: 'Catatan pengeluarannya tidak ikut terhapus.',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(BudgetItemController.destroy.url(item.id), {
        preserveScroll: true,
    });
}

/* ---------- Fill the template from the selected month ---------- */

const isTemplateOpen = ref(false);
const selected = ref<string[]>([]);
const isSavingTemplate = ref(false);

const templateRows = computed(() =>
    [
        ...props.budget.items
            .filter((item) => (item.actual ?? 0) > 0)
            .map((item) => ({
                category: item.category,
                label: item.label,
                actual: item.actual ?? 0,
                current: item.amount as number | null,
            })),
        ...props.budget.unbudgeted.map((row) => ({
            ...row,
            current: null as number | null,
        })),
    ]
        .filter((row) => groupOf(row.category) !== 'per_client')
        .sort((a, b) => b.actual - a.actual),
);

const selectedTotal = computed(() =>
    sum(
        templateRows.value
            .filter((row) => selected.value.includes(row.category))
            .map((row) => row.actual),
    ),
);

function openTemplate() {
    selected.value = templateRows.value
        .filter((row) => row.current !== Math.round(row.actual))
        .map((row) => row.category);
    isTemplateOpen.value = true;
}

function toggle(category: string, checked: boolean) {
    selected.value = checked
        ? [...selected.value, category]
        : selected.value.filter((key) => key !== category);
}

function saveTemplate() {
    router.post(
        BudgetItemController.fromMonth.url(),
        {
            year: props.selectedYear,
            month: props.selectedMonth,
            categories: selected.value,
        },
        {
            preserveScroll: true,
            onStart: () => (isSavingTemplate.value = true),
            onFinish: () => (isSavingTemplate.value = false),
            onSuccess: () => (isTemplateOpen.value = false),
        },
    );
}

const columns =
    'sm:grid-cols-[minmax(0,1.7fr)_repeat(3,minmax(0,1fr))_9rem_4.5rem]';
</script>

<template>
    <section
        class="rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
    >
        <header class="flex flex-wrap items-start justify-between gap-3 p-4">
            <div class="max-w-prose">
                <h2 class="font-medium">Budget Bulanan — {{ periodLabel }}</h2>
                <p class="text-sm text-muted-foreground">
                    Pengeluaran ideal tiap bulan dibandingkan dengan yang
                    benar-benar keluar. Satu template dipakai untuk semua bulan.
                </p>
            </div>
            <div
                v-if="can('expenses.update') && budget.items.length"
                class="flex flex-wrap gap-2"
            >
                <Button
                    v-if="comparing && templateRows.length"
                    variant="outline"
                    size="sm"
                    @click="openTemplate"
                >
                    <Sparkles class="size-4" aria-hidden="true" />
                    Isi dari pengeluaran bulan ini
                </Button>
                <Button size="sm" @click="openForm(null)">
                    <Plus class="size-4" aria-hidden="true" />
                    Tambah pos
                </Button>
            </div>
        </header>

        <!-- Empty state -->
        <div
            v-if="budget.items.length === 0"
            class="flex flex-col items-center gap-3 border-t px-4 py-10 text-center"
        >
            <ClipboardList
                class="size-10 text-muted-foreground"
                aria-hidden="true"
            />
            <div class="max-w-md space-y-1">
                <p class="font-medium">Belum ada template budget</p>
                <p class="text-sm text-muted-foreground">
                    Cara tercepat: pakai pengeluaran
                    {{ comparing ? periodLabel : 'satu bulan' }} sebagai
                    template, lalu ubah nilainya sesuai target.
                </p>
            </div>
            <div v-if="can('expenses.update')" class="flex flex-wrap gap-2">
                <Button
                    v-if="comparing && templateRows.length"
                    @click="openTemplate"
                >
                    <Sparkles class="size-4" aria-hidden="true" />
                    Buat dari pengeluaran {{ periodLabel }}
                </Button>
                <Button variant="outline" @click="openForm(null)">
                    <Plus class="size-4" aria-hidden="true" />
                    Tambah manual
                </Button>
            </div>
            <p v-if="!comparing" class="text-xs text-muted-foreground">
                Pilih satu bulan di atas untuk memakai pengeluarannya.
            </p>
        </div>

        <template v-else>
            <!-- Summary -->
            <div class="grid gap-3 border-t p-4 sm:grid-cols-3">
                <div class="rounded-md bg-muted/50 p-3">
                    <p class="text-xs text-muted-foreground">Total budget</p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ formatRupiah(totals.budget) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ budget.items.length }} pos · wajib
                        {{ formatRupiah(totals.mandatory) }}
                    </p>
                </div>
                <template v-if="comparing">
                    <div class="rounded-md bg-muted/50 p-3">
                        <p class="text-xs text-muted-foreground">
                            Pengeluaran asli
                        </p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ formatRupiah(totals.actual) }}
                        </p>
                        <p
                            class="text-xs"
                            :class="
                                totals.actual > totals.budget
                                    ? 'text-red-700 dark:text-red-400'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ totals.percent }}% dari budget
                        </p>
                    </div>
                    <div class="rounded-md bg-muted/50 p-3">
                        <p class="text-xs text-muted-foreground">Kondisi</p>
                        <p class="flex flex-wrap gap-x-3 text-lg font-semibold">
                            <span
                                v-if="totals.unpaid"
                                class="text-red-700 dark:text-red-400"
                            >
                                {{ totals.unpaid }} belum dibayar
                            </span>
                            <span
                                v-if="totals.problems"
                                class="text-red-700 dark:text-red-400"
                            >
                                {{ totals.problems }} perlu dicek
                            </span>
                            <span
                                class="text-emerald-700 dark:text-emerald-400"
                            >
                                {{ totals.healthy }} aman
                            </span>
                        </p>
                        <p class="text-xs text-muted-foreground">
                            <template v-if="totals.unpaid">
                                Tagihan wajib belum tercatat:
                                {{ formatRupiah(totals.unpaidAmount) }}
                            </template>
                            <template v-else>
                                Tidak ada tagihan wajib yang tertinggal
                            </template>
                        </p>
                    </div>
                </template>
                <p
                    v-else
                    class="self-center text-sm text-muted-foreground sm:col-span-2"
                >
                    Pilih satu bulan di atas untuk membandingkan dengan
                    pengeluaran asli.
                </p>
            </div>

            <p
                v-if="comparing && isRunningMonth"
                class="border-t bg-amber-500/10 px-4 py-2 text-xs text-amber-800 dark:text-amber-300"
            >
                {{ periodLabel }} masih berjalan, angkanya masih bisa berubah.
            </p>

            <!-- Column headers (desktop) -->
            <div
                class="hidden gap-4 border-t px-4 py-2 text-xs font-medium text-muted-foreground sm:grid"
                :class="columns"
            >
                <span>Pos pengeluaran</span>
                <span class="text-right">Budget</span>
                <span class="text-right">Asli</span>
                <span class="text-right">Selisih</span>
                <span>Status</span>
                <span class="sr-only">Aksi</span>
            </div>

            <ul class="divide-y border-t">
                <li
                    v-for="item in rows"
                    :key="item.id"
                    class="grid grid-cols-2 items-center gap-x-4 gap-y-2 px-4 py-3 text-sm sm:grid"
                    :class="[columns, needsAction(item) ? 'bg-red-500/5' : '']"
                >
                    <div class="col-span-2 min-w-0 space-y-1.5 sm:col-span-1">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            {{ item.label }}
                            <span
                                class="rounded border px-1.5 text-xs font-normal"
                                :class="
                                    item.is_mandatory
                                        ? 'border-foreground/40'
                                        : 'border-dashed text-muted-foreground'
                                "
                            >
                                {{
                                    item.is_mandatory ? 'Wajib' : 'Tidak wajib'
                                }}
                            </span>
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                item.direction === 'max'
                                    ? 'Makin sedikit makin baik'
                                    : 'Makin banyak makin baik'
                            }}
                            <template v-if="item.note">
                                · {{ item.note }}
                            </template>
                        </p>
                        <div
                            v-if="item.actual !== null"
                            class="h-1.5 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="percent(item)"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-label="`${item.label}: ${percent(item)}% dari budget`"
                        >
                            <div
                                class="h-full rounded-full"
                                :class="
                                    needsAction(item)
                                        ? 'bg-red-500'
                                        : 'bg-emerald-500'
                                "
                                :style="{
                                    width: `${Math.min(percent(item), 100)}%`,
                                }"
                            />
                        </div>
                    </div>

                    <p class="tabular-nums sm:text-right">
                        <span
                            class="block text-xs text-muted-foreground sm:hidden"
                        >
                            Budget
                        </span>
                        {{ formatRupiah(item.amount) }}
                    </p>

                    <p class="tabular-nums sm:text-right">
                        <span
                            class="block text-xs text-muted-foreground sm:hidden"
                        >
                            Asli
                        </span>
                        <template v-if="item.actual !== null">
                            <span class="font-semibold">
                                {{ formatRupiah(item.actual) }}
                            </span>
                            <span class="block text-xs text-muted-foreground">
                                {{ percent(item) }}%
                            </span>
                        </template>
                        <span v-else class="text-muted-foreground">—</span>
                    </p>

                    <p class="tabular-nums sm:text-right">
                        <span
                            class="block text-xs text-muted-foreground sm:hidden"
                        >
                            Selisih
                        </span>
                        <span
                            v-if="item.actual !== null"
                            class="font-medium"
                            :class="toneText(item)"
                        >
                            {{ signed(difference(item)) }}
                        </span>
                        <span v-else class="text-muted-foreground">—</span>
                    </p>

                    <div>
                        <span
                            v-if="item.actual !== null"
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="look(item).badge"
                        >
                            <component
                                :is="look(item).icon"
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ look(item).label }}
                        </span>
                    </div>

                    <div
                        v-if="can('expenses.update')"
                        class="flex justify-end gap-1"
                    >
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`Ubah budget ${item.label}`"
                            @click="openForm(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`Hapus budget ${item.label}`"
                            @click="destroyItem(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </li>
            </ul>

            <!-- Spending without a budget line -->
            <div
                v-if="budget.unbudgeted.length"
                class="space-y-2 border-t px-4 py-3 text-sm"
            >
                <p class="font-medium">
                    Di luar budget
                    <span class="font-normal text-muted-foreground">
                        · keluar di {{ periodLabel }}, tapi belum ada pos
                        budgetnya
                    </span>
                </p>
                <ul class="space-y-1">
                    <li
                        v-for="row in budget.unbudgeted"
                        :key="row.category"
                        class="flex items-center justify-between gap-3"
                    >
                        <span class="min-w-0">{{ row.label }}</span>
                        <span class="flex items-center gap-2">
                            <span class="tabular-nums">
                                {{ formatRupiah(row.actual) }}
                            </span>
                            <Button
                                v-if="can('expenses.update')"
                                variant="ghost"
                                size="sm"
                                @click="
                                    openForm(null, {
                                        category: row.category,
                                        amount: Math.round(row.actual),
                                    })
                                "
                            >
                                <Plus class="size-4" aria-hidden="true" />
                                Jadikan pos
                            </Button>
                        </span>
                    </li>
                </ul>
            </div>
        </template>

        <!-- Fill from month -->
        <Dialog v-model:open="isTemplateOpen">
            <DialogContent class="flex max-h-[90dvh] flex-col sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle
                        >Isi template dari {{ periodLabel }}</DialogTitle
                    >
                    <DialogDescription>
                        Nilai budget diisi sama dengan pengeluaran asli bulan
                        itu. Sifat dan catatan pos yang sudah ada tidak berubah.
                    </DialogDescription>
                </DialogHeader>

                <ul class="min-h-0 divide-y overflow-y-auto rounded-md border">
                    <li v-for="row in templateRows" :key="row.category">
                        <label
                            class="flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm hover:bg-muted/50"
                        >
                            <Checkbox
                                :model-value="selected.includes(row.category)"
                                @update:model-value="
                                    (v) => toggle(row.category, v === true)
                                "
                            />
                            <span class="min-w-0 flex-1">
                                {{ row.label }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    <template v-if="row.current === null">
                                        Pos baru
                                    </template>
                                    <template
                                        v-else-if="
                                            row.current ===
                                            Math.round(row.actual)
                                        "
                                    >
                                        Sudah sama dengan budget
                                    </template>
                                    <template v-else>
                                        Budget sekarang
                                        {{ formatRupiah(row.current) }}
                                    </template>
                                </span>
                            </span>
                            <span class="font-medium tabular-nums">
                                {{ formatRupiah(row.actual) }}
                            </span>
                        </label>
                    </li>
                </ul>

                <p class="flex justify-between text-sm">
                    <span class="text-muted-foreground">
                        {{ selected.length }} pos dipilih
                    </span>
                    <span class="font-semibold tabular-nums">
                        {{ formatRupiah(selectedTotal) }}
                    </span>
                </p>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button
                        :disabled="selected.length === 0 || isSavingTemplate"
                        @click="saveTemplate"
                    >
                        <Spinner v-if="isSavingTemplate" />
                        Simpan ke template
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Add / edit one line -->
        <Dialog v-model:open="isFormOpen">
            <DialogContent class="sm:max-w-md">
                <Form
                    v-bind="formAction"
                    :options="{ preserveScroll: true }"
                    @success="isFormOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{
                                editing
                                    ? 'Ubah pos budget'
                                    : 'Tambah pos budget'
                            }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label>Kategori pengeluaran</Label>
                        <Select v-model="category">
                            <SelectTrigger>
                                <SelectValue placeholder="Pilih kategori" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in availableCategories"
                                    :key="option.key"
                                    :value="option.key"
                                >
                                    {{ option.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <input
                            type="hidden"
                            name="category"
                            :value="category"
                        />
                        <InputError :message="errors.category" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="budget-amount">Nilai ideal per bulan</Label>
                        <MoneyInput
                            id="budget-amount"
                            name="amount"
                            v-model="amount"
                            placeholder="mis. 6.400.000"
                            required
                        />
                        <p
                            v-if="suggestion"
                            class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground"
                        >
                            Pengeluaran {{ periodLabel }}:
                            {{ formatRupiah(suggestion) }}
                            <button
                                type="button"
                                class="font-medium text-foreground underline underline-offset-4"
                                @click="amount = Math.round(suggestion)"
                            >
                                Pakai nilai ini
                            </button>
                        </p>
                        <InputError :message="errors.amount" />
                    </div>

                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-md border p-3 text-sm"
                    >
                        <Checkbox
                            class="mt-0.5"
                            :model-value="isMandatory"
                            @update:model-value="
                                (v) => (isMandatory = v === true)
                            "
                        />
                        <span>
                            <span class="font-medium">Wajib tiap bulan</span>
                            <span class="block text-xs text-muted-foreground">
                                Mis. bandwidth, gaji, pajak. Kalau belum ada
                                catatannya, ditandai "Belum dibayar".
                            </span>
                        </span>
                    </label>
                    <input
                        type="hidden"
                        name="is_mandatory"
                        :value="isMandatory ? '1' : '0'"
                    />

                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-sm font-medium">Sifat</legend>
                        <label
                            v-for="option in [
                                {
                                    value: 'max',
                                    title: 'Makin sedikit makin baik',
                                    hint: 'Batas maksimal, mis. listrik, bensin. Lewat budget = over spend.',
                                },
                                {
                                    value: 'min',
                                    title: 'Makin banyak makin baik',
                                    hint: 'Target minimal, mis. tabungan, perawatan alat. Kurang dari budget = belum tercapai.',
                                },
                            ] as const"
                            :key="option.value"
                            class="flex cursor-pointer gap-3 rounded-md border p-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                        >
                            <input
                                v-model="direction"
                                type="radio"
                                name="direction"
                                :value="option.value"
                                class="mt-0.5 accent-primary"
                            />
                            <span>
                                <span class="font-medium">{{
                                    option.title
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ option.hint }}
                                </span>
                            </span>
                        </label>
                        <InputError :message="errors.direction" />
                    </fieldset>

                    <div class="grid gap-2">
                        <Label for="budget-note">Catatan (opsional)</Label>
                        <Input
                            id="budget-note"
                            name="note"
                            :default-value="editing?.note ?? ''"
                        />
                        <InputError :message="errors.note" />
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button">
                                Batal
                            </Button>
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Simpan
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </section>
</template>
