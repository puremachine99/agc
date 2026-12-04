<script setup lang="ts">
import { Form, Head, router, useHttp } from '@inertiajs/vue3';
import {
    Camera,
    Eye,
    Images,
    MapPin,
    Pencil,
    Plus,
    UserRound,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import SalesClientController from '@/actions/App/Http/Controllers/SalesClientController';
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
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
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
import { index } from '@/routes/sales/clients';
import { destroy as destroyPhoto } from '@/routes/sales/clients/photos';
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
};

type Invoice = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
    due_date: string;
    paid_at: string | null;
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

type Client = {
    id: number;
    sales_id: number;
    package_id: number;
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
    photos: { id: number; foto_link: string }[];
    status: ClientStatus;
    billing_due_day: number;
    joined_at: string;
    sales: { id: number; name: string } | null;
    package: {
        id: number;
        name: string;
        speed_mbps: number | null;
        price: number;
    } | null;
    odp: OdpRef | null;
    /** Billing day and the first bill, computed on the server. */
    billing_schedule: BillingSchedule | null;
    /** With a period filter: that month's invoice, if the client has one. */
    invoices?: {
        id: number;
        amount: number;
        status: InvoiceStatus;
        due_date: string;
        paid_at: string | null;
    }[];
};

type BillingSchedule = {
    /** Day of the month the bill falls due. */
    due_day: number;
    /** "YYYY-MM" of the first bill. */
    period: string;
    due_date: string;
    /** Days between installation and that first due date. */
    days_after_join: number;
};

/** Payment state of a client for the chosen period. */
type PaymentFilter = 'paid' | 'unpaid' | 'unbilled';

/** What the detail dialog loads on demand, besides the row itself. */
type ClientHistory = { invoices: Invoice[] };

type Option = { id: number; name: string };

const props = defineProps<{
    clients: Paginated<Client>;
    filters: {
        search: string | null;
        status: ClientStatus | null;
        /** Billing period "YYYY-MM"; set automatically with a payment filter. */
        period: string | null;
        payment: PaymentFilter | null;
        /** Join month "YYYY-MM". */
        joined: string | null;
        sort: string;
        direction: SortDirection;
        per_page: number;
    };
    stats: { total: number; active: number; inactive: number };
    /** Months the sales' clients were billed for, newest first. */
    periodOptions: string[];
    /** Months the sales' clients were installed in, newest first. */
    joinedOptions: string[];
    packageOptions: (Option & { speed_mbps: number | null; price: number })[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Client Saya', href: index() }],
    },
});

const viewMode = useViewMode('sales-clients');

const table = useServerTable({
    url: index().url,
    filters: props.filters,
    page: props.clients.current_page,
    defaults: { sort: 'name', direction: 'asc', per_page: 25 },
    only: ['clients', 'filters', 'stats'],
});

const statusFilter = computed({
    get: () => table.query.status ?? 'all',
    set: (value: string) =>
        table.update({
            status: value === 'all' ? null : (value as ClientStatus),
        }),
});

const ALL = 'all';

const periodFilter = computed({
    get: () => table.query.period ?? ALL,
    set: (value: string) =>
        table.update({
            period: value === ALL ? null : value,
            // A payment state only means something for one month.
            payment: value === ALL ? null : table.query.payment,
        }),
});

const paymentFilter = computed({
    get: () => table.query.payment ?? ALL,
    set: (value: string) =>
        table.update({
            payment: value === ALL ? null : (value as PaymentFilter),
            // Pick a month too, so the filter is visible: this month by default.
            period:
                value !== ALL && !table.query.period
                    ? currentPeriod()
                    : table.query.period,
        }),
});

/** Just the day each month's bill falls due, e.g. "20". */
function dueDayLabel(client: Client): string {
    return client.billing_schedule
        ? String(client.billing_schedule.due_day)
        : '-';
}

/** The first bill and why it falls there, as the evidence for a question. */
function firstBillLabel(client: Client): string | null {
    const schedule = client.billing_schedule;

    if (!schedule) {
        return null;
    }

    return `Pertama ${shortPeriod(schedule.period)} · ${schedule.days_after_join} hr`;
}

/** "2026-01" → "01/2026". */
function shortPeriod(period: string): string {
    const [year, month] = period.split('-');

    return `${month}/${year}`;
}

/** The longer wording, for the detail popup. */
function firstBillText(client: Client): string | null {
    const schedule = client.billing_schedule;

    return schedule ? `Tagihan pertama ${periodLabel(schedule.period)}` : null;
}

function firstBillReason(client: Client): string | null {
    const schedule = client.billing_schedule;

    if (!schedule) {
        return null;
    }

    const joined = formatDateId(client.joined_at);
    const due = formatDateId(schedule.due_date);

    return `Dipasang ${joined}. Bayar di akhir: tagihan pertama jatuh tempo ${due}, sebulan setelah pasang.`;
}

function currentPeriod(): string {
    const now = new Date();

    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
}

const paymentLabel: Record<PaymentFilter, string> = {
    paid: 'Sudah bayar',
    unpaid: 'Belum bayar',
    unbilled: 'Belum ditagih',
};

function periodLabel(period: string): string {
    const [year, month] = period.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', {
        month: 'long',
        year: 'numeric',
    }).format(new Date(year, month - 1, 1));
}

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

const hasActiveFilters = computed(
    () =>
        table.query.status !== null ||
        table.query.period !== null ||
        table.query.payment !== null ||
        table.query.joined !== null,
);

function resetFilters() {
    table.update({ status: null, period: null, payment: null, joined: null });
}

/** The chosen period's invoice of a row, when a period is picked. */
function periodInvoice(client: Client) {
    return client.invoices?.[0] ?? null;
}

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

function odpPath(odp: OdpRef | null): string {
    if (!odp) {
        return 'Belum terhubung ke ODP';
    }

    return `${odp.odc.olt.name} → ${odp.odc.name} → ${odp.name}`;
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
const columns = computed(() => [
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'package', label: 'Paket', sortable: true },
    { key: 'phone', label: 'No. HP' },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'billing', label: 'Penagihan' },
    ...(props.filters.period
        ? [
              {
                  key: 'bill',
                  label: `Tagihan ${periodLabel(props.filters.period)}`,
              },
          ]
        : []),
    { key: 'joined_at', label: 'Tgl. Pasang', sortable: true },
]);

const noHistory: ClientHistory = { invoices: [] };

const detailRow = ref<Client | null>(null);
const detailHistory = ref<ClientHistory>(noHistory);
const detailLoading = ref(false);
const isDetailOpen = ref(false);
const http = useHttp();

/** The row plus its payment history, which loads in after the dialog opens. */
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
            SalesClientController.show(client.id),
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
const packageId = ref('');
const joinedAt = ref('');
const address = ref('');
const village = ref('');
const district = ref(DEFAULT_DISTRICT);
const city = ref(DEFAULT_CITY);
const province = ref(DEFAULT_PROVINCE);
const coords = ref<{ latitude: number | null; longitude: number | null }>({
    latitude: DEFAULT_CLIENT_MAP_CENTER[0],
    longitude: DEFAULT_CLIENT_MAP_CENTER[1],
});
const existingPhotos = ref<{ id: number; foto_link: string }[]>([]);

const formAction = computed(() =>
    editing.value
        ? SalesClientController.update.form(editing.value.id)
        : SalesClientController.store.form(),
);

function toDateInput(date: string): string {
    return date.slice(0, 10);
}

type CapturedPhoto = { file: File; previewUrl: string };

const capturedPhotos = ref<CapturedPhoto[]>([]);
const cameraInput = ref<HTMLInputElement | null>(null);
const galleryInput = ref<HTMLInputElement | null>(null);

function revokeCapturedPreviews() {
    capturedPhotos.value.forEach((photo) =>
        URL.revokeObjectURL(photo.previewUrl),
    );
}

function resetCapturedPhotos() {
    revokeCapturedPreviews();
    capturedPhotos.value = [];
}

function addCapturedFiles(fileList: FileList | null) {
    if (!fileList) {
        return;
    }

    for (const file of fileList) {
        capturedPhotos.value.push({
            file,
            previewUrl: URL.createObjectURL(file),
        });
    }
}

function onCameraChange(event: Event) {
    addCapturedFiles((event.target as HTMLInputElement).files);
    (event.target as HTMLInputElement).value = '';
}

function onGalleryChange(event: Event) {
    addCapturedFiles((event.target as HTMLInputElement).files);
    (event.target as HTMLInputElement).value = '';
}

function removeCapturedPhoto(index: number) {
    URL.revokeObjectURL(capturedPhotos.value[index].previewUrl);
    capturedPhotos.value.splice(index, 1);
}

/** Max new photos per save, mirrors the `fotos` rule in the form requests. */
const MAX_NEW_PHOTOS = 10;

const packageSelectOptions = computed(() =>
    props.packageOptions.map((option) => ({
        value: String(option.id),
        label: `${packageLabel(option)} — ${formatRupiah(option.price)}/bln`,
    })),
);

function photoErrors(errors: Record<string, string>): Record<string, string> {
    return Object.fromEntries(
        Object.entries(errors).filter(([key]) => key.startsWith('fotos.')),
    );
}

function withCapturedPhotos(data: Record<string, unknown>) {
    return { ...data, fotos: capturedPhotos.value.map((photo) => photo.file) };
}

const deletingPhotoId = ref<number | null>(null);

async function deleteExistingPhoto(photoId: number) {
    if (
        !editing.value ||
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
        destroyPhoto.url({ client: editing.value.id, photo: photoId }),
        {
            preserveScroll: true,
            onSuccess: () => {
                existingPhotos.value = existingPhotos.value.filter(
                    (p) => p.id !== photoId,
                );
            },
            onFinish: () => {
                deletingPhotoId.value = null;
            },
        },
    );
}

onBeforeUnmount(revokeCapturedPreviews);

function openCreate() {
    editing.value = null;
    name.value = '';
    phone.value = '';
    packageId.value = props.packageOptions[0]
        ? String(props.packageOptions[0].id)
        : '';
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
    existingPhotos.value = [];
    resetCapturedPhotos();
    isFormOpen.value = true;
}

function openEdit(client: Client) {
    editing.value = client;
    name.value = client.name;
    phone.value = client.phone ?? '';
    packageId.value = String(client.package_id);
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
    existingPhotos.value = client.photos;
    resetCapturedPhotos();
    isFormOpen.value = true;
}

const { can } = usePermissions();
</script>

<template>
    <Head title="Client Saya" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Client Saya</h1>
                <p class="text-sm text-muted-foreground">
                    Client yang Anda daftarkan. Client baru berstatus
                    <strong>Menunggu Pasang</strong> dan belum ditagih sampai
                    teknisi selesai memasang.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button
                    v-if="can('my_clients.create')"
                    :disabled="packageOptions.length === 0"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    Tambah Client
                </Button>
            </div>
        </div>

        <p
            v-if="packageOptions.length === 0"
            class="text-sm text-muted-foreground"
        >
            Belum ada paket aktif — hubungi admin untuk menambahkan paket
            terlebih dahulu.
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
                    <SelectItem value="all">Semua Status</SelectItem>
                    <SelectItem
                        v-for="(label, value) in statusLabel"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="periodFilter">
                <SelectTrigger class="w-56" aria-label="Tagihan bulan">
                    <SelectValue placeholder="Tagihan bulan" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">Semua tagihan bulan</SelectItem>
                    <SelectItem
                        v-for="option in periodOptions"
                        :key="option"
                        :value="option"
                    >
                        Tagihan {{ periodLabel(option) }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="paymentFilter">
                <SelectTrigger class="w-44" aria-label="Status bayar">
                    <SelectValue placeholder="Status bayar" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">Semua status bayar</SelectItem>
                    <SelectItem
                        v-for="(label, value) in paymentLabel"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="joinedFilter">
                <SelectTrigger class="w-48" aria-label="Bulan pasang">
                    <SelectValue placeholder="Bulan pasang" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua bulan pasang</SelectItem>
                    <SelectItem
                        v-for="month in joinedOptions"
                        :key="month"
                        :value="month"
                    >
                        Pasang {{ joinedLabel(month) }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Button
                v-if="hasActiveFilters"
                variant="ghost"
                size="sm"
                @click="resetFilters"
            >
                <X class="size-4" />
                Reset Filter
            </Button>
        </div>

        <p
            v-if="filters.period"
            class="-mt-2 rounded-md border border-sidebar-border/70 bg-muted/40 px-3 py-2 text-xs text-muted-foreground dark:border-sidebar-border"
        >
            Menampilkan client yang sudah terpasang sampai akhir
            <strong class="text-foreground">{{
                periodLabel(filters.period)
            }}</strong>
            beserta tagihan bulan itu. Client baru ditagih mulai bulan
            berikutnya, jatuh tempo di tanggal pasangnya, jadi client yang
            pasang di bulan ini tercatat <em>belum ditagih</em>. Untuk melihat
            client berdasarkan tanggal pasang, pakai filter
            <strong class="text-foreground">Bulan pasang</strong>.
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
            search-placeholder="Cari nama, HP, alamat..."
            @query="table.update"
        >
            <template #cell-package="{ row }">
                {{ row.package ? packageSummary(row.package) : '-' }}
            </template>
            <template #cell-phone="{ row }">
                {{ row.phone ?? '-' }}
            </template>
            <template #cell-status="{ row }">
                <Badge :variant="statusVariant[row.status]">
                    {{ statusLabel[row.status] }}
                </Badge>
            </template>
            <template #cell-billing="{ row }">
                <span class="font-medium">{{ dueDayLabel(row) }}</span>
                <span
                    v-if="firstBillLabel(row)"
                    class="block text-xs text-muted-foreground"
                    :title="firstBillReason(row) ?? undefined"
                >
                    {{ firstBillLabel(row) }}
                </span>
            </template>
            <template #cell-bill="{ row }">
                <Badge
                    v-if="periodInvoice(row)"
                    :variant="invoiceStatusVariant[periodInvoice(row)!.status]"
                >
                    {{ invoiceStatusLabel[periodInvoice(row)!.status] }}
                </Badge>
                <span v-else class="text-xs text-muted-foreground">
                    {{
                        row.joined_at?.slice(0, 7) === filters.period
                            ? 'Baru pasang, ditagih bulan depan'
                            : 'Belum ditagih'
                    }}
                </span>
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
                    <Button
                        v-if="can('my_clients.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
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
            search-placeholder="Cari nama, HP, alamat..."
            @query="table.update"
        >
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ fullAddress(item) }}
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
                        HP: {{ item.phone ?? '-' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Terpasang: {{ formatDateId(item.joined_at) }}
                        <template v-if="item.billing_schedule">
                            · Tgl tagih {{ dueDayLabel(item) }} ·
                            {{ firstBillLabel(item) }}
                        </template>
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
                            v-if="can('my_clients.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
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

                    <dt class="text-muted-foreground">Paket</dt>
                    <dd class="col-span-2">
                        {{
                            detailClient.package
                                ? `${packageSummary(detailClient.package)}/bln`
                                : '-'
                        }}
                    </dd>

                    <dt class="text-muted-foreground">Jalur PON</dt>
                    <dd class="col-span-2">{{ odpPath(detailClient.odp) }}</dd>

                    <dt class="text-muted-foreground">Tgl. Pasang</dt>
                    <dd class="col-span-2">
                        {{ formatDateId(detailClient.joined_at) }}
                    </dd>

                    <dt class="text-muted-foreground">Tgl. Penagihan</dt>
                    <dd class="col-span-2">
                        <span class="font-medium"
                            >Tiap tanggal {{ dueDayLabel(detailClient) }}</span
                        >
                        <span
                            v-if="firstBillText(detailClient)"
                            class="block text-xs text-muted-foreground"
                        >
                            {{ firstBillText(detailClient) }}
                        </span>
                        <span
                            v-if="firstBillReason(detailClient)"
                            class="mt-1 block rounded-md bg-muted/50 px-2 py-1.5 text-xs text-muted-foreground"
                        >
                            {{ firstBillReason(detailClient) }}
                        </span>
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
                    Memuat riwayat pembayaran...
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
                                            </div>
                                        </template>
                                        <span v-else>-</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isFormOpen">
            <DialogContent
                class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl"
            >
                <Form
                    v-bind="formAction"
                    :transform="withCapturedPhotos"
                    @success="
                        isFormOpen = false;
                        resetCapturedPhotos();
                    "
                    v-slot="{ errors, processing }"
                    class="flex min-h-0 flex-1 flex-col"
                >
                    <DialogHeader class="border-b px-6 pt-6 pb-4">
                        <DialogTitle>
                            {{ editing ? 'Edit Client' : 'Tambah Client' }}
                        </DialogTitle>
                        <DialogDescription>
                            {{
                                editing
                                    ? 'Perbarui data pelanggan, alamat, dan foto rumah.'
                                    : 'Isi data calon pelanggan. Client baru menunggu jadwal pemasangan.'
                            }}
                        </DialogDescription>
                    </DialogHeader>

                    <div class="flex-1 space-y-6 overflow-y-auto px-6 py-5">
                        <section class="space-y-4">
                            <h3
                                class="flex items-center gap-2 text-sm font-semibold"
                            >
                                <UserRound
                                    class="size-4 text-muted-foreground"
                                />
                                Informasi Pelanggan
                            </h3>

                            <div class="grid gap-2">
                                <Label for="name">Nama</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    v-model="name"
                                    placeholder="Nama lengkap pelanggan"
                                    required
                                />
                                <InputError :message="errors.name" />
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="phone">No. HP</Label>
                                    <Input
                                        id="phone"
                                        name="phone"
                                        type="tel"
                                        inputmode="tel"
                                        placeholder="08xxxxxxxxxx"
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

                            <div class="grid gap-2">
                                <Label>Paket</Label>
                                <SearchableSelect
                                    v-model="packageId"
                                    :options="packageSelectOptions"
                                    placeholder="Pilih paket"
                                    search-placeholder="Cari paket…"
                                />
                                <input
                                    type="hidden"
                                    name="package_id"
                                    :value="packageId"
                                />
                                <InputError :message="errors.package_id" />
                            </div>
                        </section>

                        <section class="space-y-4 border-t pt-6">
                            <h3
                                class="flex items-center gap-2 text-sm font-semibold"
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
                                    class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                                ></textarea>
                                <InputError :message="errors.address" />
                            </div>

                            <RegionSelect
                                v-model:province="province"
                                v-model:city="city"
                                v-model:district="district"
                                v-model:village="village"
                                :errors="errors"
                            />

                            <LocationField
                                v-model:latitude="coords.latitude"
                                v-model:longitude="coords.longitude"
                                :errors="errors"
                            />
                        </section>

                        <section class="space-y-4 border-t pt-6">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <h3
                                    class="flex items-center gap-2 text-sm font-semibold"
                                >
                                    <Camera
                                        class="size-4 text-muted-foreground"
                                    />
                                    Foto Rumah
                                </h3>
                                <span class="text-xs text-muted-foreground">
                                    {{ capturedPhotos.length }}/{{
                                        MAX_NEW_PHOTOS
                                    }}
                                    foto baru · maks. 5 MB/foto
                                </span>
                            </div>

                            <div
                                v-if="
                                    existingPhotos.length > 0 ||
                                    capturedPhotos.length > 0
                                "
                                class="grid grid-cols-3 gap-2 sm:grid-cols-4"
                            >
                                <div
                                    v-for="photo in existingPhotos"
                                    :key="photo.id"
                                    class="relative aspect-square overflow-hidden rounded-md border"
                                >
                                    <img
                                        :src="photo.foto_link"
                                        alt="Foto client"
                                        class="size-full object-cover"
                                    />
                                    <button
                                        type="button"
                                        class="absolute top-1 right-1 rounded-full bg-black/60 p-1 text-white hover:bg-black/80 disabled:opacity-50"
                                        aria-label="Hapus foto"
                                        :disabled="deletingPhotoId === photo.id"
                                        @click="deleteExistingPhoto(photo.id)"
                                    >
                                        <Spinner
                                            v-if="deletingPhotoId === photo.id"
                                            class="size-3"
                                        />
                                        <X v-else class="size-3" />
                                    </button>
                                </div>
                                <div
                                    v-for="(
                                        photo, photoIndex
                                    ) in capturedPhotos"
                                    :key="photo.previewUrl"
                                    class="relative aspect-square overflow-hidden rounded-md border-2 border-primary/60"
                                >
                                    <img
                                        :src="photo.previewUrl"
                                        alt="Foto baru"
                                        class="size-full object-cover"
                                    />
                                    <span
                                        class="absolute bottom-1 left-1 rounded bg-primary px-1.5 py-0.5 text-[10px] font-medium text-primary-foreground"
                                    >
                                        Baru
                                    </span>
                                    <button
                                        type="button"
                                        class="absolute top-1 right-1 rounded-full bg-black/60 p-1 text-white hover:bg-black/80"
                                        aria-label="Batalkan foto"
                                        @click="removeCapturedPhoto(photoIndex)"
                                    >
                                        <X class="size-3" />
                                    </button>
                                </div>
                            </div>

                            <div
                                class="flex flex-col items-center gap-3 rounded-md border border-dashed px-4 py-5 text-center"
                            >
                                <p class="text-sm text-muted-foreground">
                                    Foto bagian depan rumah agar teknisi mudah
                                    menemukan lokasi.
                                </p>
                                <div
                                    class="grid w-full grid-cols-2 gap-2 sm:w-auto"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        :disabled="
                                            capturedPhotos.length >=
                                            MAX_NEW_PHOTOS
                                        "
                                        @click="cameraInput?.click()"
                                    >
                                        <Camera class="size-4" />
                                        Ambil Foto
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        :disabled="
                                            capturedPhotos.length >=
                                            MAX_NEW_PHOTOS
                                        "
                                        @click="galleryInput?.click()"
                                    >
                                        <Images class="size-4" />
                                        Dari Galeri
                                    </Button>
                                </div>
                            </div>
                            <input
                                ref="cameraInput"
                                type="file"
                                accept="image/*"
                                capture="environment"
                                class="hidden"
                                @change="onCameraChange"
                            />
                            <input
                                ref="galleryInput"
                                type="file"
                                accept="image/*"
                                multiple
                                class="hidden"
                                @change="onGalleryChange"
                            />
                            <InputError :message="errors.fotos" />
                            <InputError
                                v-for="(message, key) in photoErrors(errors)"
                                :key="key"
                                :message="message"
                            />
                        </section>
                    </div>

                    <DialogFooter class="border-t bg-muted/30 px-6 py-4">
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Batal</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            {{ editing ? 'Simpan Perubahan' : 'Simpan Client' }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
