<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import DamageItemController from '@/actions/App/Http/Controllers/DamageItemController';
import DataTable from '@/components/data-view/DataTable.vue';
import InputError from '@/components/InputError.vue';
import MoneyInput from '@/components/MoneyInput.vue';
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
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { formatRupiah } from '@/lib/format';
import { index } from '@/routes/damage-items';

type DamageItem = {
    id: number;
    name: string;
    category: 'repair' | 'equipment';
    requires_modem_sn: boolean;
    expense_category: string | null;
    cost: number;
    is_active: boolean;
    work_order_items_count: number;
};

const props = defineProps<{
    damageItems: DamageItem[];
    expenseCategories: { key: string; name: string; group: string }[];
}>();

function expenseCategoryName(key: string | null): string | null {
    return props.expenseCategories.find((c) => c.key === key)?.name ?? null;
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Daftar Kerusakan', href: index() }],
    },
});

const columns = [
    { key: 'name', label: 'Kerusakan', sortable: true },
    { key: 'category', label: 'Jenis', sortable: true },
    {
        key: 'work_order_items_count',
        label: 'Dipakai di WO',
        sortable: true,
        sortValue: (row: DamageItem) => row.work_order_items_count,
    },
    { key: 'is_active', label: 'Status', sortable: true },
];

const isFormOpen = ref(false);
const editing = ref<DamageItem | null>(null);
const name = ref('');
const category = ref<'repair' | 'equipment'>('repair');
const requiresModemSn = ref(false);
const expenseCategory = ref('none');
const cost = ref<number | string>(0);
const isActive = ref<'1' | '0'>('1');

const formAction = computed(() =>
    editing.value
        ? DamageItemController.update.form(editing.value.id)
        : DamageItemController.store.form(),
);

function openCreate() {
    editing.value = null;
    name.value = '';
    category.value = 'repair';
    requiresModemSn.value = false;
    expenseCategory.value = 'none';
    cost.value = 0;
    isActive.value = '1';
    isFormOpen.value = true;
}

function openEdit(item: DamageItem) {
    editing.value = item;
    name.value = item.name;
    category.value = item.category;
    requiresModemSn.value = item.requires_modem_sn;
    expenseCategory.value = item.expense_category ?? 'none';
    cost.value = item.cost;
    isActive.value = item.is_active ? '1' : '0';
    isFormOpen.value = true;
}

async function destroyDamageItem(item: DamageItem) {
    if (
        !(await confirmAction({
            title: `Hapus "${item.name}" dari daftar kerusakan?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(DamageItemController.destroy.url(item.id), {
        preserveScroll: true,
    });
}
const { can } = usePermissions();
</script>

<template>
    <Head title="Daftar Kerusakan" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Daftar Kerusakan</h1>
                <p class="text-sm text-muted-foreground">
                    Perbaikan dan alat tambahan yang dipilih admin di work
                    order, supaya teknisi tahu apa yang harus dibawa.
                </p>
            </div>
            <Button v-if="can('damage_items.create')" @click="openCreate">
                <Plus class="size-4" />
                Tambah Kerusakan
            </Button>
        </div>

        <DataTable
            :columns="columns"
            :rows="damageItems"
            :row-key="(row) => row.id"
        >
            <template #cell-category="{ row }">
                {{
                    row.category === 'equipment' ? 'Alat tambahan' : 'Perbaikan'
                }}
                <span
                    v-if="row.requires_modem_sn"
                    class="block text-xs text-muted-foreground"
                >
                    Wajib isi SN modem baru
                </span>
                <span
                    v-if="row.expense_category && row.cost > 0"
                    class="block text-xs text-muted-foreground"
                >
                    Finance: {{ expenseCategoryName(row.expense_category) }} ·
                    {{ formatRupiah(row.cost) }}
                </span>
            </template>
            <template #cell-is_active="{ row }">
                <Badge :variant="row.is_active ? 'default' : 'secondary'">
                    {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                </Badge>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        v-if="can('damage_items.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="can('damage_items.delete')"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyDamageItem(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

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
                                editing ? 'Edit Kerusakan' : 'Tambah Kerusakan'
                            }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label for="name">Nama Kerusakan</Label>
                        <Input
                            id="name"
                            name="name"
                            v-model="name"
                            placeholder="mis. Ganti adaptor"
                            required
                        />
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label>Jenis</Label>
                            <Select v-model="category">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="repair"
                                        >Perbaikan</SelectItem
                                    >
                                    <SelectItem value="equipment"
                                        >Alat tambahan</SelectItem
                                    >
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
                            <Label>Status</Label>
                            <Select v-model="isActive">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="1">Aktif</SelectItem>
                                    <SelectItem value="0">Nonaktif</SelectItem>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="is_active"
                                :value="isActive"
                            />
                            <InputError :message="errors.is_active" />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label>Catat ke Finance sebagai</Label>
                            <Select v-model="expenseCategory">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none"
                                        >Tidak dicatat</SelectItem
                                    >
                                    <SelectItem
                                        v-for="option in expenseCategories"
                                        :key="option.key"
                                        :value="option.key"
                                    >
                                        {{ option.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="expense_category"
                                :value="
                                    expenseCategory === 'none'
                                        ? ''
                                        : expenseCategory
                                "
                            />
                            <InputError :message="errors.expense_category" />
                        </div>
                        <div
                            v-if="expenseCategory !== 'none'"
                            class="grid gap-2"
                        >
                            <Label for="cost">Harga</Label>
                            <MoneyInput id="cost" name="cost" v-model="cost" />
                            <InputError :message="errors.cost" />
                        </div>
                    </div>
                    <p
                        v-if="expenseCategory !== 'none'"
                        class="-mt-2 text-xs text-muted-foreground"
                    >
                        Saat work order di-ACC, harga ini dicatat sebagai
                        pengeluaran client tersebut di Finance.
                    </p>

                    <label
                        v-if="category === 'repair'"
                        class="flex items-start gap-2 text-sm"
                    >
                        <Checkbox
                            class="mt-0.5"
                            :model-value="requiresModemSn"
                            @update:model-value="
                                (checked) =>
                                    (requiresModemSn = checked === true)
                            "
                        />
                        <span>
                            Ganti modem: teknisi wajib mengisi SN modem baru
                        </span>
                    </label>
                    <input
                        type="hidden"
                        name="requires_modem_sn"
                        :value="
                            category === 'repair' && requiresModemSn ? 1 : 0
                        "
                    />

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
