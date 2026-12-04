<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import PackageController from '@/actions/App/Http/Controllers/PackageController';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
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
import { useViewMode } from '@/composables/useViewMode';
import { formatRupiah } from '@/lib/format';
import { index } from '@/routes/packages';

type Package = {
    id: number;
    /** Sales sharing this package; empty means a general package. */
    sales: { id: number; name: string }[];
    name: string;
    speed_mbps: number | null;
    description: string | null;
    price: number;
    is_active: boolean;
    clients_count: number;
};

const props = defineProps<{
    packages: Package[];
    salesOptions: { id: number; name: string }[];
    ownSalesId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pricelist', href: index() }],
    },
});

const viewMode = useViewMode('packages');

const { can } = usePermissions();

/** May manage every sales' pricelist, not just their own. */
const isAdmin = computed(() => can('packages.manage_all'));
const canCreate = computed(
    () =>
        can('packages.create') && (isAdmin.value || props.ownSalesId !== null),
);

/** Admins manage everything; a sales only a package that is theirs alone. */
function ownsPackage(pkg: Package): boolean {
    return (
        isAdmin.value ||
        (pkg.sales.length === 1 && pkg.sales[0].id === props.ownSalesId)
    );
}

function canEdit(pkg: Package): boolean {
    return can('packages.update') && ownsPackage(pkg);
}

function canDelete(pkg: Package): boolean {
    return can('packages.delete') && ownsPackage(pkg);
}

function ownerLabel(pkg: Package): string {
    return pkg.sales.length === 0
        ? 'Umum (semua sales)'
        : pkg.sales.map((sales) => sales.name).join(', ');
}

function speedLabel(pkg: Package): string {
    return pkg.speed_mbps ? `${pkg.speed_mbps} Mbps` : '-';
}

const activePackageCount = computed(
    () => props.packages.filter((pkg) => pkg.is_active).length,
);

/**
 * "Milik" (which sales a package belongs to) only means something to a user
 * managing every sales' pricelist; everyone else only sees their own.
 */
const columns = computed(() => [
    { key: 'name', label: 'Nama Paket', sortable: true },
    {
        key: 'speed_mbps',
        label: 'Kecepatan',
        sortable: true,
        sortValue: (row: Package) => row.speed_mbps,
    },
    ...(isAdmin.value
        ? [
              {
                  key: 'owner',
                  label: 'Milik',
                  sortable: true,
                  sortValue: (row: Package) => ownerLabel(row),
              },
          ]
        : []),
    {
        key: 'price',
        label: 'Harga',
        sortable: true,
        sortValue: (row: Package) => row.price,
    },
    {
        key: 'clients_count',
        label: 'Client Terpasang',
        sortable: true,
        sortValue: (row: Package) => row.clients_count,
    },
    { key: 'is_active', label: 'Status', sortable: true },
]);

const detailPackage = ref<Package | null>(null);
const isDetailOpen = ref(false);

function openDetail(pkg: Package) {
    detailPackage.value = pkg;
    isDetailOpen.value = true;
}

const isFormOpen = ref(false);
const editing = ref<Package | null>(null);
const name = ref('');
const salesIds = ref<number[]>([]);

function toggleSales(id: number, checked: boolean) {
    salesIds.value = checked
        ? [...salesIds.value, id]
        : salesIds.value.filter((salesId) => salesId !== id);
}
const speedMbps = ref<number | string>('');
const description = ref('');
const price = ref<number | string>(0);
const isActive = ref<'1' | '0'>('1');

const formAction = computed(() =>
    editing.value
        ? PackageController.update.form(editing.value.id)
        : PackageController.store.form(),
);

function openCreate() {
    editing.value = null;
    name.value = '';
    salesIds.value = [];
    speedMbps.value = '';
    description.value = '';
    price.value = 0;
    isActive.value = '1';
    isFormOpen.value = true;
}

function openEdit(pkg: Package) {
    editing.value = pkg;
    name.value = pkg.name;
    salesIds.value = pkg.sales.map((sales) => sales.id);
    speedMbps.value = pkg.speed_mbps ?? '';
    description.value = pkg.description ?? '';
    price.value = pkg.price;
    isActive.value = pkg.is_active ? '1' : '0';
    isFormOpen.value = true;
}

async function destroyPackage(pkg: Package) {
    if (
        !(await confirmAction({
            title: `Hapus paket "${pkg.name}"?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(PackageController.destroy.url(pkg.id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Pricelist" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Pricelist</h1>
                <p class="text-sm text-muted-foreground">
                    Paket internet beserta kecepatan dan harga bulanan. Paket
                    "Umum" bisa dijual semua sales; paket milik sales hanya
                    muncul untuk sales yang dipilih. Paket bisa dibagi ke
                    beberapa sales sekaligus.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button v-if="canCreate" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Paket
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <StatTile label="Total Paket" :value="packages.length" />
            <StatTile label="Aktif" :value="activePackageCount" />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="packages"
            :row-key="(row) => row.id"
        >
            <template #cell-speed_mbps="{ row }">
                {{ speedLabel(row) }}
            </template>
            <template #cell-owner="{ row }">
                {{ ownerLabel(row) }}
            </template>
            <template #cell-price="{ row }">
                {{ formatRupiah(row.price) }}
            </template>
            <template #cell-clients_count="{ row }">
                {{ row.clients_count }}
            </template>
            <template #cell-is_active="{ row }">
                <Badge :variant="row.is_active ? 'default' : 'secondary'">
                    {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                </Badge>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        @click="openDetail(row)"
                    >
                        <Eye class="size-4" />
                    </Button>
                    <Button
                        v-if="canEdit(row)"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="canDelete(row)"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyPackage(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="packages" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ speedLabel(item) }} ·
                                {{ formatRupiah(item.price) }}/bln
                            </p>
                            <p
                                v-if="isAdmin"
                                class="text-xs text-muted-foreground"
                            >
                                {{ ownerLabel(item) }}
                            </p>
                        </div>
                        <Badge
                            :variant="item.is_active ? 'default' : 'secondary'"
                        >
                            {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Client terpasang: {{ item.clients_count }}
                    </p>
                    <div class="mt-2 flex justify-end gap-1">
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="openDetail(item)"
                        >
                            <Eye class="size-4" />
                        </Button>
                        <Button
                            v-if="canEdit(item)"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="canDelete(item)"
                            variant="ghost"
                            size="icon-sm"
                            @click="destroyPackage(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>

        <Dialog v-model:open="isDetailOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ detailPackage?.name }}</DialogTitle>
                </DialogHeader>

                <dl
                    v-if="detailPackage"
                    class="grid grid-cols-3 gap-x-4 gap-y-3 text-sm"
                >
                    <dt class="text-muted-foreground">Harga</dt>
                    <dd class="col-span-2">
                        {{ formatRupiah(detailPackage.price) }}/bln
                    </dd>

                    <dt class="text-muted-foreground">Kecepatan</dt>
                    <dd class="col-span-2">{{ speedLabel(detailPackage) }}</dd>

                    <template v-if="isAdmin">
                        <dt class="text-muted-foreground">Milik</dt>
                        <dd class="col-span-2">
                            {{ ownerLabel(detailPackage) }}
                        </dd>
                    </template>

                    <dt class="text-muted-foreground">Status</dt>
                    <dd class="col-span-2">
                        <Badge
                            :variant="
                                detailPackage.is_active
                                    ? 'default'
                                    : 'secondary'
                            "
                        >
                            {{ detailPackage.is_active ? 'Aktif' : 'Nonaktif' }}
                        </Badge>
                    </dd>

                    <dt class="text-muted-foreground">Client Terpasang</dt>
                    <dd class="col-span-2">
                        {{ detailPackage.clients_count }}
                    </dd>

                    <dt class="text-muted-foreground">Deskripsi</dt>
                    <dd class="col-span-2">
                        {{
                            detailPackage.description ?? 'Belum ada deskripsi.'
                        }}
                    </dd>
                </dl>
            </DialogContent>
        </Dialog>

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
                            {{ editing ? 'Edit Paket' : 'Tambah Paket' }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label for="name">Nama Paket</Label>
                        <Input id="name" name="name" v-model="name" required />
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="speed_mbps">Kecepatan (Mbps)</Label>
                            <Input
                                id="speed_mbps"
                                name="speed_mbps"
                                type="number"
                                min="1"
                                placeholder="mis. 50"
                                v-model="speedMbps"
                            />
                            <InputError :message="errors.speed_mbps" />
                        </div>
                    </div>

                    <div v-if="isAdmin" class="grid gap-2">
                        <Label>Milik</Label>
                        <div
                            class="max-h-48 overflow-y-auto rounded-md border border-input p-1"
                        >
                            <label
                                class="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-muted"
                            >
                                <Checkbox
                                    :model-value="salesIds.length === 0"
                                    @update:model-value="
                                        (v) => v === true && (salesIds = [])
                                    "
                                />
                                <span class="font-medium"
                                    >Umum (semua sales)</span
                                >
                            </label>
                            <label
                                v-for="option in salesOptions"
                                :key="option.id"
                                class="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-muted"
                            >
                                <Checkbox
                                    :model-value="salesIds.includes(option.id)"
                                    @update:model-value="
                                        (v) =>
                                            toggleSales(option.id, v === true)
                                    "
                                />
                                {{ option.name }}
                            </label>
                        </div>
                        <input
                            v-for="id in salesIds"
                            :key="id"
                            type="hidden"
                            name="sales_ids[]"
                            :value="id"
                        />
                        <p class="text-xs text-muted-foreground">
                            Centang beberapa sales untuk berbagi paket ini.
                            Tanpa centang = Umum.
                        </p>
                        <InputError :message="errors.sales_ids" />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="price">Harga / Bulan</Label>
                            <MoneyInput
                                id="price"
                                name="price"
                                v-model="price"
                                required
                            />
                            <InputError :message="errors.price" />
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

                    <div class="grid gap-2">
                        <Label for="description">Deskripsi</Label>
                        <textarea
                            id="description"
                            name="description"
                            v-model="description"
                            rows="3"
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                        <InputError :message="errors.description" />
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
