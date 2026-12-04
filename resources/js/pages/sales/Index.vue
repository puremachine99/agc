<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import SalesController from '@/actions/App/Http/Controllers/SalesController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { groupSalesByKepala } from '@/lib/sales-hierarchy';
import { index } from '@/routes/sales';

type KepalaOption = {
    id: number;
    name: string;
};

type Sales = {
    id: number;
    user_id: number;
    parent_sales_id: number | null;
    name: string;
    phone: string | null;
    bank_name: string | null;
    bank_account_number: string | null;
    bank_account_name: string | null;
    status: 'active' | 'inactive';
    user: { id: number; name: string; email: string };
    parent_sales: { id: number; name: string } | null;
    clients_count: number;
    child_sales_count: number;
    can_delete: boolean;
};

const props = defineProps<{
    sales: Sales[];
    kepalaOptions: KepalaOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Data Sales', href: index() }],
    },
});

const viewMode = useViewMode('sales');

/** Kepala as rows, their referrals as sub-rows under them. */
const hierarchy = computed(() => groupSalesByKepala(props.sales));

const kepalaCount = computed(
    () => props.sales.filter((sale) => sale.parent_sales_id === null).length,
);
const referralCount = computed(
    () => props.sales.filter((sale) => sale.parent_sales_id !== null).length,
);

const isDialogOpen = ref(false);
const editing = ref<Sales | null>(null);
const status = ref<'active' | 'inactive'>('active');
const parentSalesId = ref<string>('');

const {
    isDialogOpen: isConfirmPasswordOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

async function destroySales(sale: Sales) {
    if (
        !(await confirmAction({
            title: `Hapus permanen sales "${sale.name}"?`,
            description:
                'Untuk sales yang salah input. Hanya bisa kalau belum punya client, komisi, atau referral. Akun penggunanya tetap ada.',
            confirmLabel: 'Hapus Permanen',
            destructive: true,
        }))
    ) {
        return;
    }

    withConfirmedPassword(() =>
        router.delete(SalesController.destroy.url(sale.id), {
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    (Object.values(errors)[0] as string | undefined) ??
                        'Sales gagal dihapus.',
                ),
        }),
    );
}

const formAction = computed(() =>
    editing.value ? SalesController.update.form(editing.value.id) : null,
);

const availableKepalaOptions = computed(() =>
    props.kepalaOptions.filter((k) => k.id !== editing.value?.id),
);

const columns = [
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'email', label: 'Email' },
    { key: 'parent', label: 'Sales Kepala' },
    { key: 'clients', label: 'Client Ditangani' },
    { key: 'status', label: 'Status' },
];

function openEdit(sale: Sales) {
    editing.value = sale;
    status.value = sale.status;
    parentSalesId.value = sale.parent_sales_id
        ? String(sale.parent_sales_id)
        : '';
    isDialogOpen.value = true;
}
const { can } = usePermissions();
</script>

<template>
    <Head title="Data Sales" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Data Sales</h1>
                <p class="text-sm text-muted-foreground">
                    Hierarki sales kepala &amp; referral. Profil sales dibuat
                    otomatis lewat halaman Pengguna saat sebuah akun diberi role
                    "sales" — di sini kamu cuma atur siapa kepalanya dan status
                    aktif/nonaktifnya.
                </p>
            </div>
            <ViewModeToggle v-model="viewMode" />
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <StatTile label="Total Sales" :value="sales.length" />
            <StatTile label="Kepala" :value="kepalaCount" />
            <StatTile label="Referral" :value="referralCount" />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="hierarchy.roots"
            :child-rows="hierarchy.referralsOf"
            default-expanded
            :search-value="
                (row) => `${row.name} ${row.user.email} ${row.phone ?? ''}`
            "
            :row-key="(row) => row.id"
        >
            <template #cell-email="{ row }">
                {{ row.user.email }}
            </template>
            <template #cell-parent="{ row }">
                <span v-if="row.parent_sales">{{ row.parent_sales.name }}</span>
                <span v-else class="text-muted-foreground">Kepala</span>
                <Badge
                    v-if="row.child_sales_count > 0"
                    variant="outline"
                    class="ml-1"
                >
                    {{ row.child_sales_count }} referral
                </Badge>
            </template>
            <template #cell-clients="{ row }">
                {{ row.clients_count }}
            </template>
            <template #cell-status="{ row }">
                <Badge
                    :variant="row.status === 'active' ? 'default' : 'secondary'"
                >
                    {{ row.status === 'active' ? 'Aktif' : 'Nonaktif' }}
                </Badge>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        v-if="can('sales.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="can('sales.delete') && row.can_delete"
                        variant="ghost"
                        size="icon-sm"
                        title="Hapus permanen"
                        @click="destroySales(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="sales" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.user.email }}
                            </p>
                        </div>
                        <Badge
                            :variant="
                                item.status === 'active'
                                    ? 'default'
                                    : 'secondary'
                            "
                        >
                            {{
                                item.status === 'active' ? 'Aktif' : 'Nonaktif'
                            }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Kepala:
                        {{
                            item.parent_sales
                                ? item.parent_sales.name
                                : '(sales kepala)'
                        }}
                        <span v-if="item.child_sales_count > 0">
                            · {{ item.child_sales_count }} referral</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Client ditangani: {{ item.clients_count }}
                    </p>
                    <div class="mt-2 flex justify-end gap-1">
                        <Button
                            v-if="can('sales.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="can('sales.delete') && item.can_delete"
                            variant="ghost"
                            size="icon-sm"
                            title="Hapus permanen"
                            @click="destroySales(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>

        <Dialog v-model:open="isDialogOpen">
            <DialogContent v-if="editing && formAction" class="sm:max-w-md">
                <Form
                    v-bind="formAction"
                    @success="isDialogOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle
                            >Edit Sales — {{ editing.name }}</DialogTitle
                        >
                    </DialogHeader>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="name">Nama</Label>
                            <Input
                                id="name"
                                name="name"
                                :default-value="editing.name"
                                required
                            />
                            <InputError :message="errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="phone">No. HP</Label>
                            <Input
                                id="phone"
                                name="phone"
                                :default-value="editing.phone ?? ''"
                            />
                            <InputError :message="errors.phone" />
                        </div>
                    </div>

                    <div class="grid gap-2 rounded-md border p-3">
                        <p class="text-sm font-medium">Rekening payroll</p>
                        <p class="text-xs text-muted-foreground">
                            Tujuan transfer komisi bulanan.
                        </p>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid gap-2">
                                <Label for="bank_name">Bank</Label>
                                <Input
                                    id="bank_name"
                                    name="bank_name"
                                    placeholder="mis. BRI"
                                    :default-value="editing.bank_name ?? ''"
                                />
                                <InputError :message="errors.bank_name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="bank_account_number"
                                    >No. Rekening</Label
                                >
                                <Input
                                    id="bank_account_number"
                                    name="bank_account_number"
                                    inputmode="numeric"
                                    :default-value="
                                        editing.bank_account_number ?? ''
                                    "
                                />
                                <InputError
                                    :message="errors.bank_account_number"
                                />
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <Label for="bank_account_name"
                                >Atas Nama (sesuai buku tabungan)</Label
                            >
                            <Input
                                id="bank_account_name"
                                name="bank_account_name"
                                :default-value="editing.bank_account_name ?? ''"
                            />
                            <InputError :message="errors.bank_account_name" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label>Sales Kepala</Label>
                        <Select v-model="parentSalesId">
                            <SelectTrigger>
                                <SelectValue
                                    placeholder="(Jadikan sales kepala)"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="k in availableKepalaOptions"
                                    :key="k.id"
                                    :value="String(k.id)"
                                >
                                    {{ k.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="editing.child_sales_count > 0"
                            class="text-xs text-muted-foreground"
                        >
                            Sales ini sudah punya
                            {{ editing.child_sales_count }}
                            referral, jadi tidak bisa dijadikan referral dari
                            sales lain.
                        </p>
                        <input
                            type="hidden"
                            name="parent_sales_id"
                            :value="parentSalesId"
                        />
                        <InputError :message="errors.parent_sales_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Status</Label>
                        <Select v-model="status">
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="active">Aktif</SelectItem>
                                <SelectItem value="inactive"
                                    >Nonaktif</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <input type="hidden" name="status" :value="status" />
                        <InputError :message="errors.status" />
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

        <ConfirmPasswordDialog
            v-model:open="isConfirmPasswordOpen"
            @confirmed="handleConfirmed"
        />
    </div>
</template>
