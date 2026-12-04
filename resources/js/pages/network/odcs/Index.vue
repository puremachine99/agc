<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import OdcController from '@/actions/App/Http/Controllers/Network/OdcController';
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
import { index } from '@/routes/network/odcs';

type OltOption = {
    id: number;
    code: string;
    name: string;
    pon_ports: {
        id: number;
        pon_number: number;
        is_active: boolean;
        output_power_dbm: number | null;
    }[];
};

type Odc = {
    id: number;
    olt_id: number;
    code: string;
    name: string;
    latitude: number;
    longitude: number;
    capacity_ports: number;
    pon_port: number | null;
    splitter_ratio: string | null;
    splitter_plc: string | null;
    input_db: number | null;
    output_db: number | null;
    next_db: number | null;
    address: string | null;
    notes: string | null;
    status: 'active' | 'inactive';
    olt: OltOption;
};

const props = defineProps<{
    odcs: Odc[];
    olts: OltOption[];
    ponConfig: {
        splitterRatioOptions: string[];
        splitterPlcOptions: string[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'ODC', href: index() }],
    },
});

const viewMode = useViewMode('network-odcs');

const isDialogOpen = ref(false);
const editing = ref<Odc | null>(null);
const status = ref<'active' | 'inactive'>('active');
const oltId = ref<string>('');
const ponPort = ref<string>('');
const splitterRatio = ref<string>('');
const splitterPlc = ref<string>('');
const coords = ref<{ latitude: number | null; longitude: number | null }>({
    latitude: null,
    longitude: null,
});

const formAction = computed(() =>
    editing.value
        ? OdcController.update.form(editing.value.id)
        : OdcController.store.form(),
);

/**
 * The chosen OLT's active PONs, plus the one this ODC already uses (even if
 * since deactivated) so the select can still show it.
 */
const ponPortOptions = computed(() => {
    const olt = props.olts.find((o) => String(o.id) === oltId.value);

    return (olt?.pon_ports ?? [])
        .filter(
            (port) =>
                port.is_active || String(port.pon_number) === ponPort.value,
        )
        .map((port) => ({
            value: String(port.pon_number),
            label: port.is_active
                ? `${olt!.name} - Pon ${port.pon_number} (${port.output_power_dbm} dBm)`
                : `${olt!.name} - Pon ${port.pon_number} (tidak aktif)`,
        }));
});

const markers = computed(() =>
    props.odcs.map((odc) => ({
        id: odc.id,
        latitude: odc.latitude,
        longitude: odc.longitude,
        title: `${odc.code} - ${odc.name}`,
        description: `OLT: ${odc.olt.name}`,
    })),
);

const columns = [
    { key: 'code', label: 'Kode' },
    { key: 'name', label: 'Nama' },
    { key: 'olt', label: 'OLT Induk' },
    { key: 'capacity_ports', label: 'Kapasitas' },
    { key: 'status', label: 'Status' },
];

function openCreate() {
    editing.value = null;
    status.value = 'active';
    oltId.value = props.olts[0] ? String(props.olts[0].id) : '';
    ponPort.value = '';
    splitterRatio.value = '';
    splitterPlc.value = '';
    coords.value = { latitude: null, longitude: null };
    isDialogOpen.value = true;
}

function openEdit(odc: Odc) {
    editing.value = odc;
    status.value = odc.status;
    oltId.value = String(odc.olt_id);
    ponPort.value = odc.pon_port !== null ? String(odc.pon_port) : '';
    splitterRatio.value = odc.splitter_ratio ?? '';
    splitterPlc.value = odc.splitter_plc ?? '';
    coords.value = { latitude: odc.latitude, longitude: odc.longitude };
    isDialogOpen.value = true;
}

function onPick(point: { latitude: number; longitude: number }) {
    coords.value = point;
}

async function destroyOdc(odc: Odc) {
    if (
        !(await confirmAction({
            title: `Hapus ODC "${odc.name}"?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(OdcController.destroy.url(odc.id), {
        preserveScroll: true,
    });
}
const { can } = usePermissions();
</script>

<template>
    <Head title="ODC" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Data ODC</h1>
                <p class="text-sm text-muted-foreground">
                    Master data Optical Distribution Cabinet (kabinet distribusi
                    dari OLT).
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button
                    v-if="can('network.create')"
                    :disabled="olts.length === 0"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    Tambah ODC
                </Button>
            </div>
        </div>

        <p v-if="olts.length === 0" class="text-sm text-muted-foreground">
            Tambahkan OLT terlebih dahulu sebelum membuat ODC.
        </p>

        <div
            class="rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
        >
            <h2 class="mb-3 text-sm font-medium">Peta Lokasi ODC</h2>
            <MarkersMap :markers="markers" />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="odcs"
            :row-key="(row) => row.id"
        >
            <template #cell-olt="{ row }">
                {{ row.olt.code }} - {{ row.olt.name }}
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
                        @click="destroyOdc(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="odcs" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.code }} · OLT: {{ item.olt.name }}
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
                        Kapasitas: {{ item.capacity_ports }} port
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
                            @click="destroyOdc(item)"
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
                            {{ editing ? 'Edit ODC' : 'Tambah ODC' }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-x-6 gap-y-4 md:grid-cols-2">
                        <div class="space-y-4">
                            <div class="grid gap-2">
                                <Label>OLT Induk</Label>
                                <Select v-model="oltId">
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="olt in olts"
                                            :key="olt.id"
                                            :value="String(olt.id)"
                                        >
                                            {{ olt.code }} - {{ olt.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="olt_id"
                                    :value="oltId"
                                />
                                <InputError :message="errors.olt_id" />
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
                                <Label>Pon Port (dari OLT)</Label>
                                <Select v-model="ponPort">
                                    <SelectTrigger>
                                        <SelectValue
                                            placeholder="Tidak terhubung"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in ponPortOptions"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="pon_port"
                                    :value="ponPort"
                                />
                                <InputError :message="errors.pon_port" />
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
