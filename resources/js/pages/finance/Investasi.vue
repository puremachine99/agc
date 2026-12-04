<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import InvestmentController from '@/actions/App/Http/Controllers/Finance/InvestmentController';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import PackageBreakdownDialog from '@/components/finance/PackageBreakdownDialog.vue';
import type { CostBasis } from '@/components/finance/PackageBreakdownDialog.vue';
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
import { investasi } from '@/routes/finance';

type ClientRow = {
    id: number;
    name: string;
    package: string | null;
    status: string;
    bandwidth_source: string | null;
    bandwidth_source_id: number | null;
    overhead: number;
    bandwidth_cost: number;
    investment: number;
    monthly_price: number;
    monthly_profit: number;
    payback_months: number | null;
    months_active: number;
    balance: number;
    recovered: boolean;
    months_left: number | null;
};

type PackageRow = {
    package: string;
    clients: number;
    clients_without_source: number;
    monthly_price: number;
    monthly_profit: number;
    investment: number;
    payback_months: number | null;
};

type MaterialUsage = {
    id: number;
    name: string;
    quantity_used: number;
    total_cost: number;
};

type MaterialEntry = {
    id: number;
    name: string;
    unit_cost: number;
    quantity_per_client: number;
    is_active: boolean;
};

type BandwidthSourceEntry = {
    id: number;
    name: string;
    ip_prefix: string;
    cost_type: 'fixed' | 'per_ip';
    cost: number;
    is_active: boolean;
};

defineProps<{
    clients: ClientRow[];
    packages: PackageRow[];
    materials: MaterialUsage[];
    materialList: MaterialEntry[];
    cost_basis: CostBasis;
    bandwidthSourceList: BandwidthSourceEntry[];
    summary: {
        clients: number;
        kit_cost: number;
        overhead_per_client: number;
        total_investment: number;
        recovered_clients: number;
        average_payback_months: number | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Finance - Modal Client', href: investasi() }],
    },
});

const { can } = usePermissions();

function months(value: number | null): string {
    return value === null
        ? 'Tidak balik modal'
        : `${value.toLocaleString('id-ID')} bln`;
}

const packageColumns = [
    { key: 'package', label: 'Paket', sortable: true },
    { key: 'clients', label: 'Client', sortable: true },
    { key: 'monthly_price', label: 'Harga/bulan' },
    { key: 'monthly_profit', label: 'Untung/bulan' },
    { key: 'investment', label: 'Modal/client' },
    { key: 'payback_months', label: 'Balik modal' },
    { key: 'detail', label: '' },
];

const breakdownPackage = ref<PackageRow | null>(null);

const clientColumns = [
    { key: 'name', label: 'Client', sortable: true },
    { key: 'package', label: 'Paket', sortable: true },
    { key: 'bandwidth_source', label: 'Sumber BW', sortable: true },
    {
        key: 'investment',
        label: 'Modal',
        sortable: true,
        sortValue: (row: ClientRow) => row.investment,
    },
    {
        key: 'monthly_profit',
        label: 'Untung/bulan',
        sortable: true,
        sortValue: (row: ClientRow) => row.monthly_profit,
    },
    {
        key: 'payback_months',
        label: 'Balik modal',
        sortable: true,
        sortValue: (row: ClientRow) => row.payback_months,
    },
    { key: 'months_active', label: 'Sudah jalan' },
    {
        key: 'progress',
        label: 'Status',
        sortable: true,
        sortValue: (row: ClientRow) => row.balance,
    },
];

const isSourceFormOpen = ref(false);
const editingSource = ref<BandwidthSourceEntry | null>(null);
const sourceCost = ref<number | string>('');
const sourceCostType = ref<'fixed' | 'per_ip'>('fixed');
const sourceIsActive = ref(true);

const sourceFormAction = computed(() =>
    editingSource.value
        ? InvestmentController.updateBandwidthSource.form(
              editingSource.value.id,
          )
        : InvestmentController.storeBandwidthSource.form(),
);

function openSourceForm(source: BandwidthSourceEntry | null) {
    editingSource.value = source;
    sourceCost.value = source?.cost ?? '';
    sourceCostType.value = source?.cost_type ?? 'fixed';
    sourceIsActive.value = source?.is_active ?? true;
    isSourceFormOpen.value = true;
}

async function destroySource(source: BandwidthSourceEntry) {
    if (
        !(await confirmAction({
            title: `Hapus sumber BW ${source.name}?`,
            description:
                'Client di range IP ini tidak lagi dibebani biaya bandwidth.',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(InvestmentController.destroyBandwidthSource.url(source.id), {
        preserveScroll: true,
    });
}

function setClientSource(client: ClientRow, value: unknown) {
    router.patch(
        InvestmentController.updateClientBandwidthSource.url(client.id),
        { bandwidth_source_id: value === 'auto' ? null : Number(value) },
        { preserveScroll: true },
    );
}

const isFormOpen = ref(false);
const editing = ref<MaterialEntry | null>(null);
const unitCost = ref<number | string>('');
const isActive = ref(true);

const formAction = computed(() =>
    editing.value
        ? InvestmentController.updateMaterial.form(editing.value.id)
        : InvestmentController.storeMaterial.form(),
);

function openForm(material: MaterialEntry | null) {
    editing.value = material;
    unitCost.value = material?.unit_cost ?? '';
    isActive.value = material?.is_active ?? true;
    isFormOpen.value = true;
}

async function destroyMaterial(material: MaterialEntry) {
    if (
        !(await confirmAction({
            title: `Hapus material ${material.name}?`,
            description:
                'Modal semua client dihitung ulang tanpa material ini.',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(InvestmentController.destroyMaterial.url(material.id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Modal Client" />

    <div class="flex flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Modal &amp; Balik Modal</h1>
            <p class="text-sm text-muted-foreground">
                Berapa modal tiap client terpasang dan berapa bulan sampai balik
                modal. Untung bulanan = harga paket dikurangi biaya bandwidth
                sumber IP-nya dan bagian pajak (rata-rata 3 bulan terakhir).
            </p>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <StatTile label="Client terpasang" :value="summary.clients" />
            <StatTile
                label="Total modal"
                :value="formatRupiah(summary.total_investment)"
                :hint="`${formatRupiah(summary.kit_cost)} per client`"
            />
            <StatTile
                label="Rata-rata balik modal"
                :value="months(summary.average_payback_months)"
                :hint="`Biaya tetap ${formatRupiah(summary.overhead_per_client)}/client/bulan`"
            />
            <StatTile
                label="Sudah balik modal"
                :value="`${summary.recovered_clients} / ${summary.clients}`"
            />
        </div>

        <section
            class="rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
        >
            <div class="flex items-center justify-between gap-3 p-4">
                <div>
                    <h2 class="text-sm font-medium">Daftar Material</h2>
                    <p class="text-xs text-muted-foreground">
                        Dipakai setiap client terpasang. 100 client berarti 100
                        modem tercatat terpakai.
                    </p>
                </div>
                <Button
                    v-if="can('expenses.update')"
                    size="sm"
                    @click="openForm(null)"
                >
                    <Plus class="size-4" />
                    Tambah Material
                </Button>
            </div>
            <p
                v-if="materialList.length === 0"
                class="border-t px-4 py-3 text-sm text-muted-foreground"
            >
                Belum ada material. Tambahkan modem, adaptor, patchcord, dan
                sebagainya.
            </p>
            <ul v-else class="divide-y border-t">
                <li
                    v-for="material in materialList"
                    :key="material.id"
                    class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                >
                    <div class="min-w-0">
                        <p class="font-medium">
                            {{ material.name }}
                            <Badge
                                v-if="!material.is_active"
                                variant="secondary"
                            >
                                Nonaktif
                            </Badge>
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ formatRupiah(material.unit_cost) }} ×
                            {{ material.quantity_per_client }} per client
                            <template
                                v-for="usage in materials.filter(
                                    (m) => m.id === material.id,
                                )"
                                :key="usage.id"
                            >
                                · terpakai {{ usage.quantity_used }} =
                                {{ formatRupiah(usage.total_cost) }}
                            </template>
                        </p>
                    </div>
                    <div
                        v-if="can('expenses.update')"
                        class="flex shrink-0 gap-1"
                    >
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="openForm(material)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="destroyMaterial(material)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <section
            class="rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
        >
            <div class="flex items-center justify-between gap-3 p-4">
                <div>
                    <h2 class="text-sm font-medium">Sumber Bandwidth</h2>
                    <p class="text-xs text-muted-foreground">
                        Asal BW per range IP client. Client dicocokkan lewat IP
                        router-nya. Client di luar semua range tidak dikenai
                        biaya BW. Kalau belum ada sumber BW sama sekali, biaya
                        BW diambil dari pengeluaran Operasional.
                    </p>
                </div>
                <Button
                    v-if="can('expenses.update')"
                    size="sm"
                    @click="openSourceForm(null)"
                >
                    <Plus class="size-4" />
                    Tambah Sumber BW
                </Button>
            </div>
            <p
                v-if="bandwidthSourceList.length === 0"
                class="border-t px-4 py-3 text-sm text-muted-foreground"
            >
                Belum ada sumber BW.
            </p>
            <ul v-else class="divide-y border-t">
                <li
                    v-for="source in bandwidthSourceList"
                    :key="source.id"
                    class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                >
                    <div class="min-w-0">
                        <p class="font-medium">
                            {{ source.name }}
                            <Badge v-if="!source.is_active" variant="secondary">
                                Nonaktif
                            </Badge>
                        </p>
                        <p class="text-xs text-muted-foreground">
                            IP {{ source.ip_prefix.replace(/\.$/, '') }}.x ·
                            {{ formatRupiah(source.cost) }}
                            {{
                                source.cost_type === 'per_ip'
                                    ? 'per IP / bulan'
                                    : 'per bulan, dibagi client di range ini'
                            }}
                            ·
                            {{
                                clients.filter(
                                    (c) => c.bandwidth_source === source.name,
                                ).length
                            }}
                            client
                        </p>
                    </div>
                    <div
                        v-if="can('expenses.update')"
                        class="flex shrink-0 gap-1"
                    >
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="openSourceForm(source)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="destroySource(source)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <section>
            <h2 class="text-sm font-medium">Per Paket</h2>
            <p class="mb-2 text-xs text-muted-foreground">
                Untung/bulan adalah rata-rata client di paket itu, jadi paket
                dengan harga sama bisa berbeda kalau sumber BW client-nya
                berbeda.
            </p>
            <DataTable
                :columns="packageColumns"
                :rows="packages"
                :row-key="(row) => row.package"
            >
                <template #cell-clients="{ row }">
                    {{ row.clients }}
                    <span
                        v-if="row.clients_without_source"
                        class="block text-xs text-amber-600 dark:text-amber-400"
                    >
                        {{ row.clients_without_source }} tanpa sumber BW
                    </span>
                </template>
                <template #cell-monthly_price="{ row }">
                    {{ formatRupiah(row.monthly_price) }}
                </template>
                <template #cell-monthly_profit="{ row }">
                    {{ formatRupiah(row.monthly_profit) }}
                </template>
                <template #cell-investment="{ row }">
                    {{ formatRupiah(row.investment) }}
                </template>
                <template #cell-payback_months="{ row }">
                    {{ months(row.payback_months) }}
                </template>
                <template #cell-detail="{ row }">
                    <Button
                        variant="outline"
                        size="sm"
                        @click="breakdownPackage = row"
                    >
                        Rincian
                    </Button>
                </template>
            </DataTable>
        </section>

        <PackageBreakdownDialog
            :package-row="breakdownPackage"
            :clients="clients"
            :materials="materialList"
            :cost-basis="cost_basis"
            @close="breakdownPackage = null"
        />

        <section>
            <h2 class="mb-2 text-sm font-medium">Per Client</h2>
            <DataTable
                :columns="clientColumns"
                :rows="clients"
                :row-key="(row) => row.id"
                search-placeholder="Cari client…"
            >
                <template #cell-bandwidth_source="{ row }">
                    <Select
                        v-if="
                            can('expenses.update') && bandwidthSourceList.length
                        "
                        :model-value="
                            row.bandwidth_source_id
                                ? String(row.bandwidth_source_id)
                                : 'auto'
                        "
                        @update:model-value="(v) => setClientSource(row, v)"
                    >
                        <SelectTrigger class="h-8 w-44">
                            <SelectValue>
                                {{
                                    row.bandwidth_source
                                        ? row.bandwidth_source +
                                          (row.bandwidth_source_id
                                              ? ''
                                              : ' (IP)')
                                        : 'Tanpa sumber BW'
                                }}
                            </SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="auto">
                                Otomatis (dari IP)
                            </SelectItem>
                            <SelectItem
                                v-for="source in bandwidthSourceList"
                                :key="source.id"
                                :value="String(source.id)"
                            >
                                {{ source.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <span v-else class="text-sm">
                        {{ row.bandwidth_source ?? '-' }}
                    </span>
                </template>
                <template #cell-investment="{ row }">
                    {{ formatRupiah(row.investment) }}
                </template>
                <template #cell-monthly_profit="{ row }">
                    {{ formatRupiah(row.monthly_profit) }}
                </template>
                <template #cell-payback_months="{ row }">
                    {{ months(row.payback_months) }}
                </template>
                <template #cell-months_active="{ row }">
                    {{ row.months_active }} bln
                </template>
                <template #cell-progress="{ row }">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="font-medium tabular-nums"
                            :class="
                                row.balance < 0
                                    ? 'text-red-600 dark:text-red-400'
                                    : 'text-emerald-600 dark:text-emerald-400'
                            "
                        >
                            {{ row.balance > 0 ? '+' : ''
                            }}{{ formatRupiah(row.balance) }}
                        </span>
                        <Badge v-if="row.recovered" variant="secondary">
                            Sudah balik modal
                        </Badge>
                        <span
                            v-else-if="row.months_left !== null"
                            class="text-xs text-muted-foreground"
                        >
                            sisa {{ row.months_left }} bln
                        </span>
                    </div>
                </template>
            </DataTable>
        </section>

        <Dialog v-model:open="isSourceFormOpen">
            <DialogContent class="sm:max-w-md">
                <Form
                    v-bind="sourceFormAction"
                    @success="isSourceFormOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{
                                editingSource
                                    ? 'Edit Sumber BW'
                                    : 'Tambah Sumber BW'
                            }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label for="source-name">Nama</Label>
                        <Input
                            id="source-name"
                            name="name"
                            :default-value="editingSource?.name ?? ''"
                            placeholder="mis. Gaiatri"
                            required
                        />
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="source-prefix">Awalan IP client</Label>
                        <Input
                            id="source-prefix"
                            name="ip_prefix"
                            :default-value="editingSource?.ip_prefix ?? ''"
                            placeholder="mis. 172.20.33"
                            required
                        />
                        <InputError :message="errors.ip_prefix" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Cara biaya</Label>
                        <Select v-model="sourceCostType">
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="fixed">
                                    Per bulan (dibagi client di range)
                                </SelectItem>
                                <SelectItem value="per_ip"> Per IP </SelectItem>
                            </SelectContent>
                        </Select>
                        <input
                            type="hidden"
                            name="cost_type"
                            :value="sourceCostType"
                        />
                        <InputError :message="errors.cost_type" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="source-cost">
                            {{
                                sourceCostType === 'per_ip'
                                    ? 'Biaya per IP / bulan'
                                    : 'Biaya per bulan'
                            }}
                        </Label>
                        <MoneyInput
                            id="source-cost"
                            name="cost"
                            v-model="sourceCost"
                            placeholder="mis. 6.400.000"
                            required
                        />
                        <InputError :message="errors.cost" />
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="sourceIsActive"
                            @update:model-value="
                                (v) => (sourceIsActive = v === true)
                            "
                        />
                        Dipakai di perhitungan
                    </label>
                    <input
                        type="hidden"
                        name="is_active"
                        :value="sourceIsActive ? '1' : '0'"
                    />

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

        <Dialog v-model:open="isFormOpen">
            <DialogContent class="sm:max-w-md">
                <Form
                    v-bind="formAction"
                    @success="isFormOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{ editing ? 'Edit Material' : 'Tambah Material' }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label for="material-name">Nama</Label>
                        <Input
                            id="material-name"
                            name="name"
                            :default-value="editing?.name ?? ''"
                            placeholder="mis. Modem"
                            required
                        />
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="material-cost">Harga satuan</Label>
                        <MoneyInput
                            id="material-cost"
                            name="unit_cost"
                            v-model="unitCost"
                            placeholder="mis. 250.000"
                            required
                        />
                        <InputError :message="errors.unit_cost" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="material-qty">Jumlah per client</Label>
                        <Input
                            id="material-qty"
                            name="quantity_per_client"
                            type="number"
                            step="0.01"
                            min="0"
                            :default-value="editing?.quantity_per_client ?? 1"
                            required
                        />
                        <InputError :message="errors.quantity_per_client" />
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="isActive"
                            @update:model-value="(v) => (isActive = v === true)"
                        />
                        Dipakai di setiap client baru
                    </label>
                    <input
                        type="hidden"
                        name="is_active"
                        :value="isActive ? '1' : '0'"
                    />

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
    </div>
</template>
