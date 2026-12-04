<script setup lang="ts">
import { Form, Head, Link, router, useHttp } from '@inertiajs/vue3';
import {
    Download,
    Eye,
    MapPin,
    Pencil,
    Plus,
    RotateCcw,
    Trash2,
    TriangleAlert,
    Upload,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ClientController from '@/actions/App/Http/Controllers/ClientController';
import ClientImportController from '@/actions/App/Http/Controllers/ClientImportController';
import ClientPhotosField from '@/components/clients/ClientPhotosField.vue';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import DateInput from '@/components/DateInput.vue';
import InputError from '@/components/InputError.vue';
import LocationActions from '@/components/map/LocationActions.vue';
import LocationField from '@/components/map/LocationField.vue';
import MarkersMap from '@/components/map/MarkersMap.vue';
import RegionSelect from '@/components/RegionSelect.vue';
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
import { useServerTable } from '@/composables/useServerTable';
import { useViewMode } from '@/composables/useViewMode';
import { formatDateId } from '@/lib/date';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';
import {
    DEFAULT_CITY,
    DEFAULT_CLIENT_MAP_CENTER,
    DEFAULT_DISTRICT,
    DEFAULT_PROVINCE,
} from '@/lib/indonesia-regions';
import { packageLabel, packageSummary } from '@/lib/package-label';
import { index } from '@/routes/clients';
import { index as workOrdersIndex } from '@/routes/teknisi/work-orders';
import type { Paginated, SortDirection } from '@/types';

type InvoiceStatus = 'unpaid' | 'pending' | 'paid' | 'failed';
type PaymentMethod = 'midtrans' | 'cash' | 'transfer';
type ClientStatus =
    'pending_installation' | 'active' | 'inactive' | 'suspended';

type Payment = {
    id: number;
    method: PaymentMethod;
    amount: number;
    paid_at: string;
    collector: { id: number; name: string } | null;
};

type Invoice = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
    due_date: string;
    paid_at: string | null;
    created_at: string;
    payments: Payment[];
};

type OdpRef = {
    id: number;
    code: string;
    name: string;
    odc: {
        id: number;
        code: string;
        name: string;
        olt: { id: number; code: string; name: string };
    };
};

type OdpPortRef = {
    id: number;
    port_number: number;
    cable_used_m: number | null;
    cable_loss_db: number | null;
    final_power_db: number | null;
    splice_notes: string | null;
};

type CollectorListRef = {
    id: number;
    name: string;
    collector: { id: number; name: string } | null;
};

type Client = {
    id: number;
    sales_id: number;
    collector_list_id: number | null;
    package_id: number | null;
    odp_id: number | null;
    name: string;
    phone: string | null;
    address: string | null;
    village: string | null;
    district: string | null;
    city: string | null;
    province: string | null;
    latitude: number | null;
    longitude: number | null;
    router_ip: string | null;
    bandwidth_source_id?: number | null;
    modem_sn: string | null;
    status: ClientStatus;
    billing_due_day: number;
    joined_at: string;
    /** Set when the client is in the trash. */
    deleted_at: string | null;
    sales: { id: number; name: string } | null;
    collector_list: CollectorListRef | null;
    package: {
        id: number;
        name: string;
        speed_mbps: number | null;
        price: number;
    } | null;
    odp: OdpRef | null;
    odp_port: OdpPortRef | null;
};

/** What the detail dialog loads on demand, besides the row itself. */
type ClientHistory = {
    photos: { id: number; foto_link: string }[];
    invoices: Invoice[];
    work_orders: WorkOrderRef[];
};

type WorkOrderRef = {
    id: number;
    type: 'maintenance' | 'psb';
    status: 'pending' | 'in_progress' | 'completed' | 'cancelled';
    scheduled_at: string | null;
    completed_at: string | null;
    notes: string | null;
    created_at: string;
    teknisi: { id: number; name: string } | null;
};

type TimelineEvent = {
    key: string;
    date: string;
    kind: 'invoice' | 'payment' | 'work_order';
    title: string;
    detail: string;
};

type Option = { id: number; name: string };

type PackageOption = Option & {
    /** Empty means a general package every sales can sell. */
    sales_ids: number[];
    speed_mbps: number | null;
    price: number;
};

type OdpPortOption = {
    port_number: number;
    client_id: number | null;
};

type ImportColumn = {
    key: string;
    header: string;
    required: boolean;
    description: string;
};

type OdpOption = Option & {
    code: string;
    capacity_ports: number;
    clients_count: number;
    ports: OdpPortOption[];
    odc: {
        id: number;
        code: string;
        name: string;
        olt: { id: number; code: string; name: string };
    };
};

const props = defineProps<{
    clients: Paginated<Client>;
    filters: {
        search: string | null;
        status: ClientStatus | null;
        sales_id: number | null;
        /** Join month "YYYY-MM". */
        joined: string | null;
        /** "1" while the trash is shown. */
        trashed: '1' | null;
        sort: string;
        direction: SortDirection;
        per_page: number;
    };
    stats: { total: number; active: number; inactive: number };
    /** Clients in the trash (deleted, can still be restored). */
    trashedCount: number;
    /** Months clients were installed in, newest first. */
    joinedOptions: string[];
    /** The client of an "?edit=ID" link, even when it is not on this page. */
    editClient: Client | null;
    salesOptions: (Option & { parent_sales_id: number | null })[];
    packageOptions: PackageOption[];
    bandwidthSourceOptions: { id: number; name: string; ip_prefix: string }[];
    odpOptions: OdpOption[];
    importColumns: ImportColumn[];
    /** Active clients sharing an IP router / SN modem: client id => warnings. */
    networkConflicts: Record<number, string[]>;
}>();

const table = useServerTable({
    url: index().url,
    filters: props.filters,
    page: props.clients.current_page,
    defaults: { sort: 'name', direction: 'asc', per_page: 25 },
    only: ['clients', 'filters', 'stats', 'networkConflicts', 'trashedCount'],
});

const isTrashView = computed(() => table.query.trashed === '1');

function toggleTrashView() {
    table.update({ trashed: isTrashView.value ? null : '1' });
}

const {
    isDialogOpen: isConfirmPasswordOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function reportError(errors: Record<string, string>, fallback: string) {
    toast.error((Object.values(errors)[0] as string | undefined) ?? fallback);
}

async function trashClient(client: Client) {
    if (
        !(await confirmAction({
            title: `Hapus client "${client.name}"?`,
            description:
                'Client dipindah ke Sampah dan tidak muncul lagi di daftar, topologi, maupun penagihan. Bisa dipulihkan kapan saja dari Sampah.',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(ClientController.destroy.url(client.id), {
        preserveScroll: true,
        onError: (errors) => reportError(errors, 'Client gagal dihapus.'),
    });
}

function restoreClient(client: Client) {
    router.patch(
        ClientController.restore.url(client.id),
        {},
        {
            preserveScroll: true,
            onError: (errors) =>
                reportError(errors, 'Client gagal dipulihkan.'),
        },
    );
}

async function forceDeleteClient(client: Client) {
    if (
        !(await confirmAction({
            title: `Hapus permanen "${client.name}"?`,
            description:
                'Untuk client yang salah input. Client beserta invoice, work order, keluhan, dan fotonya dihapus selamanya dan tidak bisa dikembalikan. Ditolak kalau client sudah punya pembayaran atau work order yang selesai.',
            confirmLabel: 'Hapus Permanen',
            destructive: true,
        }))
    ) {
        return;
    }

    withConfirmedPassword(() =>
        router.delete(ClientController.forceDestroy.url(client.id), {
            preserveScroll: true,
            onError: (errors) =>
                reportError(errors, 'Client gagal dihapus permanen.'),
        }),
    );
}

const statusFilter = computed({
    get: () => table.query.status ?? 'all',
    set: (value: string) =>
        table.update({
            status: value === 'all' ? null : (value as ClientStatus),
        }),
});

const salesFilter = computed({
    get: () =>
        table.query.sales_id === null ? 'all' : String(table.query.sales_id),
    set: (value: string) =>
        table.update({ sales_id: value === 'all' ? null : Number(value) }),
});

/** Clients installed in one month ("YYYY-MM"). */
const joinedFilter = computed({
    get: () => table.query.joined ?? 'all',
    set: (value: string) =>
        table.update({ joined: value === 'all' ? null : value }),
});

function joinedLabel(month: string): string {
    const [year, monthNumber] = month.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', {
        month: 'long',
        year: 'numeric',
    }).format(new Date(year, monthNumber - 1, 1));
}

const isFiltering = computed(
    () =>
        table.query.status !== null ||
        table.query.sales_id !== null ||
        table.query.joined !== null,
);

function resetFilters() {
    table.update({ status: null, sales_id: null, joined: null });
}

/**
 * IP router and SN modem of a nonaktif client are only a record of the
 * device that was withdrawn, so both are shown struck through.
 */
function deviceClass(client: Client, value: string | null): string {
    return client.status === 'inactive' && value
        ? 'text-muted-foreground line-through'
        : '';
}

function deviceTitle(client: Client, value: string | null): string | undefined {
    return client.status === 'inactive' && value
        ? 'Perangkat sudah ditarik'
        : undefined;
}

function conflictsOf(client: Client): string[] {
    return props.networkConflicts[client.id] ?? [];
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Data Client', href: index() }],
    },
});

const viewMode = useViewMode('clients');

const statusLabel: Record<ClientStatus, string> = {
    pending_installation: 'Menunggu Pasang',
    active: 'Aktif',
    inactive: 'Nonaktif',
    suspended: 'Suspend',
};

const statusVariant: Record<
    ClientStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    pending_installation: 'outline',
    active: 'default',
    inactive: 'secondary',
    suspended: 'destructive',
};

function fullAddress(client: Client): string {
    return (
        [
            client.address,
            client.village,
            client.district,
            client.city,
            client.province,
        ]
            .filter(Boolean)
            .join(', ') || 'Alamat belum diisi'
    );
}

function odpPath(odp: OdpRef | OdpOption | null): string {
    if (!odp) {
        return 'Belum terhubung ke ODP';
    }

    return `${odp.odc.olt.name} → ${odp.odc.name} → ${odp.name}`;
}

function portInfo(port: OdpPortRef | null): string {
    if (!port) {
        return 'Belum ada data port';
    }

    const parts = [`Port ${port.port_number}`];

    parts.push(
        port.cable_used_m !== null
            ? `${port.cable_used_m} m kabel`
            : 'panjang kabel belum diisi',
    );

    if (port.cable_loss_db !== null) {
        parts.push(`redaman ${port.cable_loss_db} dB`);
    }

    if (port.final_power_db !== null) {
        parts.push(`power akhir ${port.final_power_db} dB`);
    }

    return parts.join(' · ');
}

const invoiceStatusLabel: Record<InvoiceStatus, string> = {
    unpaid: 'Belum Bayar',
    pending: 'Menunggu',
    paid: 'Lunas',
    failed: 'Gagal',
};

const invoiceStatusVariant: Record<
    InvoiceStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    unpaid: 'destructive',
    pending: 'secondary',
    paid: 'default',
    failed: 'destructive',
};

const paymentMethodLabel: Record<PaymentMethod, string> = {
    midtrans: 'Midtrans',
    cash: 'Cash',
    transfer: 'Transfer',
};

/** Sorting, searching and paging all happen on the server. */
const columns = [
    { key: 'id', label: 'ID Pelanggan', sortable: true },
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'package', label: 'Paket', sortable: true },
    { key: 'sales', label: 'Sales', sortable: true },
    { key: 'collector', label: 'Kolektor', sortable: true },
    { key: 'router_ip', label: 'IP Router', sortable: true },
    { key: 'modem_sn', label: 'SN Modem', sortable: true },
    { key: 'phone', label: 'No. HP' },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'joined_at', label: 'Tgl. Pasang', sortable: true },
];

const noHistory: ClientHistory = { photos: [], invoices: [], work_orders: [] };

const detailRow = ref<Client | null>(null);
const detailHistory = ref<ClientHistory>(noHistory);
const detailLoading = ref(false);
const isDetailOpen = ref(false);
const http = useHttp();

/** The row plus its history, which loads in after the dialog opens. */
const detailClient = computed(() =>
    detailRow.value ? { ...detailRow.value, ...detailHistory.value } : null,
);

async function openDetail(client: Client) {
    detailRow.value = client;
    detailHistory.value = noHistory;
    detailLoading.value = true;
    isDetailOpen.value = true;

    try {
        const history = (await http.submit(
            ClientController.show(client.id),
        )) as ClientHistory;

        // Ignore the answer if another client was opened in the meantime.
        if (detailRow.value?.id === client.id) {
            detailHistory.value = history;
        }
    } finally {
        if (detailRow.value?.id === client.id) {
            detailLoading.value = false;
        }
    }
}

const workOrderTypeLabel: Record<WorkOrderRef['type'], string> = {
    psb: 'PSB',
    maintenance: 'Maintenance',
};

const workOrderStatusLabel: Record<WorkOrderRef['status'], string> = {
    pending: 'Pending',
    in_progress: 'Dikerjakan',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
};

const timelineKindLabel: Record<TimelineEvent['kind'], string> = {
    invoice: 'Tagihan',
    payment: 'Pembayaran',
    work_order: 'Work Order',
};

const detailTimeline = computed<TimelineEvent[]>(() => {
    const client = detailClient.value;

    if (!client) {
        return [];
    }

    const events: TimelineEvent[] = [];

    for (const invoice of client.invoices) {
        events.push({
            key: `invoice-${invoice.id}`,
            date: invoice.created_at,
            kind: 'invoice',
            title: `Tagihan ${formatPeriod(invoice.period_month, invoice.period_year)} terbit`,
            detail: `${formatRupiah(invoice.amount)} · jatuh tempo ${formatDate(invoice.due_date)} · ${invoiceStatusLabel[invoice.status]}`,
        });

        for (const payment of invoice.payments) {
            events.push({
                key: `payment-${payment.id}`,
                date: payment.paid_at,
                kind: 'payment',
                title: `Pembayaran ${formatPeriod(invoice.period_month, invoice.period_year)}`,
                detail: [
                    formatRupiah(payment.amount),
                    paymentMethodLabel[payment.method],
                    payment.collector?.name,
                ]
                    .filter(Boolean)
                    .join(' · '),
            });
        }
    }

    for (const workOrder of client.work_orders) {
        events.push({
            key: `work-order-${workOrder.id}`,
            date:
                workOrder.completed_at ??
                workOrder.scheduled_at ??
                workOrder.created_at,
            kind: 'work_order',
            title: `${workOrderTypeLabel[workOrder.type]} — ${workOrderStatusLabel[workOrder.status]}`,
            detail: [
                workOrder.teknisi
                    ? `Teknisi: ${workOrder.teknisi.name}`
                    : 'Belum ada teknisi',
                workOrder.notes,
            ]
                .filter(Boolean)
                .join(' · '),
        });
    }

    return events.sort(
        (a, b) => new Date(b.date).getTime() - new Date(a.date).getTime(),
    );
});

const detailMarkers = computed(() => {
    if (!detailClient.value?.latitude || !detailClient.value?.longitude) {
        return [];
    }

    return [
        {
            id: detailClient.value.id,
            latitude: detailClient.value.latitude,
            longitude: detailClient.value.longitude,
            title: detailClient.value.name,
        },
    ];
});

const isFormOpen = ref(false);
const editing = ref<Client | null>(null);

const name = ref('');
const phone = ref('');
const salesId = ref('');
/** Select value for "no package yet" (Reka UI selects can't use ''). */
const NO_PACKAGE = 'none';
const packageId = ref(NO_PACKAGE);
const odpId = ref<string>('none');
const portNumber = ref<string>('none');
const cableUsedM = ref('');
const routerIp = ref('');
/** Select value for "match the bandwidth source by IP" (Reka UI selects can't use ''). */
const AUTO_BANDWIDTH_SOURCE = 'auto';
const bandwidthSourceId = ref(AUTO_BANDWIDTH_SOURCE);
const modemSn = ref('');
const status = ref<ClientStatus>('active');
/** The client was nonaktif when the form opened (device already withdrawn). */
const wasInactive = ref(false);
const joinedAt = ref('');

/** Bills fall due on the day of installation, from the month after. */
const billingDueDay = computed(() => {
    const day = Number(joinedAt.value.slice(8, 10));

    return day >= 1 && day <= 31 ? day : null;
});
const address = ref('');
const village = ref('');
const district = ref(DEFAULT_DISTRICT);
const city = ref(DEFAULT_CITY);
const province = ref(DEFAULT_PROVINCE);
const coords = ref<{ latitude: number | null; longitude: number | null }>({
    latitude: DEFAULT_CLIENT_MAP_CENTER[0],
    longitude: DEFAULT_CLIENT_MAP_CENTER[1],
});

const availableOdpOptions = computed(() =>
    props.odpOptions.filter(
        (odp) =>
            odp.clients_count < odp.capacity_ports ||
            String(odp.id) === odpId.value,
    ),
);

const availablePortNumbers = computed<number[]>(() => {
    const odp = props.odpOptions.find((o) => String(o.id) === odpId.value);

    if (!odp) {
        return [];
    }

    const ownClientId = editing.value?.id ?? null;
    const taken = new Set(
        odp.ports
            .filter(
                (port) =>
                    port.client_id !== null && port.client_id !== ownClientId,
            )
            .map((port) => port.port_number),
    );

    return Array.from({ length: odp.capacity_ports }, (_, i) => i + 1).filter(
        (n) => !taken.has(n),
    );
});

let suppressPortReset = false;

const availablePackageOptions = computed(() => {
    const sales = props.salesOptions.find(
        (o) => String(o.id) === salesId.value,
    );
    const allowedSalesIds = [sales?.id, sales?.parent_sales_id];

    return props.packageOptions.filter(
        (pkg) =>
            pkg.sales_ids.length === 0 ||
            pkg.sales_ids.some((id) => allowedSalesIds.includes(id)),
    );
});

watch(salesId, () => {
    const stillAvailable = availablePackageOptions.value.some(
        (pkg) => String(pkg.id) === packageId.value,
    );

    if (!stillAvailable) {
        packageId.value = availablePackageOptions.value[0]
            ? String(availablePackageOptions.value[0].id)
            : NO_PACKAGE;
    }
});

watch(odpId, () => {
    if (suppressPortReset) {
        return;
    }

    portNumber.value = 'none';
    cableUsedM.value = '';
});

const formAction = computed(() =>
    editing.value
        ? ClientController.update.form(editing.value.id)
        : ClientController.store.form(),
);

function toDateInput(date: string): string {
    return date.slice(0, 10);
}

/** "Foto Rumah": photos already saved, and new ones sent with the form. */
const existingPhotos = ref<{ id: number; foto_link: string }[]>([]);
const newPhotos = ref<File[]>([]);
const photosLoading = ref(false);
const deletingPhotoId = ref<number | null>(null);

function withNewPhotos(data: Record<string, unknown>) {
    return { ...data, fotos: newPhotos.value };
}

/** The list rows don't carry photos; fetch them when a client is edited. */
async function loadExistingPhotos(clientId: number) {
    photosLoading.value = true;

    try {
        const history = (await http.submit(
            ClientController.show(clientId),
        )) as ClientHistory;

        if (editing.value?.id === clientId) {
            existingPhotos.value = history.photos;
        }
    } finally {
        if (editing.value?.id === clientId) {
            photosLoading.value = false;
        }
    }
}

async function deleteExistingPhoto(photoId: number) {
    const client = editing.value;

    if (
        !client ||
        !(await confirmAction({
            title: 'Hapus foto ini?',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    deletingPhotoId.value = photoId;

    router.delete(
        ClientController.destroyPhoto.url({
            client: client.id,
            photo: photoId,
        }),
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                existingPhotos.value = existingPhotos.value.filter(
                    (photo) => photo.id !== photoId,
                );
            },
            onFinish: () => {
                deletingPhotoId.value = null;
            },
        },
    );
}

function openCreate() {
    suppressPortReset = true;
    existingPhotos.value = [];
    newPhotos.value = [];
    photosLoading.value = false;
    editing.value = null;
    name.value = '';
    phone.value = '';
    salesId.value = props.salesOptions[0]
        ? String(props.salesOptions[0].id)
        : '';
    packageId.value = availablePackageOptions.value[0]
        ? String(availablePackageOptions.value[0].id)
        : NO_PACKAGE;
    odpId.value = 'none';
    portNumber.value = 'none';
    cableUsedM.value = '';
    routerIp.value = '';
    bandwidthSourceId.value = AUTO_BANDWIDTH_SOURCE;
    modemSn.value = '';
    status.value = 'active';
    wasInactive.value = false;
    joinedAt.value = new Date().toISOString().slice(0, 10);
    address.value = '';
    village.value = '';
    district.value = DEFAULT_DISTRICT;
    city.value = DEFAULT_CITY;
    province.value = DEFAULT_PROVINCE;
    coords.value = {
        latitude: DEFAULT_CLIENT_MAP_CENTER[0],
        longitude: DEFAULT_CLIENT_MAP_CENTER[1],
    };
    isFormOpen.value = true;
    nextTick(() => {
        suppressPortReset = false;
    });
}

function openEdit(client: Client) {
    suppressPortReset = true;
    editing.value = client;
    existingPhotos.value = [];
    newPhotos.value = [];
    loadExistingPhotos(client.id);
    name.value = client.name;
    phone.value = client.phone ?? '';
    salesId.value = String(client.sales_id);
    packageId.value = client.package_id
        ? String(client.package_id)
        : NO_PACKAGE;
    odpId.value = client.odp_id ? String(client.odp_id) : 'none';
    portNumber.value = client.odp_port
        ? String(client.odp_port.port_number)
        : 'none';
    cableUsedM.value = client.odp_port?.cable_used_m?.toString() ?? '';
    routerIp.value = client.router_ip ?? '';
    bandwidthSourceId.value = client.bandwidth_source_id
        ? String(client.bandwidth_source_id)
        : AUTO_BANDWIDTH_SOURCE;
    modemSn.value = client.modem_sn ?? '';
    status.value = client.status;
    wasInactive.value = client.status === 'inactive';
    joinedAt.value = toDateInput(client.joined_at);
    address.value = client.address ?? '';
    village.value = client.village ?? '';
    district.value =
        client.district ||
        (client.city || client.province ? '' : DEFAULT_DISTRICT);
    // Clients saved without a wilayah start from the default Blitar area.
    city.value = client.city || (client.province ? '' : DEFAULT_CITY);
    province.value = client.province || DEFAULT_PROVINCE;

    coords.value = {
        latitude: client.latitude ?? DEFAULT_CLIENT_MAP_CENTER[0],
        longitude: client.longitude ?? DEFAULT_CLIENT_MAP_CENTER[1],
    };
    isFormOpen.value = true;
    nextTick(() => {
        suppressPortReset = false;
    });
}

const isImportOpen = ref(false);

function importRowErrors(errors: Record<string, string>): string[] {
    return Object.entries(errors)
        .filter(([key]) => key.startsWith('rows.'))
        .sort(([a], [b]) => Number(a.slice(5)) - Number(b.slice(5)))
        .map(([, message]) => message);
}

const { can } = usePermissions();

onMounted(() => {
    const url = new URL(window.location.href);
    const editId = Number(url.searchParams.get('edit'));
    const client = props.editClient;

    if (client && client.id === editId && can('clients.update')) {
        openEdit(client);
    }

    if (url.searchParams.has('edit')) {
        url.searchParams.delete('edit');
        window.history.replaceState({}, '', url.toString());
    }
});
</script>

<template>
    <Head title="Data Client" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Data Client</h1>
                <p class="text-sm text-muted-foreground">
                    Seluruh client yang terdaftar, beserta paket, sales, dan
                    router IP masing-masing.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button
                    v-if="can('clients.import')"
                    variant="outline"
                    @click="isImportOpen = true"
                >
                    <Upload class="size-4" />
                    Import CSV
                </Button>
                <Button
                    v-if="can('clients.create')"
                    :disabled="salesOptions.length === 0"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    Tambah Client
                </Button>
            </div>
        </div>

        <p
            v-if="salesOptions.length === 0"
            class="text-sm text-muted-foreground"
        >
            Tambahkan sales aktif terlebih dahulu sebelum membuat client.
        </p>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <StatTile label="Total Client" :value="stats.total" />
            <StatTile label="Aktif" :value="stats.active" />
            <StatTile label="Nonaktif/Suspend" :value="stats.inactive" />
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Select v-model="statusFilter">
                <SelectTrigger class="w-44">
                    <SelectValue placeholder="Status" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua (tanpa Suspend)</SelectItem>
                    <SelectItem
                        v-for="(label, value) in statusLabel"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="salesFilter">
                <SelectTrigger class="w-44">
                    <SelectValue placeholder="Sales" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Sales</SelectItem>
                    <SelectItem
                        v-for="sales in salesOptions"
                        :key="sales.id"
                        :value="String(sales.id)"
                    >
                        {{ sales.name }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="joinedFilter">
                <SelectTrigger class="w-44" aria-label="Bulan join">
                    <SelectValue placeholder="Bulan join" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua bulan join</SelectItem>
                    <SelectItem
                        v-for="month in joinedOptions"
                        :key="month"
                        :value="month"
                    >
                        Join {{ joinedLabel(month) }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Button
                v-if="isFiltering"
                variant="ghost"
                size="sm"
                @click="resetFilters"
            >
                <X class="size-4" />
                Reset Filter
            </Button>

            <Button
                v-if="
                    can('clients.delete') && (trashedCount > 0 || isTrashView)
                "
                :variant="isTrashView ? 'secondary' : 'ghost'"
                size="sm"
                class="ml-auto"
                @click="toggleTrashView"
            >
                <Trash2 class="size-4" />
                {{
                    isTrashView
                        ? 'Kembali ke daftar'
                        : `Sampah (${trashedCount})`
                }}
            </Button>
        </div>

        <p
            v-if="isTrashView"
            class="rounded-md border border-dashed border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-muted-foreground"
        >
            Menampilkan client yang dihapus. Pulihkan kalau terhapus tidak
            sengaja, atau hapus permanen kalau client ini salah input.
        </p>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="clients.data"
            :row-key="(row) => row.id"
            :paginator="clients"
            :sort="filters.sort"
            :direction="filters.direction"
            :search="filters.search"
            :loading="table.loading.value"
            search-placeholder="Cari nama, HP, IP, SN modem, alamat..."
            @query="table.update"
            :row-class="
                (row) =>
                    conflictsOf(row).length > 0
                        ? 'bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200'
                        : undefined
            "
        >
            <template #cell-name="{ row }">
                {{ row.name }}
                <p
                    v-for="conflict in conflictsOf(row)"
                    :key="conflict"
                    class="mt-0.5 flex items-center gap-1 text-xs font-medium text-red-600 dark:text-red-400"
                >
                    <TriangleAlert class="size-3.5 shrink-0" />
                    {{ conflict }}
                </p>
            </template>
            <template #cell-package="{ row }">
                <template v-if="row.package">
                    {{ packageSummary(row.package) }}
                </template>
                <Badge v-else variant="outline">Belum ada paket</Badge>
            </template>
            <template #cell-sales="{ row }">
                {{ row.sales?.name ?? '-' }}
            </template>
            <template #cell-collector="{ row }">
                {{ row.collector_list?.collector?.name ?? '-' }}
            </template>
            <template #cell-router_ip="{ row }">
                <span
                    :class="deviceClass(row, row.router_ip)"
                    :title="deviceTitle(row, row.router_ip)"
                >
                    {{ row.router_ip ?? '-' }}
                </span>
            </template>
            <template #cell-modem_sn="{ row }">
                <span
                    :class="deviceClass(row, row.modem_sn)"
                    :title="deviceTitle(row, row.modem_sn)"
                >
                    {{ row.modem_sn ?? '-' }}
                </span>
            </template>
            <template #cell-phone="{ row }">
                {{ row.phone ?? '-' }}
            </template>
            <template #cell-status="{ row }">
                <Badge :variant="statusVariant[row.status]">
                    {{ statusLabel[row.status] }}
                </Badge>
            </template>
            <template #cell-joined_at="{ row }">
                {{ formatDateId(row.joined_at) }}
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
                    <template v-if="row.deleted_at">
                        <Button
                            v-if="can('clients.delete')"
                            variant="ghost"
                            size="icon-sm"
                            title="Pulihkan"
                            @click="restoreClient(row)"
                        >
                            <RotateCcw class="size-4" />
                        </Button>
                        <Button
                            v-if="can('clients.force_delete')"
                            variant="ghost"
                            size="icon-sm"
                            class="text-destructive hover:text-destructive"
                            title="Hapus permanen"
                            @click="forceDeleteClient(row)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </template>
                    <template v-else>
                        <Button
                            v-if="can('clients.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(row)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="can('clients.delete')"
                            variant="ghost"
                            size="icon-sm"
                            title="Hapus"
                            @click="trashClient(row)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </template>
                </div>
            </template>
        </DataTable>

        <DataGrid
            v-else
            :items="clients.data"
            :row-key="(item) => item.id"
            :paginator="clients"
            :search="filters.search"
            :loading="table.loading.value"
            search-placeholder="Cari nama, HP, IP, SN modem, alamat..."
            @query="table.update"
        >
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.id }} · {{ fullAddress(item) }}
                            </p>
                        </div>
                        <Badge :variant="statusVariant[item.status]">
                            {{ statusLabel[item.status] }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Paket:
                        {{ item.package ? packageSummary(item.package) : '-' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Sales: {{ item.sales?.name ?? '-' }} · Kolektor:
                        {{ item.collector_list?.collector?.name ?? '-' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        IP:
                        <span
                            :class="deviceClass(item, item.router_ip)"
                            :title="deviceTitle(item, item.router_ip)"
                            >{{ item.router_ip ?? '-' }}</span
                        >
                        · HP:
                        {{ item.phone ?? '-' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        SN Modem:
                        <span
                            :class="deviceClass(item, item.modem_sn)"
                            :title="deviceTitle(item, item.modem_sn)"
                            >{{ item.modem_sn ?? '-' }}</span
                        >
                    </p>
                    <p
                        v-for="conflict in conflictsOf(item)"
                        :key="conflict"
                        class="flex items-center gap-1 rounded-md bg-red-50 px-2 py-1 text-xs font-medium text-red-600 dark:bg-red-950/40 dark:text-red-400"
                    >
                        <TriangleAlert class="size-3.5 shrink-0" />
                        {{ conflict }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Terpasang: {{ formatDateId(item.joined_at) }}
                    </p>
                    <div class="mt-2 flex justify-end gap-1">
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="openDetail(item)"
                        >
                            <Eye class="size-4" />
                        </Button>
                        <template v-if="item.deleted_at">
                            <Button
                                v-if="can('clients.delete')"
                                variant="ghost"
                                size="icon-sm"
                                title="Pulihkan"
                                @click="restoreClient(item)"
                            >
                                <RotateCcw class="size-4" />
                            </Button>
                            <Button
                                v-if="can('clients.force_delete')"
                                variant="ghost"
                                size="icon-sm"
                                class="text-destructive hover:text-destructive"
                                title="Hapus permanen"
                                @click="forceDeleteClient(item)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </template>
                        <template v-else>
                            <Button
                                v-if="can('clients.update')"
                                variant="ghost"
                                size="icon-sm"
                                @click="openEdit(item)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                v-if="can('clients.delete')"
                                variant="ghost"
                                size="icon-sm"
                                title="Hapus"
                                @click="trashClient(item)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </template>
                    </div>
                </div>
            </template>
        </DataGrid>

        <Dialog v-model:open="isDetailOpen">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ detailClient?.name }}</DialogTitle>
                </DialogHeader>

                <div
                    v-if="detailClient && detailClient.photos.length > 0"
                    class="grid grid-cols-3 gap-2"
                >
                    <a
                        v-for="photo in detailClient.photos"
                        :key="photo.id"
                        :href="photo.foto_link"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <img
                            :src="photo.foto_link"
                            alt="Foto client"
                            class="h-24 w-full rounded-lg object-cover"
                        />
                    </a>
                </div>

                <dl
                    v-if="detailClient"
                    class="grid grid-cols-3 gap-x-4 gap-y-3 text-sm"
                >
                    <dt class="text-muted-foreground">ID Pelanggan</dt>
                    <dd class="col-span-2">{{ detailClient.id }}</dd>

                    <dt class="text-muted-foreground">Status</dt>
                    <dd class="col-span-2">
                        <Badge :variant="statusVariant[detailClient.status]">
                            {{ statusLabel[detailClient.status] }}
                        </Badge>
                    </dd>

                    <dt class="text-muted-foreground">Alamat</dt>
                    <dd class="col-span-2">
                        {{ detailClient.address ?? '-' }}
                    </dd>

                    <dt class="text-muted-foreground">Desa/Kelurahan</dt>
                    <dd class="col-span-2">
                        {{ detailClient.village ?? '-' }}
                    </dd>

                    <dt class="text-muted-foreground">Kecamatan</dt>
                    <dd class="col-span-2">
                        {{ detailClient.district ?? '-' }}
                    </dd>

                    <dt class="text-muted-foreground">Kota/Kabupaten</dt>
                    <dd class="col-span-2">{{ detailClient.city ?? '-' }}</dd>

                    <dt class="text-muted-foreground">Provinsi</dt>
                    <dd class="col-span-2">
                        {{ detailClient.province ?? '-' }}
                    </dd>

                    <dt class="text-muted-foreground">No. HP</dt>
                    <dd class="col-span-2">{{ detailClient.phone ?? '-' }}</dd>

                    <dt class="text-muted-foreground">IP Router</dt>
                    <dd class="col-span-2">
                        <span
                            :class="
                                deviceClass(
                                    detailClient,
                                    detailClient.router_ip,
                                )
                            "
                            >{{ detailClient.router_ip ?? '-' }}</span
                        >
                        <span
                            v-if="
                                detailClient.status === 'inactive' &&
                                (detailClient.router_ip ||
                                    detailClient.modem_sn)
                            "
                            class="ml-1 text-xs text-muted-foreground"
                            >(ditarik)</span
                        >
                    </dd>

                    <dt class="text-muted-foreground">SN Modem</dt>
                    <dd class="col-span-2">
                        <span
                            :class="
                                deviceClass(detailClient, detailClient.modem_sn)
                            "
                            >{{ detailClient.modem_sn ?? '-' }}</span
                        >
                    </dd>

                    <template v-if="conflictsOf(detailClient).length > 0">
                        <dt class="text-red-600 dark:text-red-400">
                            Peringatan
                        </dt>
                        <dd class="col-span-2 text-red-600 dark:text-red-400">
                            <p
                                v-for="conflict in conflictsOf(detailClient)"
                                :key="conflict"
                            >
                                {{ conflict }}
                            </p>
                        </dd>
                    </template>

                    <dt class="text-muted-foreground">Paket</dt>
                    <dd class="col-span-2">
                        {{
                            detailClient.package
                                ? `${packageSummary(detailClient.package)}/bln`
                                : '-'
                        }}
                    </dd>

                    <dt class="text-muted-foreground">Sales</dt>
                    <dd class="col-span-2">
                        {{ detailClient.sales?.name ?? '-' }}
                    </dd>

                    <dt class="text-muted-foreground">Kolektor</dt>
                    <dd class="col-span-2">
                        {{
                            detailClient.collector_list?.collector?.name ?? '-'
                        }}
                    </dd>

                    <dt class="text-muted-foreground">Jalur PON</dt>
                    <dd class="col-span-2">{{ odpPath(detailClient.odp) }}</dd>

                    <dt class="text-muted-foreground">Port ODP</dt>
                    <dd class="col-span-2">
                        {{ portInfo(detailClient.odp_port) }}
                    </dd>

                    <template v-if="detailClient.odp_port?.splice_notes">
                        <dt class="text-muted-foreground">Catatan Sambungan</dt>
                        <dd class="col-span-2">
                            {{ detailClient.odp_port.splice_notes }}
                        </dd>
                    </template>

                    <dt class="text-muted-foreground">Tgl. Pasang</dt>
                    <dd class="col-span-2">
                        {{ formatDateId(detailClient.joined_at) }}
                    </dd>
                </dl>

                <MarkersMap
                    v-if="detailMarkers.length > 0"
                    :markers="detailMarkers"
                    height="220px"
                />
                <LocationActions
                    v-if="detailMarkers.length > 0"
                    :latitude="detailMarkers[0].latitude"
                    :longitude="detailMarkers[0].longitude"
                />

                <div
                    v-if="detailClient && detailLoading"
                    class="flex items-center justify-center gap-2 py-6 text-sm text-muted-foreground"
                >
                    <Spinner />
                    Memuat riwayat pembayaran dan aktivitas...
                </div>

                <div
                    v-if="detailClient && !detailLoading"
                    class="mt-2 flex flex-col gap-2"
                >
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-medium">Info Pembayaran</h3>
                        <Badge
                            v-if="detailClient.invoices[0]"
                            :variant="
                                invoiceStatusVariant[
                                    detailClient.invoices[0].status
                                ]
                            "
                        >
                            {{
                                formatPeriod(
                                    detailClient.invoices[0].period_month,
                                    detailClient.invoices[0].period_year,
                                )
                            }}:
                            {{
                                invoiceStatusLabel[
                                    detailClient.invoices[0].status
                                ]
                            }}
                        </Badge>
                    </div>

                    <div
                        v-if="detailClient.invoices.length === 0"
                        class="rounded-lg border border-dashed border-sidebar-border/70 p-4 text-center text-xs text-muted-foreground dark:border-sidebar-border"
                    >
                        Belum ada tagihan untuk client ini.
                    </div>

                    <div
                        v-else
                        class="overflow-x-auto rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
                    >
                        <table class="w-full text-xs">
                            <thead class="bg-muted/50 text-left">
                                <tr>
                                    <th class="px-3 py-2 font-medium">
                                        Periode
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Tagihan
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Status
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Dibayar
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="invoice in detailClient.invoices"
                                    :key="invoice.id"
                                    class="border-t border-sidebar-border/70 dark:border-sidebar-border"
                                >
                                    <td class="px-3 py-2 align-middle">
                                        {{
                                            formatPeriod(
                                                invoice.period_month,
                                                invoice.period_year,
                                            )
                                        }}
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ formatRupiah(invoice.amount) }}
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        <Badge
                                            :variant="
                                                invoiceStatusVariant[
                                                    invoice.status
                                                ]
                                            "
                                        >
                                            {{
                                                invoiceStatusLabel[
                                                    invoice.status
                                                ]
                                            }}
                                        </Badge>
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        <template
                                            v-if="invoice.payments.length > 0"
                                        >
                                            <div
                                                v-for="payment in invoice.payments"
                                                :key="payment.id"
                                            >
                                                {{
                                                    formatRupiah(payment.amount)
                                                }}
                                                ·
                                                {{
                                                    paymentMethodLabel[
                                                        payment.method
                                                    ]
                                                }}
                                                ·
                                                {{
                                                    formatDate(payment.paid_at)
                                                }}
                                                <template
                                                    v-if="payment.collector"
                                                >
                                                    ·
                                                    {{ payment.collector.name }}
                                                </template>
                                            </div>
                                        </template>
                                        <span v-else>-</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div
                    v-if="detailClient && !detailLoading"
                    class="mt-2 flex flex-col gap-2"
                >
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-medium">Riwayat Aktivitas</h3>
                        <div
                            v-if="can('work_orders.create')"
                            class="flex gap-2"
                        >
                            <Button as-child variant="outline" size="sm">
                                <Link
                                    :href="
                                        workOrdersIndex({
                                            query: {
                                                client_id: detailClient.id,
                                                type: 'psb',
                                            },
                                        })
                                    "
                                >
                                    <Wrench class="size-4" />
                                    Buat WO PSB
                                </Link>
                            </Button>
                            <Button as-child variant="outline" size="sm">
                                <Link
                                    :href="
                                        workOrdersIndex({
                                            query: {
                                                client_id: detailClient.id,
                                                type: 'maintenance',
                                            },
                                        })
                                    "
                                >
                                    <Wrench class="size-4" />
                                    Buat WO Maintenance
                                </Link>
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="detailTimeline.length === 0"
                        class="rounded-lg border border-dashed border-sidebar-border/70 p-4 text-center text-xs text-muted-foreground dark:border-sidebar-border"
                    >
                        Belum ada tagihan maupun work order untuk client ini.
                    </div>

                    <ol
                        v-else
                        class="divide-y rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
                    >
                        <li
                            v-for="event in detailTimeline"
                            :key="event.key"
                            class="flex items-start justify-between gap-4 px-3 py-2 text-xs"
                        >
                            <div>
                                <p class="font-medium">{{ event.title }}</p>
                                <p class="text-muted-foreground">
                                    {{ event.detail }}
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <Badge variant="outline">
                                    {{ timelineKindLabel[event.kind] }}
                                </Badge>
                                <span class="text-muted-foreground">
                                    {{ formatDate(event.date) }}
                                </span>
                            </div>
                        </li>
                    </ol>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isFormOpen">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                <Form
                    v-bind="formAction"
                    :transform="withNewPhotos"
                    @success="
                        isFormOpen = false;
                        newPhotos = [];
                    "
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{ editing ? 'Edit Client' : 'Tambah Client' }}
                        </DialogTitle>
                    </DialogHeader>

                    <div>
                        <h3 class="mb-3 text-sm font-medium">
                            Informasi Pelanggan
                        </h3>

                        <div class="grid gap-2">
                            <Label for="name">Nama</Label>
                            <Input
                                id="name"
                                name="name"
                                v-model="name"
                                required
                            />
                            <InputError :message="errors.name" />
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="phone">No. HP</Label>
                                <Input
                                    id="phone"
                                    name="phone"
                                    v-model="phone"
                                />
                                <InputError :message="errors.phone" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="joined_at">Tgl. Pasang</Label>
                                <DateInput
                                    id="joined_at"
                                    name="joined_at"
                                    v-model="joinedAt"
                                    required
                                />
                                <InputError :message="errors.joined_at" />
                            </div>
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label>Sales</Label>
                                <Select v-model="salesId">
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in salesOptions"
                                            :key="option.id"
                                            :value="String(option.id)"
                                        >
                                            {{ option.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="sales_id"
                                    :value="salesId"
                                />
                                <InputError :message="errors.sales_id" />
                            </div>
                            <div class="grid gap-2">
                                <Label>Paket</Label>
                                <Select v-model="packageId">
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="NO_PACKAGE">
                                            Belum ditentukan
                                        </SelectItem>
                                        <SelectItem
                                            v-for="option in availablePackageOptions"
                                            :key="option.id"
                                            :value="String(option.id)"
                                        >
                                            {{ packageLabel(option) }} ({{
                                                formatRupiah(option.price)
                                            }})
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="package_id"
                                    :value="
                                        packageId === NO_PACKAGE
                                            ? ''
                                            : packageId
                                    "
                                />
                                <p
                                    v-if="packageId === NO_PACKAGE"
                                    class="text-xs text-amber-600 dark:text-amber-500"
                                >
                                    Client tanpa paket tidak ditagih sampai
                                    paketnya diisi.
                                </p>
                                <InputError :message="errors.package_id" />
                            </div>
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label>Status</Label>
                                <Select v-model="status">
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="pending_installation"
                                            >Menunggu Pasang</SelectItem
                                        >
                                        <SelectItem value="active"
                                            >Aktif</SelectItem
                                        >
                                        <SelectItem value="inactive"
                                            >Nonaktif</SelectItem
                                        >
                                        <SelectItem value="suspended"
                                            >Suspend</SelectItem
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
                            <div class="grid gap-2">
                                <Label>Jatuh Tempo Tagihan</Label>
                                <p
                                    class="flex h-9 items-center rounded-md border border-dashed px-3 text-sm"
                                >
                                    {{
                                        billingDueDay
                                            ? `Tiap tanggal ${billingDueDay}`
                                            : '-'
                                    }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Ikut tanggal pasang. Bayar di akhir: tagihan
                                    pertama jatuh tempo sebulan setelah pasang.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        class="border-t border-sidebar-border/70 pt-4 dark:border-sidebar-border"
                    >
                        <h3 class="mb-3 text-sm font-medium">Jaringan</h3>

                        <div class="grid gap-2">
                            <Label>ODP (Titik Distribusi)</Label>
                            <Select v-model="odpId">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Belum terhubung ke ODP
                                    </SelectItem>
                                    <SelectItem
                                        v-for="option in availableOdpOptions"
                                        :key="option.id"
                                        :value="String(option.id)"
                                    >
                                        {{ odpPath(option) }} ({{
                                            option.clients_count
                                        }}/{{ option.capacity_ports }}
                                        port)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="odp_id"
                                :value="odpId === 'none' ? '' : odpId"
                            />
                            <InputError :message="errors.odp_id" />
                        </div>

                        <div v-if="odpId !== 'none'" class="mt-4 grid gap-2">
                            <Label>Port ODP</Label>
                            <Select v-model="portNumber">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Belum pilih port
                                    </SelectItem>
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
                                :value="portNumber === 'none' ? '' : portNumber"
                            />
                            <InputError :message="errors.port_number" />
                            <p
                                v-if="availablePortNumbers.length === 0"
                                class="text-xs text-destructive"
                            >
                                Semua port di ODP ini sudah terpakai.
                            </p>
                        </div>

                        <div
                            v-if="bandwidthSourceOptions.length"
                            class="mt-4 grid gap-2"
                        >
                            <Label>Sumber Bandwidth</Label>
                            <Select v-model="bandwidthSourceId">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="auto">
                                        Otomatis (dari IP router)
                                    </SelectItem>
                                    <SelectItem
                                        v-for="source in bandwidthSourceOptions"
                                        :key="source.id"
                                        :value="String(source.id)"
                                    >
                                        {{ source.name }} ({{
                                            source.ip_prefix
                                        }})
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="bandwidth_source_id"
                                :value="
                                    bandwidthSourceId === 'auto'
                                        ? ''
                                        : bandwidthSourceId
                                "
                            />
                            <InputError :message="errors.bandwidth_source_id" />
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="router_ip">IP Router</Label>
                                <Input
                                    id="router_ip"
                                    name="router_ip"
                                    v-model="routerIp"
                                    :disabled="status === 'inactive'"
                                />
                                <InputError :message="errors.router_ip" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="cable_used_m"
                                    >Panjang Kabel (meter)</Label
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

                        <div class="mt-4 grid gap-2">
                            <Label for="modem_sn">SN Modem</Label>
                            <Input
                                id="modem_sn"
                                name="modem_sn"
                                v-model="modemSn"
                                placeholder="mis. HWTC12345678"
                                :disabled="status === 'inactive'"
                            />
                            <InputError :message="errors.modem_sn" />
                        </div>

                        <p
                            v-if="status === 'inactive'"
                            class="mt-3 rounded-md border border-dashed px-3 py-2 text-xs text-muted-foreground"
                        >
                            Perangkat ditarik: IP router & SN modem hanya
                            tercatat sebagai riwayat dan bisa dipakai client
                            lain.
                        </p>
                        <p
                            v-else-if="wasInactive"
                            class="mt-3 rounded-md border border-dashed px-3 py-2 text-xs text-muted-foreground"
                        >
                            Client diaktifkan kembali. IP router & SN modem lama
                            dipakai lagi; kalau sudah dipakai client lain, isi
                            yang baru.
                        </p>
                    </div>

                    <div
                        class="border-t border-sidebar-border/70 pt-4 dark:border-sidebar-border"
                    >
                        <h3
                            class="mb-3 flex items-center gap-2 text-sm font-medium"
                        >
                            <MapPin class="size-4 text-muted-foreground" />
                            Alamat & Lokasi
                        </h3>

                        <div class="grid gap-2">
                            <Label for="address">Alamat Lengkap</Label>
                            <textarea
                                id="address"
                                name="address"
                                v-model="address"
                                rows="2"
                                placeholder="Nama jalan, RT/RW, patokan, dsb."
                                class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                            ></textarea>
                            <InputError :message="errors.address" />
                        </div>

                        <RegionSelect
                            class="mt-4"
                            v-model:province="province"
                            v-model:city="city"
                            v-model:district="district"
                            v-model:village="village"
                            :errors="errors"
                        />

                        <LocationField
                            class="mt-4"
                            v-model:latitude="coords.latitude"
                            v-model:longitude="coords.longitude"
                            :errors="errors"
                        />
                    </div>

                    <ClientPhotosField
                        v-model:files="newPhotos"
                        class="border-t border-sidebar-border/70 pt-4 dark:border-sidebar-border"
                        :existing-photos="existingPhotos"
                        :deleting-photo-id="deletingPhotoId"
                        :loading="photosLoading"
                        :errors="errors"
                        @delete-existing="deleteExistingPhoto"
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

        <Dialog v-model:open="isImportOpen">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                <Form
                    v-bind="ClientImportController.store.form()"
                    class="flex flex-col gap-4"
                    reset-on-success
                    @success="isImportOpen = false"
                    v-slot="{ errors, processing }"
                >
                    <DialogHeader>
                        <DialogTitle>Import Client dari CSV</DialogTitle>
                    </DialogHeader>

                    <div
                        class="flex flex-col gap-2 rounded-md border p-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p class="text-muted-foreground">
                            Unduh file contoh, isi satu client per baris, lalu
                            upload kembali. Kolom bertanda * wajib diisi.
                        </p>
                        <Button as-child variant="outline" size="sm">
                            <a :href="ClientImportController.template.url()">
                                <Download class="size-4" />
                                Download Contoh CSV
                            </a>
                        </Button>
                    </div>

                    <div class="overflow-x-auto rounded-md border">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-muted/50">
                                <tr>
                                    <th class="px-3 py-2 font-medium">
                                        Header kolom
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Keterangan
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="column in importColumns"
                                    :key="column.key"
                                    class="border-t"
                                >
                                    <td class="px-3 py-1.5 font-mono">
                                        {{ column.header }}
                                    </td>
                                    <td
                                        class="px-3 py-1.5 text-muted-foreground"
                                    >
                                        {{ column.description }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="text-xs text-muted-foreground">
                        Pemisah koma (,) atau titik koma (;) sama-sama diterima.
                        Jika ada satu baris yang salah, tidak ada client yang
                        disimpan. Perbaiki barisnya lalu upload ulang.
                    </p>

                    <div class="grid gap-2">
                        <Label for="import-file">File CSV</Label>
                        <Input
                            id="import-file"
                            name="file"
                            type="file"
                            accept=".csv,text/csv"
                        />
                        <InputError :message="errors.file" />
                    </div>

                    <div
                        v-if="importRowErrors(errors).length > 0"
                        class="max-h-48 overflow-y-auto rounded-md border border-destructive/50 bg-destructive/5 p-3 text-sm text-destructive"
                    >
                        <p class="mb-1 font-medium">
                            {{ importRowErrors(errors).length }} baris perlu
                            diperbaiki:
                        </p>
                        <ul class="list-disc space-y-0.5 pl-5">
                            <li
                                v-for="message in importRowErrors(errors)"
                                :key="message"
                            >
                                {{ message }}
                            </li>
                        </ul>
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Batal</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Import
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
