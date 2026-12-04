<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { ExternalLink, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ExpenseController from '@/actions/App/Http/Controllers/Finance/ExpenseController';
import ComparisonBars from '@/components/charts/ComparisonBars.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import BudgetControl from '@/components/finance/BudgetControl.vue';
import type { Budget } from '@/components/finance/BudgetControl.vue';
import ExpenseCategoriesDialog from '@/components/finance/ExpenseCategoriesDialog.vue';
import type { ExpenseCategoryOption } from '@/components/finance/ExpenseCategoriesDialog.vue';
import InputError from '@/components/InputError.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import type { SearchableOption } from '@/components/SearchableSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { formatRupiah } from '@/lib/format';
import { operasional } from '@/routes/finance';

type Expense = {
    id: number;
    spent_at: string;
    category: string;
    amount: number;
    description: string | null;
    receipt_link: string | null;
    client_id: number | null;
    client: { id: number; name: string } | null;
    is_recurring: boolean;
    creator: { id: number; name: string } | null;
};

type CategoryTotal = { category: string; label: string; total: number };

const props = defineProps<{
    selectedYear: number;
    selectedMonth: number;
    availableYears: number[];
    categories: Record<string, string>;
    categoryOptions: ExpenseCategoryOption[];
    clientOptions: { id: number; name: string }[];
    expenses: Expense[];
    categoryTotals: CategoryTotal[];
    budget: Budget | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Finance - Operasional', href: operasional() }],
    },
});

const viewMode = useViewMode('finance-expenses');

const monthOptions = [
    { value: '0', label: 'Setahun penuh' },
    { value: '1', label: 'Januari' },
    { value: '2', label: 'Februari' },
    { value: '3', label: 'Maret' },
    { value: '4', label: 'April' },
    { value: '5', label: 'Mei' },
    { value: '6', label: 'Juni' },
    { value: '7', label: 'Juli' },
    { value: '8', label: 'Agustus' },
    { value: '9', label: 'September' },
    { value: '10', label: 'Oktober' },
    { value: '11', label: 'November' },
    { value: '12', label: 'Desember' },
];

function formatDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(
        new Date(date.slice(0, 10)),
    );
}

function goTo(year: number | string, month: number | string) {
    router.get(
        operasional().url,
        { year: String(year), month: String(month) },
        { preserveScroll: true, preserveState: true },
    );
}

const periodLabel = computed(() => {
    if (props.selectedMonth === 0) {
        return `Tahun ${props.selectedYear}`;
    }

    const month = monthOptions.find(
        (m) => Number(m.value) === props.selectedMonth,
    );

    return `${month?.label ?? ''} ${props.selectedYear}`;
});

const monthTotal = computed(() =>
    props.expenses.reduce((sum, expense) => sum + expense.amount, 0),
);

const categoryBars = computed(() =>
    props.categoryTotals.map((row) => ({ label: row.label, value: row.total })),
);

const columns = [
    {
        key: 'spent_at',
        label: 'Tanggal',
        sortable: true,
        sortValue: (row: Expense) => row.spent_at,
    },
    { key: 'category', label: 'Kategori', sortable: true },
    { key: 'description', label: 'Keterangan' },
    {
        key: 'amount',
        label: 'Nominal',
        sortable: true,
        sortValue: (row: Expense) => row.amount,
    },
    { key: 'receipt_link', label: 'Bukti' },
];

const isFormOpen = ref(false);
const editing = ref<Expense | null>(null);
const spentAt = ref('');
const category = ref('');
const clientId = ref('');
const isRecurring = ref(false);
const amount = ref<number | string>('');
const categoriesOpen = ref(false);

/** Active categories by group, for the form's picker. */
const groupedCategories = computed(() =>
    (['fixed', 'per_client', 'other'] as const)
        .map((group) => ({
            group,
            label: {
                fixed: 'Pengeluaran tetap',
                per_client: 'Per client',
                other: 'Lainnya',
            }[group],
            items: props.categoryOptions.filter(
                (option) => option.group === group && option.is_active,
            ),
        }))
        .filter((group) => group.items.length > 0),
);

/** Budget template amounts by category key, shown beside each option. */
const budgetByCategory = computed<Record<string, number>>(() =>
    Object.fromEntries(
        (props.budget?.items ?? []).map((item) => [item.category, item.amount]),
    ),
);

/** Installation material and lent devices are booked against a client. */
const isPerClient = computed(
    () =>
        props.categoryOptions.find((option) => option.key === category.value)
            ?.group === 'per_client',
);

const clientSelectOptions = computed<SearchableOption[]>(() =>
    props.clientOptions.map((client) => ({
        value: String(client.id),
        label: client.name,
    })),
);
const description = ref('');
const removeReceipt = ref(false);

const formAction = computed(() =>
    editing.value
        ? ExpenseController.update.form(editing.value.id)
        : ExpenseController.store.form(),
);

function todayInSelectedPeriod(): string {
    const today = new Date();
    const isCurrentPeriod =
        today.getFullYear() === props.selectedYear &&
        (props.selectedMonth === 0 ||
            today.getMonth() + 1 === props.selectedMonth);
    const day = isCurrentPeriod ? today.getDate() : 1;
    const month = props.selectedMonth === 0 ? 1 : props.selectedMonth;

    return `${props.selectedYear}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function openCreate() {
    editing.value = null;
    spentAt.value = todayInSelectedPeriod();
    category.value = '';
    clientId.value = '';
    isRecurring.value = false;
    amount.value = '';
    description.value = '';
    removeReceipt.value = false;
    isFormOpen.value = true;
}

async function copyRecurring() {
    if (props.selectedMonth === 0) {
        return;
    }

    if (
        !(await confirmAction({
            title: `Salin pengeluaran rutin ke ${periodLabel.value}?`,
            description:
                'Pengeluaran bulan lalu yang ditandai rutin disalin ke bulan ini. Yang sudah disalin tidak digandakan.',
            confirmLabel: 'Salin',
        }))
    ) {
        return;
    }

    router.post(
        ExpenseController.copyRecurring.url(),
        { year: props.selectedYear, month: props.selectedMonth },
        { preserveScroll: true },
    );
}

function openEdit(expense: Expense) {
    editing.value = expense;
    spentAt.value = expense.spent_at.slice(0, 10);
    category.value = expense.category;
    clientId.value = expense.client_id ? String(expense.client_id) : '';
    isRecurring.value = expense.is_recurring;
    amount.value = expense.amount;
    description.value = expense.description ?? '';
    removeReceipt.value = false;
    isFormOpen.value = true;
}

async function destroyExpense(expense: Expense) {
    if (
        !(await confirmAction({
            title: `Hapus pengeluaran ${formatRupiah(expense.amount)} (${props.categories[expense.category]})?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(ExpenseController.destroy.url(expense.id), {
        preserveScroll: true,
    });
}
const { can } = usePermissions();
</script>

<template>
    <Head title="Finance - Operasional" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Operasional</h1>
                <p class="text-sm text-muted-foreground">
                    Catat pengeluaran operasional perusahaan — bandwidth, gaji,
                    perangkat, listrik, dan lainnya.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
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

                <ViewModeToggle v-model="viewMode" />

                <Button
                    v-if="can('expenses.update')"
                    variant="outline"
                    @click="categoriesOpen = true"
                >
                    Kategori
                </Button>

                <Button
                    v-if="can('expenses.create')"
                    variant="outline"
                    :disabled="selectedMonth === 0"
                    @click="copyRecurring"
                >
                    Salin pengeluaran rutin
                </Button>

                <Button v-if="can('expenses.create')" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Pengeluaran
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div class="grid grid-cols-2 gap-4 lg:col-span-1 lg:grid-cols-1">
                <StatTile
                    :label="`Total Pengeluaran — ${periodLabel}`"
                    :value="formatRupiah(monthTotal)"
                />
                <StatTile label="Jumlah Transaksi" :value="expenses.length" />
            </div>

            <div
                class="rounded-lg border border-sidebar-border/70 p-4 lg:col-span-2 dark:border-sidebar-border"
            >
                <h2 class="mb-4 text-sm font-medium">
                    Pengeluaran per Kategori — {{ periodLabel }}
                </h2>
                <ComparisonBars
                    v-if="categoryBars.length"
                    :items="categoryBars"
                    :format-value="formatRupiah"
                />
                <p
                    v-else
                    class="flex h-24 items-center justify-center text-sm text-muted-foreground"
                >
                    Belum ada pengeluaran pada periode ini.
                </p>
            </div>
        </div>

        <BudgetControl
            v-if="budget"
            :budget="budget"
            :categories="categoryOptions"
            :period-label="periodLabel"
            :selected-year="selectedYear"
            :selected-month="selectedMonth"
        />

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="expenses"
            :row-key="(row) => row.id"
        >
            <template #cell-spent_at="{ row }">
                {{ formatDate(row.spent_at) }}
            </template>
            <template #cell-category="{ row }">
                <Badge variant="secondary">{{
                    categories[row.category]
                }}</Badge>
                <span
                    v-if="row.client"
                    class="mt-1 block text-xs text-muted-foreground"
                >
                    {{ row.client.name }}
                </span>
            </template>
            <template #cell-description="{ row }">
                <span class="text-muted-foreground">
                    {{ row.description ?? '-' }}
                </span>
            </template>
            <template #cell-amount="{ row }">
                {{ formatRupiah(row.amount) }}
            </template>
            <template #cell-receipt_link="{ row }">
                <a
                    v-if="row.receipt_link"
                    :href="row.receipt_link"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1 text-sm underline underline-offset-4"
                >
                    Lihat
                    <ExternalLink class="size-3" />
                </a>
                <span v-else class="text-muted-foreground">-</span>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        v-if="can('expenses.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="can('expenses.delete')"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyExpense(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
            <template #empty>Belum ada pengeluaran pada periode ini.</template>
        </DataTable>

        <DataGrid v-else :items="expenses" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">
                                {{ formatRupiah(item.amount) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatDate(item.spent_at) }}
                            </p>
                        </div>
                        <div class="text-right">
                            <Badge variant="secondary">
                                {{ categories[item.category] }}
                            </Badge>
                            <p
                                v-if="item.client"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ item.client.name }}
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="item.description"
                        class="text-xs text-muted-foreground"
                    >
                        {{ item.description }}
                    </p>
                    <div class="mt-2 flex items-center justify-between gap-1">
                        <a
                            v-if="item.receipt_link"
                            :href="item.receipt_link"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1 text-xs underline underline-offset-4"
                        >
                            Lihat bukti
                            <ExternalLink class="size-3" />
                        </a>
                        <span v-else />
                        <div class="flex gap-1">
                            <Button
                                v-if="can('expenses.update')"
                                variant="ghost"
                                size="icon-sm"
                                @click="openEdit(item)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                v-if="can('expenses.delete')"
                                variant="ghost"
                                size="icon-sm"
                                @click="destroyExpense(item)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </div>
                </div>
            </template>
            <template #empty>Belum ada pengeluaran pada periode ini.</template>
        </DataGrid>

        <ExpenseCategoriesDialog
            v-model:open="categoriesOpen"
            :categories="categoryOptions"
        />

        <Dialog v-model:open="isFormOpen">
            <DialogContent class="sm:max-w-lg">
                <Form
                    v-bind="formAction"
                    @success="isFormOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{
                                editing
                                    ? 'Edit Pengeluaran'
                                    : 'Tambah Pengeluaran'
                            }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="spent_at">Tanggal</Label>
                            <Input
                                id="spent_at"
                                name="spent_at"
                                type="date"
                                v-model="spentAt"
                                required
                            />
                            <InputError :message="errors.spent_at" />
                        </div>
                        <div class="grid gap-2">
                            <Label>Kategori</Label>
                            <Select v-model="category">
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih kategori">
                                        {{
                                            categories[category] ??
                                            'Pilih kategori'
                                        }}
                                    </SelectValue>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup
                                        v-for="group in groupedCategories"
                                        :key="group.group"
                                    >
                                        <SelectLabel>{{
                                            group.label
                                        }}</SelectLabel>
                                        <SelectItem
                                            v-for="option in group.items"
                                            :key="option.key"
                                            :value="option.key"
                                        >
                                            {{ option.name }}
                                            <span
                                                v-if="
                                                    budgetByCategory[option.key]
                                                "
                                                class="ml-auto pl-3 text-xs text-muted-foreground tabular-nums"
                                            >
                                                {{
                                                    formatRupiah(
                                                        budgetByCategory[
                                                            option.key
                                                        ],
                                                    )
                                                }}
                                            </span>
                                        </SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="category"
                                :value="category"
                            />
                            <InputError :message="errors.category" />
                        </div>
                    </div>

                    <div v-if="isPerClient" class="grid gap-2">
                        <Label>Client</Label>
                        <SearchableSelect
                            v-model="clientId"
                            :options="clientSelectOptions"
                            placeholder="Pilih client"
                            search-placeholder="Cari nama client…"
                        />
                        <input
                            type="hidden"
                            name="client_id"
                            :value="clientId"
                        />
                        <InputError :message="errors.client_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="amount">Nominal</Label>
                        <MoneyInput
                            id="amount"
                            name="amount"
                            v-model="amount"
                            placeholder="mis. 6.400.000"
                            required
                        />
                        <InputError :message="errors.amount" />
                    </div>

                    <label class="flex items-start gap-2 text-sm">
                        <Checkbox
                            class="mt-0.5"
                            :model-value="isRecurring"
                            @update:model-value="
                                (v) => (isRecurring = v === true)
                            "
                        />
                        <span>
                            Pengeluaran rutin bulanan
                            <span class="block text-xs text-muted-foreground">
                                Bisa disalin ke bulan berikutnya dengan tombol
                                "Salin pengeluaran rutin".
                            </span>
                        </span>
                    </label>
                    <input
                        type="hidden"
                        name="is_recurring"
                        :value="isRecurring ? '1' : '0'"
                    />

                    <div class="grid gap-2">
                        <Label for="description">Keterangan</Label>
                        <textarea
                            id="description"
                            name="description"
                            v-model="description"
                            rows="3"
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                        <InputError :message="errors.description" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="receipt">
                            Bukti / Nota
                            <span class="font-normal text-muted-foreground">
                                (opsional)
                            </span>
                        </Label>
                        <Input
                            id="receipt"
                            name="receipt"
                            type="file"
                            accept="image/*"
                        />
                        <InputError :message="errors.receipt" />
                        <label
                            v-if="editing?.receipt_link"
                            class="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                :model-value="removeReceipt"
                                @update:model-value="
                                    (v) => (removeReceipt = v === true)
                                "
                            />
                            Hapus bukti yang sudah ada
                        </label>
                        <input
                            v-if="editing?.receipt_link"
                            type="hidden"
                            name="remove_receipt"
                            :value="removeReceipt ? '1' : '0'"
                        />
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Batal</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Simpan
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
