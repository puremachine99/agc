<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import OdpController from '@/actions/App/Http/Controllers/Network/OdpController';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import InputError from '@/components/InputError.vue';
import MapPicker from '@/components/map/MapPicker.vue';
import MarkersMap from '@/components/map/MarkersMap.vue';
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
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { index } from '@/routes/network/odps';

type OdcOption = {
    id: number;
    code: string;
    name: string;
};

type OdpOption = {
    id: number;
    odc_id: number;
    code: string;
    name: string;
};

type Odp = {
    id: number;
    odc_id: number;
    parent_odp_id: number | null;
    code: string;
    name: string;
    latitude: number;
    longitude: number;
    capacity_ports: number;
    splitter_ratio: string | null;
    splitter_plc: string | null;
    input_db: number | null;
    output_db: number | null;
    next_db: number | null;
    address: string | null;
    notes: string | null;
    status: 'active' | 'inactive';
    odc: OdcOption & { olt: { id: number; code: string; name: string } };
    clients_count: number;
};

const props = defineProps<{
    odps: Odp[];
    odcs: OdcOption[];
    allOdps: OdpOption[];
    ponConfig: {
        splitterRatioOptions: string[];
        splitterPlcOptions: string[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'ODP', href: index() }],
    },
});

const viewMode = useViewMode('network-odps');

const isDialogOpen = ref(false);
const editing = ref<Odp | null>(null);
const status = ref<'active' | 'inactive'>('active');
const odcId = ref<string>('');
const parentOdpId = ref<string>('');
const splitterRatio = ref<string>('');
const splitterPlc = ref<string>('');
const coords = ref<{ latitude: number | null; longitude: number | null }>({
    latitude: null,
    longitude: null,
});

const formAction = computed(() =>
    editing.value
        ? OdpController.update.form(editing.value.id)
        : OdpController.store.form(),
);

const availableParentOdps = computed(() =>
    props.allOdps.filter(
        (odp) =>
            String(odp.odc_id) === odcId.value && odp.id !== editing.value?.id,
    ),
);

const markers = computed(() =>
    props.odps.map((odp) => ({
        id: odp.id,
        latitude: odp.latitude,
        longitude: odp.longitude,
        title: `${odp.code} - ${odp.name}`,
        description: `ODC: ${odp.odc.name} · ${odp.clients_count}/${odp.capacity_ports} port terpakai`,
    })),
);

const columns = [
    { key: 'code', label: 'Kode' },
    { key: 'name', label: 'Nama' },
    { key: 'odc', label: 'ODC Induk' },
    { key: 'ports', label: 'Port Terpakai' },
    { key: 'status', label: 'Status' },
];

function openCreate() {
    editing.value = null;
    status.value = 'active';
    odcId.value = props.odcs[0] ? String(props.odcs[0].id) : '';
    parentOdpId.value = '';
    splitterRatio.value = '';
    splitterPlc.value = '';
    coords.value = { latitude: null, longitude: null };
    isDialogOpen.value = true;
}

function openEdit(odp: Odp) {
    editing.value = odp;
    status.value = odp.status;
    odcId.value = String(odp.odc_id);
    parentOdpId.value =
        odp.parent_odp_id !== null ? String(odp.parent_odp_id) : '';
    splitterRatio.value = odp.splitter_ratio ?? '';
    splitterPlc.value = odp.splitter_plc ?? '';
    coords.value = { latitude: odp.latitude, longitude: odp.longitude };
    isDialogOpen.value = true;
}

function onPick(point: { latitude: number; longitude: number }) {
    coords.value = point;
}

async function destroyOdp(odp: Odp) {
    if (
        !(await confirmAction({
            title: `Hapus ODP "${odp.name}"?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(OdpController.destroy.url(odp.id), {
        preserveScroll: true,
    });
}
const { can } = usePermissions();
</script>

<template>
    <Head title="ODP" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Data ODP</h1>
                <p class="text-sm text-muted-foreground">
                    Master data Optical Distribution Point (titik distribusi ke
                    client) untuk memetakan jalur routing yang terpasang.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button
                    v-if="can('network.create')"
                    :disabled="odcs.length === 0"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    Tambah ODP
                </Button>
            </div>
        </div>

        <p v-if="odcs.length === 0" class="text-sm text-muted-foreground">
            Tambahkan ODC terlebih dahulu sebelum membuat ODP.
        </p>

        <div
            class="rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
        >
            <h2 class="mb-3 text-sm font-medium">Peta Lokasi ODP</h2>
            <MarkersMap :markers="markers" />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="odps"
            :row-key="(row) => row.id"
        >
            <template #cell-odc="{ row }">
                {{ row.odc.code }} - {{ row.odc.name }}
            </template>
            <template #cell-ports="{ row }">
                {{ row.clients_count }} / {{ row.capacity_ports }}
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
                        v-if="can('network.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="can('network.delete')"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyOdp(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="odps" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.code }} · ODC: {{ item.odc.name }}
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
                        Port terpakai: {{ item.clients_count }} /
                        {{ item.capacity_ports }}
                    </p>
                    <div class="mt-2 flex justify-end gap-1">
                        <Button
                            v-if="can('network.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="can('network.delete')"
                            variant="ghost"
                            size="icon-sm"
                            @click="destroyOdp(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>

        <Dialog v-model:open="isDialogOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-4xl">
                <Form
                    v-bind="formAction"
                    @success="isDialogOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{ editing ? 'Edit ODP' : 'Tambah ODP' }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-x-6 gap-y-4 md:grid-cols-2">
                        <div class="space-y-4">
                            <div class="grid gap-2">
                                <Label>ODC Induk</Label>
                                <Select v-model="odcId">
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="odc in odcs"
                                            :key="odc.id"
                                            :value="String(odc.id)"
                                        >
                                            {{ odc.code }} - {{ odc.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="odc_id"
                                    :value="odcId"
                                />
                                <InputError :message="errors.odc_id" />
                            </div>

                            <div class="grid gap-2">
                                <Label
                                    >ODP Induk (opsional, untuk
                                    cascading)</Label
                                >
                                <Select v-model="parentOdpId">
                                    <SelectTrigger>
                                        <SelectValue
                                            placeholder="Langsung dari ODC"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="parent in availableParentOdps"
                                            :key="parent.id"
                                            :value="String(parent.id)"
                                        >
                                            {{ parent.code }} -
                                            {{ parent.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="parent_odp_id"
                                    :value="parentOdpId"
                                />
                                <InputError :message="errors.parent_odp_id" />
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div class="grid gap-2">
                                    <Label for="code">Kode</Label>
                                    <Input
                                        id="code"
                                        name="code"
                                        :default-value="editing?.code"
                                        required
                                    />
                                    <InputError :message="errors.code" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="name">Nama</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        :default-value="editing?.name"
                                        required
                                    />
                                    <InputError :message="errors.name" />
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div class="grid gap-2">
                                    <Label for="capacity_ports"
                                        >Kapasitas Port</Label
                                    >
                                    <Input
                                        id="capacity_ports"
                                        name="capacity_ports"
                                        type="number"
                                        min="1"
                                        :default-value="editing?.capacity_ports"
                                        required
                                    />
                                    <InputError
                                        :message="errors.capacity_ports"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label>Status</Label>
                                    <Select v-model="status">
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="active"
                                                >Aktif</SelectItem
                                            >
                                            <SelectItem value="inactive"
                                                >Nonaktif</SelectItem
                                            >
                                        </SelectContent>
                                    </Select>
                                    <input
                                        type="hidden"
                                        name="status"
                                        :value="status"
                                    />
                                    <InputError :message="errors.status" />
                                </div>
                            </div>

                            <div class="grid gap-2">
                                <Label for="address">Alamat</Label>
                                <Input
                                    id="address"
                                    name="address"
                                    :default-value="editing?.address ?? ''"
                                />
                                <InputError :message="errors.address" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="notes">Catatan Teknis</Label>
                                <textarea
                                    id="notes"
                                    name="notes"
                                    rows="3"
                                    class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                                    :defaultValue="editing?.notes ?? ''"
                                ></textarea>
                                <InputError :message="errors.notes" />
                            </div>
                        </div>
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div class="grid gap-2">
                                    <Label>Rasio Splitter (lokal)</Label>
                                    <Select v-model="splitterRatio">
                                        <SelectTrigger>
                                            <SelectValue
                                                placeholder="Tidak ada"
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                v-for="ratio in ponConfig.splitterRatioOptions"
                                                :key="ratio"
                                                :value="ratio"
                                            >
                                                {{ ratio }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <input
                                        type="hidden"
                                        name="splitter_ratio"
                                        :value="splitterRatio"
                                    />
                                    <InputError
                                        :message="errors.splitter_ratio"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label>Splitter PLC (tap cascading)</Label>
                                    <Select v-model="splitterPlc">
                                        <SelectTrigger>
                                            <SelectValue
                                                placeholder="Tidak ada"
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                v-for="plc in ponConfig.splitterPlcOptions"
                                                :key="plc"
                                                :value="plc"
                                            >
                                                {{ plc }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <input
                                        type="hidden"
                                        name="splitter_plc"
                                        :value="splitterPlc"
                                    />
                                    <InputError
                                        :message="errors.splitter_plc"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="editing"
                                class="grid grid-cols-3 gap-4 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
                            >
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Input Laser
                                    </p>
                                    <p class="font-medium">
                                        {{ editing.input_db ?? '-' }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Output Laser
                                    </p>
                                    <p class="font-medium">
                                        {{ editing.output_db ?? '-' }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Next ODP
                                    </p>
                                    <p class="font-medium">
                                        {{ editing.next_db ?? '-' }}
                                    </p>
                                </div>
                            </div>

                            <div class="grid gap-2">
                                <Label>Lokasi</Label>
                                <MapPicker
                                    :latitude="coords.latitude"
                                    :longitude="coords.longitude"
                                    @pick="onPick"
                                />
                                <input
                                    type="hidden"
                                    name="latitude"
                                    :value="coords.latitude ?? ''"
                                />
                                <input
                                    type="hidden"
                                    name="longitude"
                                    :value="coords.longitude ?? ''"
                                />
                                <InputError :message="errors.latitude" />
                                <InputError :message="errors.longitude" />
                            </div>
                        </div>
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
