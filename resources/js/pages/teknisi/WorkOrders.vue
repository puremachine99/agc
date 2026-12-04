<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import {
    Check,
    ExternalLink,
    MapPin,
    Pencil,
    Plus,
    Trash2,
    Undo2,
} from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import ProspectController from '@/actions/App/Http/Controllers/Teknisi/ProspectController';
import WorkOrderController from '@/actions/App/Http/Controllers/Teknisi/WorkOrderController';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import InputError from '@/components/InputError.vue';
import LocationField from '@/components/map/LocationField.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import type { SearchableOption } from '@/components/SearchableSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import PonChainDiagram from '@/components/teknisi/pon/PonChainDiagram.vue';
import ProspectDialog from '@/components/teknisi/ProspectDialog.vue';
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
import { formatRupiah } from '@/lib/format';
import { index } from '@/routes/teknisi/work-orders';

type WorkOrderType = 'maintenance' | 'psb' | 'jaringan';
type TeknisiType = 'maintenance' | 'psb';
type WorkOrderStatus =
    'pending' | 'in_progress' | 'awaiting_approval' | 'completed' | 'cancelled';

type WorkOrderClient = {
    id: number;
    name: string;
    phone: string | null;
    address: string | null;
    district: string | null;
    city: string | null;
    latitude: number | null;
    longitude: number | null;
    modem_sn?: string | null;
    status?: string;
    has_house_photo?: boolean;
    package: { id: number; name: string; speed_mbps: number | null } | null;
};

type ClientOption = {
    id: number;
    name: string;
    odp_id: number | null;
    status: string;
};

type TeknisiOption = {
    id: number;
    name: string;
    type: TeknisiType;
    employment?: 'employee' | 'freelance';
};

type OdpPortOption = {
    port_number: number;
    client_id: number | null;
};

type OdpOption = {
    id: number;
    code: string;
    name: string;
    capacity_ports: number;
    ports: OdpPortOption[];
    odc: {
        id: number;
        code: string;
        name: string;
        olt: { id: number; code: string; name: string };
    };
};

type WorkOrderDetail = {
    odp_id: number | null;
    odp: OdpOption | null;
    port_number: number | null;
    router_ip: string | null;
    modem_sn: string | null;
    foto_link: string | null;
    power_redaman: number | null;
    cable_used_m: number | null;
};

type WorkOrder = {
    id: number;
    client_id: number | null;
    teknisi_id: number | null;
    partner_teknisi_id: number | null;
    type: WorkOrderType;
    status: WorkOrderStatus;
    scheduled_at: string | null;
    completed_at: string | null;
    notes: string | null;
    review_note: string | null;
    reviewed_at: string | null;
    total_cost: number;
    client: WorkOrderClient | null;
    planned_cable_m: number | null;
    labor_cost: number | null;
    route_latitude: number | null;
    route_longitude: number | null;
    route_note: string | null;
    teknisi: TeknisiOption | null;
    partner_teknisi: TeknisiOption | null;
    detail: WorkOrderDetail | null;
    items: {
        id: number;
        damage_item_id: number | null;
        description: string;
        cost: number;
    }[];
};

type CostItem = { damage_item_id: string };

type DamageItemOption = {
    id: number;
    name: string;
    category: 'repair' | 'equipment';
    requires_modem_sn: boolean;
};

const props = defineProps<{
    workOrders: WorkOrder[];
    clients: ClientOption[];
    damageItemOptions: DamageItemOption[];
    teknisiOptions: TeknisiOption[];
    odpOptions: OdpOption[];
    salesOptions: { id: number; name: string }[];
    packageOptions: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Work Order', href: index() }],
    },
});

const viewMode = useViewMode('work-orders');

const { can } = usePermissions();

/** May set the client, teknisi, type and planned route of a work order. */
const canAssign = computed(() => can('work_orders.assign'));
const canCreate = computed(() => can('work_orders.create'));

/** Assignment fields are editable on create, or on edit with `assign`. */
const canEditAssignment = computed(() =>
    editing.value ? canAssign.value : canCreate.value,
);

// The admin plans the route (ODP + port); the teknisi may only fill it in
// when the admin left it empty.
const isRouteLocked = computed(
    () => !canAssign.value && Boolean(editing.value?.detail?.odp_id),
);

const typeLabel: Record<WorkOrderType, string> = {
    maintenance: 'Maintenance',
    psb: 'PSB',
    jaringan: 'Pembukaan Jaringan',
};

function mapsUrl(client: WorkOrderClient): string | null {
    if (client.latitude === null || client.longitude === null) {
        return null;
    }

    return `https://www.google.com/maps?q=${client.latitude},${client.longitude}`;
}

function clientAddress(client: WorkOrderClient): string {
    return (
        [client.address, client.district, client.city]
            .filter(Boolean)
            .join(', ') || '-'
    );
}

function workOrderTarget(workOrder: WorkOrder): string {
    return workOrder.client?.name ?? 'Pembukaan jaringan';
}

const statusLabel: Record<WorkOrderStatus, string> = {
    pending: 'Menunggu',
    in_progress: 'Dikerjakan',
    awaiting_approval: 'Menunggu ACC',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
};

const statusVariant: Record<
    WorkOrderStatus,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    pending: 'outline',
    in_progress: 'secondary',
    awaiting_approval: 'secondary',
    completed: 'default',
    cancelled: 'destructive',
};

function formatDateTime(date: string | null): string {
    if (!date) {
        return '-';
    }

    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}

/** Options for the searchable ODP picker; the label holds the whole path so codes of the ODC/OLT match too. */
const odpSelectOptions = computed<SearchableOption[]>(() => [
    { value: 'none', label: 'Belum terhubung ke ODP' },
    ...props.odpOptions.map((option) => ({
        value: String(option.id),
        label: odpPath(option),
    })),
]);

/** Options for the searchable client picker; "no client" only for a network job. */
const clientSelectOptions = computed<SearchableOption[]>(() => [
    ...(type.value === 'jaringan'
        ? [{ value: 'none', label: 'Tanpa client (jaringan baru)' }]
        : []),
    ...props.clients
        // A PSB installs a new client: only prospects waiting to be installed
        // (plus the one already on the job when editing).
        .filter(
            (client) =>
                type.value !== 'psb' ||
                client.status === 'pending_installation' ||
                String(client.id) === clientId.value,
        )
        .map((client) => ({
            value: String(client.id),
            label: `${client.name} (${client.id})`,
        })),
]);

/** Prospect added from inside the work order form: picked once it arrives. */
let selectNewProspect = false;
let knownClientIds = new Set<number>();

function addProspectFromForm() {
    knownClientIds = new Set(props.clients.map((client) => client.id));
    openProspect(null);
    selectNewProspect = true;
}

watch(
    () => props.clients,
    (clients) => {
        if (!selectNewProspect) {
            return;
        }

        const added = clients.find((client) => !knownClientIds.has(client.id));

        if (added) {
            clientId.value = String(added.id);
            selectNewProspect = false;
        }
    },
);

function odpPath(odp: OdpOption | null): string {
    if (!odp) {
        return 'Belum terhubung ke ODP';
    }

    return `${odp.odc.olt.name} → ${odp.odc.name} → ${odp.name}`;
}

function toDatetimeLocal(date: string | null): string {
    if (!date) {
        return '';
    }

    const d = new Date(date);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

const columns = [
    {
        key: 'client',
        label: 'Client',
        sortable: true,
        sortValue: (row: WorkOrder) => workOrderTarget(row),
    },
    {
        key: 'teknisi',
        label: 'Teknisi',
        sortable: true,
        sortValue: (row: WorkOrder) => row.teknisi?.name ?? null,
    },
    { key: 'type', label: 'Jenis', sortable: true },
    { key: 'status', label: 'Status', sortable: true },
    {
        key: 'scheduled_at',
        label: 'Jadwal',
        sortable: true,
        sortValue: (row: WorkOrder) =>
            row.scheduled_at ? new Date(row.scheduled_at).getTime() : null,
    },
    {
        key: 'total_cost',
        label: 'Upah',
        sortable: true,
        sortValue: (row: WorkOrder) => row.total_cost,
    },
];

const isDialogOpen = ref(false);
const editing = ref<WorkOrder | null>(null);

/** May close a job; others marking it done send it for ACC. */
const canApprove = computed(() => can('work_orders.approve'));
const awaitingApprovalCount = computed(
    () =>
        props.workOrders.filter((w) => w.status === 'awaiting_approval').length,
);

async function approveWorkOrder(workOrder: WorkOrder) {
    if (
        !(await confirmAction({
            title: `ACC clear pekerjaan ${workOrderTarget(workOrder)}?`,
            description:
                'Work order ditutup. Untuk PSB, client langsung aktif dan mulai ditagih.',
            confirmLabel: 'ACC clear',
        }))
    ) {
        return;
    }

    router.patch(
        WorkOrderController.approve.url(workOrder.id),
        {},
        { preserveScroll: true },
    );
}

const rejectOpen = ref(false);
const rejectTarget = ref<WorkOrder | null>(null);
const rejectNote = ref('');
const rejectError = ref<string | null>(null);
const rejectProcessing = ref(false);

function openReject(workOrder: WorkOrder) {
    rejectTarget.value = workOrder;
    rejectNote.value = '';
    rejectError.value = null;
    rejectOpen.value = true;
}

function submitReject() {
    if (!rejectTarget.value) {
        return;
    }

    rejectProcessing.value = true;
    router.patch(
        WorkOrderController.reject.url(rejectTarget.value.id),
        { review_note: rejectNote.value },
        {
            preserveScroll: true,
            onError: (errors) => {
                rejectError.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal mengembalikan work order.';
            },
            onSuccess: () => {
                rejectOpen.value = false;
            },
            onFinish: () => {
                rejectProcessing.value = false;
            },
        },
    );
}
/** "Data calon PSB": add a prospect (no target) or edit the one on a PSB work order. */
const prospectOpen = ref(false);
const prospectTarget = ref<WorkOrder | null>(null);

function openProspect(workOrder: WorkOrder | null) {
    selectNewProspect = false;
    prospectTarget.value = workOrder;
    prospectOpen.value = true;
}

/** WhatsApp link for a local (08…) or international number. */
function whatsappLink(phone: string): string {
    const digits = phone.replace(/\D/g, '');

    return `https://wa.me/${digits.startsWith('0') ? `62${digits.slice(1)}` : digits}`;
}

function mapLink(client: WorkOrderClient): string | null {
    return client.latitude !== null && client.longitude !== null
        ? `https://www.google.com/maps?q=${client.latitude},${client.longitude}`
        : null;
}

/** A PSB job still waiting to be installed: its prospect data is editable. */
function isEditableProspect(workOrder: WorkOrder): boolean {
    return (
        workOrder.type === 'psb' &&
        workOrder.client?.status === 'pending_installation'
    );
}
const clientId = ref<string>('');
const teknisiId = ref<string>('unassigned');
const partnerTeknisiId = ref<string>('none');

/** The main teknisi may also be picked as the partner (e.g. one person doing both roles). */
const partnerTeknisiOptions = computed(() => props.teknisiOptions);

function teknisiTeam(workOrder: WorkOrder): string {
    if (!workOrder.teknisi) {
        return 'Belum ditugaskan';
    }

    return workOrder.partner_teknisi
        ? `${workOrder.teknisi.name} & ${workOrder.partner_teknisi.name}`
        : workOrder.teknisi.name;
}
const type = ref<WorkOrderType>('maintenance');
const status = ref<WorkOrderStatus>('pending');
const scheduledAt = ref<string>('');
const odpId = ref<string>('none');
const portNumber = ref('');
const routerIp = ref('');
const packageId = ref('none');
const modemSn = ref('');
const powerRedaman = ref<string>('');
const cableUsedM = ref('');
const plannedCableM = ref('');
const laborCost = ref<number | string>('');
const routeLatitude = ref<number | null>(null);
const routeLongitude = ref<number | null>(null);
const routeNote = ref('');

/** Freelancers are paid per job; own staff only get overtime, if any. */
const isFreelanceTeknisi = computed(
    () =>
        props.teknisiOptions.find((t) => String(t.id) === teknisiId.value)
            ?.employment === 'freelance',
);
const existingFotoLink = ref<string | null>(null);
const costItems = ref<CostItem[]>([]);

/** Only maintenance takes damage items (predicted by the admin, repaired by the teknisi). */
const itemOptionsForType = computed(() => props.damageItemOptions);

/** A modem swap is picked: the new modem's SN is required to finish. */
const swapsModem = computed(
    () =>
        type.value === 'maintenance' &&
        costItems.value.some(
            (item) =>
                props.damageItemOptions.find(
                    (o) => String(o.id) === item.damage_item_id,
                )?.requires_modem_sn,
        ),
);

function itemsToBring(workOrder: WorkOrder): string {
    return workOrder.items.map((item) => item.description).join(', ');
}

function addCostItem() {
    costItems.value.push({ damage_item_id: '' });
}

function removeCostItem(index: number) {
    costItems.value.splice(index, 1);
}

const formAction = computed(() =>
    editing.value
        ? WorkOrderController.update.form(editing.value.id)
        : WorkOrderController.store.form(),
);

const takenPorts = computed<number[]>(() => {
    const odp = props.odpOptions.find((o) => String(o.id) === odpId.value);

    if (!odp) {
        return [];
    }

    const ownClientId = editing.value?.client_id ?? null;

    return odp.ports
        .filter(
            (port) => port.client_id !== null && port.client_id !== ownClientId,
        )
        .map((port) => port.port_number)
        .sort((a, b) => a - b);
});

const availablePortNumbers = computed<number[]>(() => {
    const capacity = selectedOdpCapacity.value ?? 0;
    const taken = new Set(takenPorts.value);

    return Array.from({ length: capacity }, (_, i) => i + 1).filter(
        (n) => !taken.has(n),
    );
});

let suppressPortReset = false;

watch(odpId, () => {
    if (suppressPortReset) {
        return;
    }

    portNumber.value = '';
});

watch(type, (value) => {
    if (value === 'jaringan') {
        clientId.value = 'none';
    } else if (clientId.value === 'none') {
        clientId.value = props.clients[0] ? String(props.clients[0].id) : '';
    }
});

const selectedOdpCapacity = computed(
    () =>
        props.odpOptions.find((o) => String(o.id) === odpId.value)
            ?.capacity_ports ?? null,
);

watch(clientId, (value) => {
    if (editing.value) {
        return;
    }

    const client = props.clients.find((c) => String(c.id) === value);
    odpId.value = client?.odp_id ? String(client.odp_id) : 'none';
});

function openCreate() {
    suppressPortReset = true;
    editing.value = null;
    clientId.value = props.clients[0] ? String(props.clients[0].id) : '';
    teknisiId.value = 'unassigned';
    partnerTeknisiId.value = 'none';
    type.value = 'maintenance';
    status.value = 'pending';
    scheduledAt.value = '';
    odpId.value = props.clients[0]?.odp_id
        ? String(props.clients[0].odp_id)
        : 'none';
    portNumber.value = '';
    routerIp.value = '';
    packageId.value = 'none';
    modemSn.value = '';
    powerRedaman.value = '';
    cableUsedM.value = '';
    plannedCableM.value = '';
    laborCost.value = '';
    routeLatitude.value = null;
    routeLongitude.value = null;
    routeNote.value = '';
    existingFotoLink.value = null;
    costItems.value = [];
    isDialogOpen.value = true;
    nextTick(() => {
        suppressPortReset = false;
    });
}

function openEdit(workOrder: WorkOrder) {
    suppressPortReset = true;
    editing.value = workOrder;
    clientId.value = workOrder.client_id ? String(workOrder.client_id) : 'none';
    teknisiId.value = workOrder.teknisi_id
        ? String(workOrder.teknisi_id)
        : 'unassigned';
    partnerTeknisiId.value = workOrder.partner_teknisi_id
        ? String(workOrder.partner_teknisi_id)
        : 'none';
    type.value = workOrder.type;
    status.value = workOrder.status;
    scheduledAt.value = toDatetimeLocal(workOrder.scheduled_at);
    odpId.value = workOrder.detail?.odp_id
        ? String(workOrder.detail.odp_id)
        : 'none';
    portNumber.value = workOrder.detail?.port_number?.toString() ?? '';
    routerIp.value = workOrder.detail?.router_ip ?? '';
    packageId.value = workOrder.client?.package
        ? String(workOrder.client.package.id)
        : 'none';
    modemSn.value = workOrder.detail?.modem_sn ?? '';
    powerRedaman.value = workOrder.detail?.power_redaman?.toString() ?? '';
    cableUsedM.value = workOrder.detail?.cable_used_m?.toString() ?? '';
    plannedCableM.value = workOrder.planned_cable_m?.toString() ?? '';
    laborCost.value = workOrder.labor_cost ?? '';
    routeLatitude.value = workOrder.route_latitude;
    routeLongitude.value = workOrder.route_longitude;
    routeNote.value = workOrder.route_note ?? '';
    existingFotoLink.value = workOrder.detail?.foto_link ?? null;
    costItems.value = workOrder.items
        .filter((item) => item.damage_item_id !== null)
        .map((item) => ({ damage_item_id: String(item.damage_item_id) }));
    isDialogOpen.value = true;
    nextTick(() => {
        suppressPortReset = false;
    });
}

// "Buat WO PSB/Maintenance" on the client detail links here with
// ?client_id=..&type=.. so the admin lands on a prefilled form.
onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const requestedClientId = params.get('client_id');
    const requestedType = params.get('type');

    if (
        !canCreate.value ||
        !requestedClientId ||
        !props.clients.some((c) => String(c.id) === requestedClientId)
    ) {
        return;
    }

    openCreate();
    clientId.value = requestedClientId;

    if (requestedType === 'psb' || requestedType === 'maintenance') {
        type.value = requestedType;
    }
});

async function destroyWorkOrder(workOrder: WorkOrder) {
    if (
        !(await confirmAction({
            title: `Hapus work order untuk "${workOrderTarget(workOrder)}"?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(WorkOrderController.destroy.url(workOrder.id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Work Order" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Work Order</h1>
                <p class="text-sm text-muted-foreground">
                    Tugas pemasangan (PSB) & perbaikan. Saat WO PSB ditandai
                    <strong>Selesai</strong>, client otomatis aktif dan mulai
                    ditagih; data ODP/IP/SN ikut tersalin ke data client.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button
                    v-if="canCreate"
                    variant="outline"
                    @click="openProspect(null)"
                >
                    <Plus class="size-4" />
                    Tambah Calon PSB
                </Button>
                <Button
                    v-if="canCreate"
                    :disabled="clients.length === 0"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    Tambah Work Order
                </Button>
            </div>
        </div>

        <p
            v-if="canApprove && awaitingApprovalCount > 0"
            class="rounded-md border border-amber-500/50 bg-amber-500/10 px-3 py-2 text-sm text-amber-700 dark:text-amber-300"
        >
            {{ awaitingApprovalCount }} work order menunggu ACC clear. Cek
            hasilnya lalu tekan ACC, atau kembalikan ke teknisi bila belum
            clear.
        </p>

        <p
            v-if="canCreate && clients.length === 0"
            class="text-sm text-muted-foreground"
        >
            Tambahkan client terlebih dahulu sebelum membuat work order.
        </p>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="workOrders"
            :row-key="(row) => row.id"
        >
            <template #cell-client="{ row }">
                {{ workOrderTarget(row) }}
                <span v-if="row.client" class="text-xs text-muted-foreground">
                    ({{ row.client.id }})
                </span>
                <p
                    v-if="row.items.length > 0"
                    class="mt-1 max-w-64 text-xs text-muted-foreground"
                >
                    Bawa: {{ itemsToBring(row) }}
                </p>
            </template>
            <template #cell-teknisi="{ row }">
                {{ teknisiTeam(row) }}
            </template>
            <template #cell-type="{ row }">
                {{ typeLabel[row.type] }}
            </template>
            <template #cell-status="{ row }">
                <Badge :variant="statusVariant[row.status]">
                    {{ statusLabel[row.status] }}
                </Badge>
                <p
                    v-if="row.status === 'in_progress' && row.review_note"
                    class="mt-1 max-w-56 text-xs text-destructive"
                >
                    Belum clear: {{ row.review_note }}
                </p>
            </template>
            <template #cell-scheduled_at="{ row }">
                {{ formatDateTime(row.scheduled_at) }}
            </template>
            <template #cell-total_cost="{ row }">
                {{ formatRupiah(row.total_cost) }}
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <template
                        v-if="canApprove && row.status === 'awaiting_approval'"
                    >
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="ACC clear"
                            @click="approveWorkOrder(row)"
                        >
                            <Check class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="Belum clear, kembalikan ke teknisi"
                            @click="openReject(row)"
                        >
                            <Undo2 class="size-4" />
                        </Button>
                    </template>
                    <Button
                        v-if="
                            can('work_orders.update') && isEditableProspect(row)
                        "
                        variant="ghost"
                        size="icon-sm"
                        title="Data calon PSB"
                        @click="openProspect(row)"
                    >
                        <MapPin class="size-4" />
                    </Button>
                    <Button
                        v-if="can('work_orders.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="can('work_orders.delete')"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyWorkOrder(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="workOrders" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">
                                {{ workOrderTarget(item) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ typeLabel[item.type] }} ·
                                {{ teknisiTeam(item) }}
                            </p>
                        </div>
                        <Badge :variant="statusVariant[item.status]">
                            {{ statusLabel[item.status] }}
                        </Badge>
                    </div>
                    <p
                        v-if="item.status === 'in_progress' && item.review_note"
                        class="text-xs text-destructive"
                    >
                        Belum clear: {{ item.review_note }}
                    </p>
                    <p
                        v-if="item.items.length > 0"
                        class="text-xs text-muted-foreground"
                    >
                        Bawa: {{ itemsToBring(item) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Jadwal: {{ formatDateTime(item.scheduled_at) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Upah: {{ formatRupiah(item.total_cost) }}
                    </p>
                    <div class="mt-2 flex justify-end gap-1">
                        <template
                            v-if="
                                canApprove &&
                                item.status === 'awaiting_approval'
                            "
                        >
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                title="ACC clear"
                                @click="approveWorkOrder(item)"
                            >
                                <Check class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                title="Belum clear, kembalikan ke teknisi"
                                @click="openReject(item)"
                            >
                                <Undo2 class="size-4" />
                            </Button>
                        </template>
                        <Button
                            v-if="
                                can('work_orders.update') &&
                                isEditableProspect(item)
                            "
                            variant="ghost"
                            size="icon-sm"
                            title="Data calon PSB"
                            @click="openProspect(item)"
                        >
                            <MapPin class="size-4" />
                        </Button>
                        <Button
                            v-if="can('work_orders.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="can('work_orders.delete')"
                            variant="ghost"
                            size="icon-sm"
                            @click="destroyWorkOrder(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>

        <Dialog v-model:open="rejectOpen">
            <DialogContent class="sm:max-w-md">
                <form class="space-y-4" @submit.prevent="submitReject">
                    <DialogHeader>
                        <DialogTitle>Belum clear</DialogTitle>
                    </DialogHeader>
                    <div class="grid gap-2">
                        <Label for="review-note"> Apa yang belum clear? </Label>
                        <textarea
                            id="review-note"
                            v-model="rejectNote"
                            rows="3"
                            required
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                        <InputError :message="rejectError ?? undefined" />
                    </div>
                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Batal</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="rejectProcessing">
                            <Spinner v-if="rejectProcessing" />
                            Kembalikan ke teknisi
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ProspectDialog
            v-model:open="prospectOpen"
            :work-order-id="prospectTarget?.id ?? null"
            :client="prospectTarget?.client ?? null"
            :sales-options="salesOptions"
            :package-options="packageOptions"
        />

        <Dialog v-model:open="isDialogOpen">
            <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
                <Form
                    v-bind="formAction"
                    @success="isDialogOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{
                                editing
                                    ? 'Edit Work Order'
                                    : 'Tambah Work Order'
                            }}
                        </DialogTitle>
                    </DialogHeader>

                    <div
                        v-if="editing && !canAssign"
                        class="rounded-lg border border-sidebar-border/70 bg-muted/30 p-3 text-sm dark:border-sidebar-border"
                    >
                        <h3 class="mb-2 font-medium">Data Lapangan</h3>
                        <dl class="grid grid-cols-3 gap-x-3 gap-y-1">
                            <template v-if="editing.client">
                                <dt class="text-muted-foreground">Client</dt>
                                <dd class="col-span-2">
                                    {{ editing.client.name }}
                                    <span v-if="editing.client.phone">
                                        · {{ editing.client.phone }}
                                    </span>
                                </dd>
                                <dt class="text-muted-foreground">Alamat</dt>
                                <dd class="col-span-2">
                                    {{ clientAddress(editing.client) }}
                                    <a
                                        v-if="mapsUrl(editing.client)"
                                        :href="
                                            mapsUrl(editing.client) ?? undefined
                                        "
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="ml-1 inline-flex items-center gap-1 text-primary hover:underline"
                                    >
                                        <ExternalLink class="size-3" />
                                        Buka Maps
                                    </a>
                                </dd>
                                <dt class="text-muted-foreground">Paket</dt>
                                <dd class="col-span-2">
                                    {{ editing.client.package?.name ?? '-' }}
                                    <span
                                        v-if="
                                            editing.client.package?.speed_mbps
                                        "
                                    >
                                        ·
                                        {{ editing.client.package.speed_mbps }}
                                        Mbps
                                    </span>
                                </dd>
                            </template>
                            <dt class="text-muted-foreground">Jalur</dt>
                            <dd class="col-span-2">
                                {{ odpPath(editing.detail?.odp ?? null) }}
                                <span v-if="editing.detail?.port_number">
                                    · Port {{ editing.detail.port_number }}
                                </span>
                            </dd>
                            <dt class="text-muted-foreground">Kabel dibawa</dt>
                            <dd class="col-span-2">
                                {{
                                    editing.planned_cable_m !== null
                                        ? `${editing.planned_cable_m} meter`
                                        : '-'
                                }}
                            </dd>
                        </dl>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label>Jenis</Label>
                            <Select
                                v-model="type"
                                :disabled="!canEditAssignment"
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="maintenance"
                                        >Maintenance</SelectItem
                                    >
                                    <SelectItem value="psb"
                                        >PSB (Pasang Baru)</SelectItem
                                    >
                                    <SelectItem value="jaringan"
                                        >Pembukaan Jaringan (tarik
                                        kabel)</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                            <input type="hidden" name="type" :value="type" />
                            <InputError :message="errors.type" />
                        </div>

                        <div class="grid gap-2">
                            <Label>Status</Label>
                            <Select v-model="status">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="pending"
                                        >Menunggu</SelectItem
                                    >
                                    <SelectItem value="in_progress"
                                        >Dikerjakan</SelectItem
                                    >
                                    <SelectItem
                                        v-if="
                                            !canApprove ||
                                            status === 'awaiting_approval'
                                        "
                                        value="awaiting_approval"
                                        :disabled="!canApprove"
                                        >Menunggu ACC</SelectItem
                                    >
                                    <SelectItem value="completed">{{
                                        canApprove
                                            ? 'Selesai'
                                            : 'Selesai (kirim ke admin untuk ACC)'
                                    }}</SelectItem>
                                    <SelectItem value="cancelled"
                                        >Dibatalkan</SelectItem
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

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label>Client</Label>
                            <SearchableSelect
                                v-model="clientId"
                                :options="clientSelectOptions"
                                :disabled="!canEditAssignment"
                                placeholder="Pilih client"
                                search-placeholder="Cari nama atau ID client…"
                                empty-text="Client tidak ditemukan."
                            />
                            <input
                                type="hidden"
                                name="client_id"
                                :value="clientId === 'none' ? '' : clientId"
                            />
                            <InputError :message="errors.client_id" />
                            <template
                                v-if="type === 'psb' && canEditAssignment"
                            >
                                <p
                                    v-if="clientSelectOptions.length === 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    Belum ada calon PSB dari sales atau admin.
                                </p>
                                <Button
                                    type="button"
                                    variant="link"
                                    size="sm"
                                    class="h-auto justify-start p-0"
                                    @click="addProspectFromForm"
                                >
                                    <Plus class="size-4" />
                                    Tambahkan calon client
                                </Button>
                            </template>
                        </div>

                        <div class="grid gap-2">
                            <Label>Teknisi</Label>
                            <Select
                                v-model="teknisiId"
                                :disabled="!canEditAssignment"
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="unassigned"
                                        >Belum ditugaskan</SelectItem
                                    >
                                    <SelectItem
                                        v-for="teknisi in teknisiOptions"
                                        :key="teknisi.id"
                                        :value="String(teknisi.id)"
                                    >
                                        {{ teknisi.name }} ({{
                                            typeLabel[teknisi.type]
                                        }})
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="teknisi_id"
                                :value="
                                    teknisiId === 'unassigned' ? '' : teknisiId
                                "
                            />
                            <InputError :message="errors.teknisi_id" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label>Teknisi Pendamping</Label>
                        <Select
                            v-model="partnerTeknisiId"
                            :disabled="!canEditAssignment"
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none"
                                    >Tanpa pendamping</SelectItem
                                >
                                <SelectItem
                                    v-for="teknisi in partnerTeknisiOptions"
                                    :key="teknisi.id"
                                    :value="String(teknisi.id)"
                                >
                                    {{ teknisi.name }} ({{
                                        typeLabel[teknisi.type]
                                    }})
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <input
                            type="hidden"
                            name="partner_teknisi_id"
                            :value="
                                partnerTeknisiId === 'none'
                                    ? ''
                                    : partnerTeknisiId
                            "
                        />
                        <InputError :message="errors.partner_teknisi_id" />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="scheduled_at">Jadwal</Label>
                            <Input
                                id="scheduled_at"
                                name="scheduled_at"
                                type="datetime-local"
                                v-model="scheduledAt"
                            />
                            <InputError :message="errors.scheduled_at" />
                        </div>
                    </div>

                    <div
                        v-if="canEditAssignment && teknisiId !== 'unassigned'"
                        class="grid gap-2"
                    >
                        <Label for="labor_cost">
                            {{
                                isFreelanceTeknisi
                                    ? 'Upah freelance'
                                    : 'Uang lembur (kosongkan bila tidak ada)'
                            }}
                        </Label>
                        <MoneyInput
                            id="labor_cost"
                            name="labor_cost"
                            v-model="laborCost"
                        />
                        <p class="text-xs text-muted-foreground">
                            Dicatat sebagai pengeluaran Gaji di Finance saat
                            work order di-ACC.
                        </p>
                        <InputError :message="errors.labor_cost" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="notes">Catatan</Label>
                        <textarea
                            id="notes"
                            name="notes"
                            rows="3"
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                            :defaultValue="editing?.notes ?? ''"
                        ></textarea>
                        <InputError :message="errors.notes" />
                    </div>

                    <div v-if="type === 'maintenance'" class="grid gap-2">
                        <div class="flex items-center justify-between">
                            <Label>
                                {{
                                    canEditAssignment
                                        ? 'Prediksi Kerusakan'
                                        : 'Perbaikan'
                                }}
                            </Label>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="addCostItem"
                            >
                                <Plus class="size-4" />
                                Tambah Item
                            </Button>
                        </div>
                        <p
                            v-if="damageItemOptions.length === 0"
                            class="text-xs text-destructive"
                        >
                            Daftar kerusakan masih kosong. Minta admin mengisi
                            menu Daftar Kerusakan.
                        </p>
                        <p
                            v-else-if="costItems.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            Belum ada item. Admin memilih yang perlu disiapkan;
                            teknisi bisa menyesuaikan di lapangan.
                        </p>
                        <div
                            v-for="(item, itemIndex) in costItems"
                            :key="itemIndex"
                            class="grid grid-cols-[1fr_auto] items-start gap-2"
                        >
                            <div class="grid gap-1">
                                <Select v-model="item.damage_item_id">
                                    <SelectTrigger>
                                        <SelectValue
                                            placeholder="Pilih kerusakan"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in itemOptionsForType"
                                            :key="option.id"
                                            :value="String(option.id)"
                                        >
                                            {{ option.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    :name="`items[${itemIndex}][damage_item_id]`"
                                    :value="item.damage_item_id"
                                />
                                <InputError
                                    :message="
                                        errors[
                                            `items.${itemIndex}.damage_item_id`
                                        ]
                                    "
                                />
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                @click="removeCostItem(itemIndex)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                        <InputError :message="errors.items" />
                        <div v-if="swapsModem" class="grid gap-1.5">
                            <Label for="swap-modem-sn">SN modem baru</Label>
                            <Input
                                id="swap-modem-sn"
                                name="modem_sn"
                                v-model="modemSn"
                                placeholder="Wajib diisi sebelum selesai"
                            />
                            <p
                                v-if="editing?.client?.modem_sn"
                                class="text-xs text-muted-foreground"
                            >
                                SN lama: {{ editing.client.modem_sn }}
                            </p>
                            <InputError :message="errors.modem_sn" />
                        </div>
                    </div>

                    <div
                        v-if="
                            editing?.client &&
                            !(type === 'maintenance' && !canEditAssignment) &&
                            (editing.client.phone ||
                                editing.client.address ||
                                mapLink(editing.client) ||
                                editing.client.has_house_photo)
                        "
                        class="grid gap-1 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
                    >
                        <p class="font-medium">Info Client</p>
                        <p
                            v-if="editing.client.address"
                            class="text-muted-foreground"
                        >
                            {{ editing.client.address }}
                        </p>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            <a
                                v-if="editing.client.phone"
                                :href="whatsappLink(editing.client.phone)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-primary hover:underline"
                            >
                                WhatsApp {{ editing.client.phone }}
                            </a>
                            <a
                                v-if="mapLink(editing.client)"
                                :href="mapLink(editing.client)!"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-primary hover:underline"
                            >
                                Buka lokasi di peta
                            </a>
                            <a
                                v-if="editing.client.has_house_photo"
                                :href="ProspectController.photo.url(editing.id)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-primary hover:underline"
                            >
                                Foto rumah
                            </a>
                        </div>
                    </div>

                    <PonChainDiagram
                        v-if="editing && editing.type === 'maintenance'"
                        :key="editing.id"
                        :work-order-id="editing.id"
                    />

                    <div
                        v-if="
                            type !== 'maintenance' &&
                            !(type === 'psb' && canEditAssignment)
                        "
                        class="border-t border-sidebar-border/70 pt-4 dark:border-sidebar-border"
                    >
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-medium">
                                {{
                                    canEditAssignment
                                        ? 'Rencana Jalur'
                                        : 'Hasil Pemasangan'
                                }}
                            </h3>
                        </div>
                        <p
                            v-if="type === 'jaringan'"
                            class="mb-3 text-xs text-muted-foreground"
                        >
                            Pilih ODP/ODC asal, tandai titik tujuan di peta,
                            lalu beri catatan jalurnya. Estimasi kabel diisi
                            manual.
                        </p>

                        <div v-if="type === 'jaringan'" class="mb-4 grid gap-2">
                            <Label>Titik tujuan jalur</Label>
                            <LocationField
                                v-if="canEditAssignment"
                                v-model:latitude="routeLatitude"
                                v-model:longitude="routeLongitude"
                                latitude-name="route_latitude"
                                longitude-name="route_longitude"
                                :errors="{
                                    latitude: errors.route_latitude,
                                    longitude: errors.route_longitude,
                                }"
                            />
                            <a
                                v-else-if="
                                    routeLatitude !== null &&
                                    routeLongitude !== null
                                "
                                :href="`https://www.google.com/maps?q=${routeLatitude},${routeLongitude}`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-sm text-primary hover:underline"
                            >
                                Buka titik tujuan di peta
                            </a>
                            <Label for="route_note">Catatan jalur</Label>
                            <textarea
                                id="route_note"
                                name="route_note"
                                v-model="routeNote"
                                rows="2"
                                :readonly="!canEditAssignment"
                                placeholder="mis. Dari ODP depan masjid, lewat tiang PLN sisi utara"
                                class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                            ></textarea>
                            <InputError :message="errors.route_note" />
                        </div>
                        <p v-else class="mb-3 text-xs text-muted-foreground">
                            Saat status diubah ke "Selesai": ODP dan IP Router
                            disalin ke data client, dan port + kabel otomatis
                            muncul di menu Topologi.
                        </p>

                        <div
                            v-if="type === 'psb' && !canEditAssignment"
                            class="mb-4 grid gap-2"
                        >
                            <Label>Paket (wajib)</Label>
                            <Select v-model="packageId">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none"
                                        >Belum dipilih</SelectItem
                                    >
                                    <SelectItem
                                        v-for="option in packageOptions"
                                        :key="option.id"
                                        :value="String(option.id)"
                                    >
                                        {{ option.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="package_id"
                                :value="packageId === 'none' ? '' : packageId"
                            />
                            <InputError :message="errors.package_id" />
                            <p class="text-xs text-muted-foreground">
                                Nama, nomor WA, alamat, lokasi, dan foto rumah
                                diubah lewat tombol Data calon PSB di daftar.
                                Yang wajib hanya nama, paket, dan IP router;
                                sisanya opsional.
                            </p>
                        </div>

                        <div class="grid gap-2">
                            <Label>Jalur ODP</Label>
                            <SearchableSelect
                                v-model="odpId"
                                :options="odpSelectOptions"
                                :disabled="isRouteLocked"
                                placeholder="Belum terhubung ke ODP"
                                search-placeholder="Cari kode / nama ODP, ODC, OLT…"
                                empty-text="ODP tidak ditemukan."
                            />
                            <input
                                type="hidden"
                                name="odp_id"
                                :value="odpId === 'none' ? '' : odpId"
                            />
                            <InputError :message="errors.odp_id" />
                            <p
                                v-if="odpId !== 'none'"
                                class="text-xs text-muted-foreground"
                            >
                                <template v-if="takenPorts.length > 0">
                                    Port terpakai:
                                    {{ takenPorts.join(', ') }} dari
                                    {{ selectedOdpCapacity }} port.
                                </template>
                                <template v-else>
                                    Belum ada port terpakai di ODP ini dari
                                    {{ selectedOdpCapacity }} port.
                                </template>
                            </p>
                        </div>

                        <div class="mt-4 grid gap-2">
                            <Label for="planned_cable_m"
                                >Estimasi Kabel (meter, isi manual)</Label
                            >
                            <Input
                                id="planned_cable_m"
                                name="planned_cable_m"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="mis. 150"
                                v-model="plannedCableM"
                                :disabled="!canEditAssignment"
                            />
                            <InputError :message="errors.planned_cable_m" />
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-4">
                            <div v-if="type !== 'jaringan'" class="grid gap-2">
                                <Label for="port_number"
                                    >Port yang Dicolok</Label
                                >
                                <Select
                                    v-model="portNumber"
                                    :disabled="
                                        odpId === 'none' ||
                                        (isRouteLocked &&
                                            Boolean(
                                                editing?.detail?.port_number,
                                            ))
                                    "
                                >
                                    <SelectTrigger id="port_number">
                                        <SelectValue
                                            placeholder="Pilih port kosong"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="port in availablePortNumbers"
                                            :key="port"
                                            :value="String(port)"
                                        >
                                            Port {{ port }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="port_number"
                                    :value="portNumber"
                                />
                                <p
                                    v-if="
                                        odpId !== 'none' &&
                                        availablePortNumbers.length === 0
                                    "
                                    class="text-xs text-destructive"
                                >
                                    Semua port di ODP ini sudah terpakai.
                                </p>
                                <InputError :message="errors.port_number" />
                            </div>
                            <div v-if="editing" class="grid gap-2">
                                <Label for="cable_used_m"
                                    >Kabel Terpakai Aktual (meter)</Label
                                >
                                <Input
                                    id="cable_used_m"
                                    name="cable_used_m"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    placeholder="mis. 45"
                                    v-model="cableUsedM"
                                />
                                <InputError :message="errors.cable_used_m" />
                            </div>
                        </div>

                        <div
                            v-if="editing && type !== 'jaringan'"
                            class="mt-4 grid grid-cols-2 gap-4"
                        >
                            <div class="grid gap-2">
                                <Label for="router_ip"
                                    >IP Router Terpasang{{
                                        type === 'psb' && !canEditAssignment
                                            ? ' (wajib)'
                                            : ''
                                    }}</Label
                                >
                                <Input
                                    id="router_ip"
                                    name="router_ip"
                                    v-model="routerIp"
                                    placeholder="mis. 172.20.33.99"
                                />
                                <InputError :message="errors.router_ip" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="modem_sn">SN Modem Terpasang</Label>
                                <Input
                                    id="modem_sn"
                                    name="modem_sn"
                                    v-model="modemSn"
                                    placeholder="mis. HWTC12345678"
                                />
                                <InputError :message="errors.modem_sn" />
                            </div>
                        </div>

                        <div v-if="editing" class="mt-4 grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="power_redaman"
                                    >Redaman / Power (dBm)</Label
                                >
                                <Input
                                    id="power_redaman"
                                    name="power_redaman"
                                    type="number"
                                    step="0.01"
                                    placeholder="mis. -21.5"
                                    v-model="powerRedaman"
                                />
                                <InputError :message="errors.power_redaman" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="foto">Foto Instalasi</Label>
                                <Input
                                    id="foto"
                                    name="foto"
                                    type="file"
                                    accept="image/*"
                                />
                                <a
                                    v-if="existingFotoLink"
                                    :href="existingFotoLink"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:underline"
                                >
                                    <ExternalLink class="size-3" />
                                    Lihat foto saat ini
                                </a>
                                <InputError :message="errors.foto" />
                            </div>
                        </div>
                    </div>

                    <DialogFooter
                        class="sticky -bottom-6 -mx-6 -mb-6 border-t bg-background px-6 py-3"
                    >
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
