<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import OltController from '@/actions/App/Http/Controllers/Network/OltController';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import InputError from '@/components/InputError.vue';
import MapPicker from '@/components/map/MapPicker.vue';
import MarkersMap from '@/components/map/MarkersMap.vue';
import OltPonPortsField, {
    ponRowsFrom,
} from '@/components/network/OltPonPortsField.vue';
import type {
    OltPonPortEntry,
    PonPortRow,
} from '@/components/network/OltPonPortsField.vue';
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
import { index } from '@/routes/network/olts';

type Olt = {
    id: number;
    code: string;
    name: string;
    latitude: number;
    longitude: number;
    address: string | null;
    notes: string | null;
    status: 'active' | 'inactive';
    pon_ports: OltPonPortEntry[];
};

const props = defineProps<{
    olts: Olt[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'OLT', href: index() }],
    },
});

const viewMode = useViewMode('network-olts');

const isDialogOpen = ref(false);
const editing = ref<Olt | null>(null);
const status = ref<'active' | 'inactive'>('active');
const ponRows = ref<PonPortRow[]>([]);
const coords = ref<{ latitude: number | null; longitude: number | null }>({
    latitude: null,
    longitude: null,
});

const formAction = computed(() =>
    editing.value
        ? OltController.update.form(editing.value.id)
        : OltController.store.form(),
);

const markers = computed(() =>
    props.olts.map((olt) => ({
        id: olt.id,
        latitude: olt.latitude,
        longitude: olt.longitude,
        title: `${olt.code} - ${olt.name}`,
        description: olt.status === 'active' ? 'Aktif' : 'Nonaktif',
    })),
);

const columns = [
    { key: 'code', label: 'Kode' },
    { key: 'name', label: 'Nama' },
    { key: 'pon', label: 'PON' },
    { key: 'coordinates', label: 'Koordinat' },
    { key: 'status', label: 'Status' },
];

function openCreate() {
    editing.value = null;
    status.value = 'active';
    coords.value = { latitude: null, longitude: null };
    ponRows.value = [];
    isDialogOpen.value = true;
}

function openEdit(olt: Olt) {
    editing.value = olt;
    status.value = olt.status;
    coords.value = { latitude: olt.latitude, longitude: olt.longitude };
    ponRows.value = ponRowsFrom(olt.pon_ports);
    isDialogOpen.value = true;
}

function activePonSummary(olt: Olt): string {
    if (olt.pon_ports.length === 0) {
        return '-';
    }

    const active = olt.pon_ports.filter((port) => port.is_active).length;

    return `${olt.pon_ports.length} PON (${active} aktif)`;
}

function onPick(point: { latitude: number; longitude: number }) {
    coords.value = point;
}

async function destroyOlt(olt: Olt) {
    if (
        !(await confirmAction({
            title: `Hapus OLT "${olt.name}"?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(OltController.destroy.url(olt.id), {
        preserveScroll: true,
    });
}
const { can } = usePermissions();
</script>

<template>
    <Head title="OLT" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Data OLT</h1>
                <p class="text-sm text-muted-foreground">
                    Master data Optical Line Terminal (pusat jaringan FTTH).
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button v-if="can('network.create')" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah OLT
                </Button>
            </div>
        </div>

        <div
            class="rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
        >
            <h2 class="mb-3 text-sm font-medium">Peta Lokasi OLT</h2>
            <MarkersMap :markers="markers" />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="olts"
            :row-key="(row) => row.id"
        >
            <template #cell-pon="{ row }">
                {{ activePonSummary(row) }}
            </template>
            <template #cell-coordinates="{ row }">
                {{ row.latitude.toFixed(6) }}, {{ row.longitude.toFixed(6) }}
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
                        @click="destroyOlt(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="olts" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.code }}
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
                        {{ activePonSummary(item) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ item.latitude.toFixed(6) }},
                        {{ item.longitude.toFixed(6) }}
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
                            @click="destroyOlt(item)"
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
                            {{ editing ? 'Edit OLT' : 'Tambah OLT' }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-x-6 gap-y-4 md:grid-cols-2">
                        <div class="space-y-4">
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
                        <div class="space-y-4">
                            <OltPonPortsField
                                v-model="ponRows"
                                :errors="errors"
                            />
                            <template
                                v-for="(row, index) in ponRows"
                                :key="index"
                            >
                                <input
                                    type="hidden"
                                    :name="`pon_ports[${index}][is_active]`"
                                    :value="row.is_active ? '1' : '0'"
                                />
                                <input
                                    type="hidden"
                                    :name="`pon_ports[${index}][output_power_dbm]`"
                                    :value="
                                        row.is_active
                                            ? row.output_power_dbm
                                            : ''
                                    "
                                />
                            </template>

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
