<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';
import { client as commissionClientDetail } from '@/routes/sales/commissions';
import { client as searchClientDetail } from '@/routes/search';

type ClientStatus =
    'pending_installation' | 'active' | 'inactive' | 'suspended';
type InvoiceStatus = 'unpaid' | 'pending' | 'paid' | 'failed';
type PaymentMethod = 'midtrans' | 'cash' | 'transfer';
type WorkOrderStatus = 'pending' | 'in_progress' | 'completed' | 'cancelled';
type ComplaintStatus = 'open' | 'in_progress' | 'closed';

type Named = { id: number; name: string };

type ClientDetail = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    village: string | null;
    district: string | null;
    city: string | null;
    province: string | null;
    latitude: number | null;
    longitude: number | null;
    router_ip: string | null;
    modem_sn: string | null;
    status: ClientStatus;
    billing_due_day: number | null;
    joined_at: string | null;
    created_at: string;
    sales:
        (Named & { phone: string | null; parent_sales: Named | null }) | null;
    package: (Named & { price: number }) | null;
    collector_list: (Named & { collector: Named | null }) | null;
    odp: { id: number; code: string | null; name: string | null } | null;
    odp_port: {
        port_number: number | null;
        label: string | null;
        final_power_db: number | null;
    } | null;
    photos: { id: number; foto_link: string }[];
    invoices: {
        id: number;
        period_month: number;
        period_year: number;
        amount: number;
        status: InvoiceStatus;
        due_date: string | null;
        paid_at: string | null;
        payments: {
            id: number;
            method: PaymentMethod;
            amount: number;
            reference: string | null;
            is_history: boolean;
            paid_at: string;
            collector: Named | null;
        }[];
    }[];
    commissions: {
        id: number;
        invoice_id: number | null;
        type: 'first_join' | 'monthly';
        amount: number;
        status: 'pending' | 'paid';
        is_history: boolean;
        paid_at: string | null;
        created_at: string;
        sales: Named;
    }[];
    package_changes: {
        id: number;
        old_package: Named | null;
        old_price: number | null;
        new_package: Named | null;
        new_price: number;
        effective_month: number;
        effective_year: number;
        changed_by: Named | null;
    }[];
    work_orders: {
        id: number;
        type: string;
        status: WorkOrderStatus;
        scheduled_at: string | null;
        completed_at: string | null;
        notes: string | null;
        teknisi: Named | null;
    }[];
    complaints: {
        id: number;
        subject: string;
        status: ComplaintStatus;
        created_at: string;
    }[];
};

const open = defineModel<boolean>('open', { required: true });

const props = withDefaults(
    defineProps<{
        /** The client to show; its details are fetched when the popup opens. */
        clientId: number | null;
        /**
         * Where the details come from: the commission list (scoped to the
         * viewer's team) or the global search (everyone with Data Client).
         */
        source?: 'commissions' | 'search';
    }>(),
    { source: 'commissions' },
);

const http = useHttp();
const detail = ref<ClientDetail | null>(null);
const loadError = ref<string | null>(null);

async function load(id: number) {
    detail.value = null;
    loadError.value = null;

    try {
        const response = (await http.submit(
            props.source === 'search'
                ? searchClientDetail(id)
                : commissionClientDetail(id),
        )) as {
            client: ClientDetail;
        };

        // Ignore a slow answer for a client the user already moved away from.
        if (props.clientId === id) {
            detail.value = response.client;
        }
    } catch {
        loadError.value = 'Gagal memuat detail client.';
    }
}

watch(
    () => [open.value, props.clientId] as const,
    ([isOpen, id]) => {
        if (isOpen && id !== null && detail.value?.id !== id) {
            load(id);
        }
    },
    { immediate: true },
);

const clientStatusLabel: Record<ClientStatus, string> = {
    pending_installation: 'Menunggu Pasang',
    active: 'Aktif',
    inactive: 'Nonaktif',
    suspended: 'Suspend',
};

const clientStatusVariant: Record<
    ClientStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    pending_installation: 'outline',
    active: 'default',
    inactive: 'secondary',
    suspended: 'destructive',
};

const invoiceStatusLabel: Record<InvoiceStatus, string> = {
    unpaid: 'Belum Bayar',
    pending: 'Menunggu',
    paid: 'Lunas',
    failed: 'Gagal',
};

const invoiceStatusVariant: Record<
    InvoiceStatus,
    'default' | 'secondary' | 'destructive'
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

const workOrderTypeLabel: Record<string, string> = {
    maintenance: 'Maintenance',
    psb: 'PSB',
    jaringan: 'Pembukaan Jaringan',
};

const workOrderStatusLabel: Record<WorkOrderStatus, string> = {
    pending: 'Menunggu',
    in_progress: 'Dikerjakan',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
};

const complaintStatusLabel: Record<ComplaintStatus, string> = {
    open: 'Baru',
    in_progress: 'Diproses',
    closed: 'Selesai',
};

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}

function orDash(value: string | number | null | undefined): string {
    return value === null || value === undefined || value === ''
        ? '-'
        : String(value);
}

const fullAddress = computed(() => {
    const client = detail.value;

    if (!client) {
        return '-';
    }

    return (
        [
            client.address,
            client.village,
            client.district,
            client.city,
            client.province,
        ]
            .filter(Boolean)
            .join(', ') || '-'
    );
});

const mapUrl = computed(() => {
    const client = detail.value;

    return client?.latitude && client?.longitude
        ? `https://www.google.com/maps?q=${client.latitude},${client.longitude}`
        : null;
});

const whatsappUrl = computed(() => {
    const phone = detail.value?.phone?.replace(/\D/g, '');

    if (!phone) {
        return null;
    }

    return `https://wa.me/${phone.startsWith('0') ? `62${phone.slice(1)}` : phone}`;
});

const odpLabel = computed(() => {
    const client = detail.value;

    if (!client?.odp) {
        return '-';
    }

    const name = client.odp.code ?? client.odp.name ?? `#${client.odp.id}`;
    const port = client.odp_port?.port_number;

    return port ? `${name} · Port ${port}` : name;
});

const summary = computed(() => {
    const client = detail.value;

    if (!client) {
        return null;
    }

    const paid = client.invoices.filter((invoice) => invoice.status === 'paid');
    const unpaid = client.invoices.filter(
        (invoice) => invoice.status !== 'paid',
    );
    const firstPaid = [...paid]
        .filter((invoice) => invoice.paid_at)
        .sort(
            (a, b) =>
                new Date(a.paid_at!).getTime() - new Date(b.paid_at!).getTime(),
        )[0];

    return {
        paidCount: paid.length,
        paidTotal: paid.reduce((sum, invoice) => sum + invoice.amount, 0),
        unpaidCount: unpaid.length,
        unpaidTotal: unpaid.reduce((sum, invoice) => sum + invoice.amount, 0),
        firstPaid: firstPaid
            ? formatPeriod(firstPaid.period_month, firstPaid.period_year)
            : '-',
        commissionPaid: client.commissions
            .filter((commission) => commission.status === 'paid')
            .reduce((sum, commission) => sum + commission.amount, 0),
        commissionPending: client.commissions
            .filter((commission) => commission.status === 'pending')
            .reduce((sum, commission) => sum + commission.amount, 0),
    };
});

/** Which billing period each commission came from, for the commission table. */
const periodByInvoiceId = computed(
    () =>
        new Map(
            (detail.value?.invoices ?? []).map((invoice) => [
                invoice.id,
                formatPeriod(invoice.period_month, invoice.period_year),
            ]),
        ),
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle class="flex flex-wrap items-center gap-2">
                    <span>{{ detail?.name ?? 'Detail Client' }}</span>
                    <span
                        v-if="clientId !== null"
                        class="text-sm font-normal text-muted-foreground"
                    >
                        ({{ clientId }})
                    </span>
                    <Badge
                        v-if="detail"
                        :variant="clientStatusVariant[detail.status]"
                    >
                        {{ clientStatusLabel[detail.status] }}
                    </Badge>
                </DialogTitle>
                <DialogDescription>
                    Seluruh informasi client: profil, layanan, tagihan,
                    pembayaran dan komisi.
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="loadError"
                class="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
            >
                {{ loadError }}
            </p>

            <div v-else-if="!detail" class="flex flex-col gap-3">
                <Skeleton class="h-5 w-1/2" />
                <Skeleton class="h-5 w-3/4" />
                <Skeleton class="h-5 w-2/3" />
                <Skeleton class="h-24 w-full" />
                <Skeleton class="h-32 w-full" />
            </div>

            <div v-else class="flex flex-col gap-5 text-sm">
                <div
                    v-if="summary"
                    class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                >
                    <div class="rounded-md bg-muted/40 px-3 py-2">
                        <p class="text-xs text-muted-foreground">
                            Tagihan lunas
                        </p>
                        <p class="font-medium">
                            {{ summary.paidCount }} bln ·
                            {{ formatRupiah(summary.paidTotal) }}
                        </p>
                    </div>
                    <div class="rounded-md bg-muted/40 px-3 py-2">
                        <p class="text-xs text-muted-foreground">Tunggakan</p>
                        <p
                            class="font-medium"
                            :class="
                                summary.unpaidCount > 0
                                    ? 'text-destructive'
                                    : ''
                            "
                        >
                            {{ summary.unpaidCount }} bln ·
                            {{ formatRupiah(summary.unpaidTotal) }}
                        </p>
                    </div>
                    <div class="rounded-md bg-muted/40 px-3 py-2">
                        <p class="text-xs text-muted-foreground">
                            Komisi lunas
                        </p>
                        <p class="font-medium">
                            {{ formatRupiah(summary.commissionPaid) }}
                        </p>
                    </div>
                    <div class="rounded-md bg-muted/40 px-3 py-2">
                        <p class="text-xs text-muted-foreground">
                            Komisi pending
                        </p>
                        <p class="font-medium">
                            {{ formatRupiah(summary.commissionPending) }}
                        </p>
                    </div>
                </div>

                <section class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <h3 class="mb-2 font-medium">Profil</h3>
                        <dl class="grid grid-cols-3 gap-x-3 gap-y-2">
                            <dt class="text-muted-foreground">No. HP</dt>
                            <dd class="col-span-2">
                                {{ orDash(detail.phone) }}
                                <a
                                    v-if="whatsappUrl"
                                    :href="whatsappUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="ml-1 text-xs text-green-600 hover:underline"
                                >
                                    WA
                                </a>
                            </dd>

                            <dt class="text-muted-foreground">Email</dt>
                            <dd class="col-span-2 break-all">
                                {{ orDash(detail.email) }}
                            </dd>

                            <dt class="text-muted-foreground">Alamat</dt>
                            <dd class="col-span-2">
                                {{ fullAddress }}
                                <a
                                    v-if="mapUrl"
                                    :href="mapUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="ml-1 inline-flex items-center gap-0.5 text-primary hover:underline"
                                >
                                    Lihat peta
                                    <ExternalLink class="size-3" />
                                </a>
                            </dd>

                            <dt class="text-muted-foreground">Koordinat</dt>
                            <dd class="col-span-2">
                                {{
                                    detail.latitude && detail.longitude
                                        ? `${detail.latitude}, ${detail.longitude}`
                                        : '-'
                                }}
                            </dd>

                            <dt class="text-muted-foreground">Tgl. Pasang</dt>
                            <dd class="col-span-2">
                                {{
                                    detail.joined_at
                                        ? formatDate(detail.joined_at)
                                        : '-'
                                }}
                            </dd>

                            <dt class="text-muted-foreground">Jatuh tempo</dt>
                            <dd class="col-span-2">
                                {{
                                    detail.billing_due_day
                                        ? `Tiap tanggal ${detail.billing_due_day}`
                                        : '-'
                                }}
                            </dd>

                            <dt class="text-muted-foreground">Bayar pertama</dt>
                            <dd class="col-span-2">
                                {{ summary?.firstPaid ?? '-' }}
                            </dd>

                            <dt class="text-muted-foreground">Didaftarkan</dt>
                            <dd class="col-span-2">
                                {{ formatDateTime(detail.created_at) }}
                            </dd>
                        </dl>
                    </div>

                    <div>
                        <h3 class="mb-2 font-medium">Layanan</h3>
                        <dl class="grid grid-cols-3 gap-x-3 gap-y-2">
                            <dt class="text-muted-foreground">Paket</dt>
                            <dd class="col-span-2">
                                {{ detail.package?.name ?? '-' }}
                                <span
                                    v-if="detail.package"
                                    class="text-muted-foreground"
                                >
                                    ({{
                                        formatRupiah(detail.package.price)
                                    }}/bln)
                                </span>
                            </dd>

                            <dt class="text-muted-foreground">Sales</dt>
                            <dd class="col-span-2">
                                {{ detail.sales?.name ?? '-' }}
                                <span
                                    v-if="detail.sales?.phone"
                                    class="text-muted-foreground"
                                >
                                    ({{ detail.sales.phone }})
                                </span>
                            </dd>

                            <dt class="text-muted-foreground">Kepala sales</dt>
                            <dd class="col-span-2">
                                {{ detail.sales?.parent_sales?.name ?? '-' }}
                            </dd>

                            <dt class="text-muted-foreground">Kolektor</dt>
                            <dd class="col-span-2">
                                {{
                                    detail.collector_list?.collector?.name ??
                                    '-'
                                }}
                                <span
                                    v-if="detail.collector_list"
                                    class="text-muted-foreground"
                                >
                                    ({{ detail.collector_list.name }})
                                </span>
                            </dd>

                            <dt class="text-muted-foreground">ODP</dt>
                            <dd class="col-span-2">{{ odpLabel }}</dd>

                            <dt class="text-muted-foreground">Redaman</dt>
                            <dd class="col-span-2">
                                {{
                                    detail.odp_port?.final_power_db != null
                                        ? `${detail.odp_port.final_power_db} dBm`
                                        : '-'
                                }}
                            </dd>

                            <dt class="text-muted-foreground">IP Router</dt>
                            <dd class="col-span-2 font-mono text-xs">
                                {{ orDash(detail.router_ip) }}
                            </dd>

                            <dt class="text-muted-foreground">SN Modem</dt>
                            <dd class="col-span-2 font-mono text-xs">
                                {{ orDash(detail.modem_sn) }}
                            </dd>
                        </dl>
                    </div>
                </section>

                <section>
                    <h3 class="mb-2 font-medium">Tagihan & Pembayaran</h3>
                    <p
                        v-if="detail.invoices.length === 0"
                        class="rounded-lg border border-dashed p-4 text-center text-xs text-muted-foreground"
                    >
                        Belum ada tagihan.
                    </p>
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
                                        Jumlah
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Status
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Pembayaran
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="invoice in detail.invoices"
                                    :key="invoice.id"
                                    class="border-t border-sidebar-border/70 align-top dark:border-sidebar-border"
                                >
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{
                                            formatPeriod(
                                                invoice.period_month,
                                                invoice.period_year,
                                            )
                                        }}
                                        <span
                                            v-if="invoice.due_date"
                                            class="block text-muted-foreground"
                                        >
                                            Tempo
                                            {{ formatDate(invoice.due_date) }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ formatRupiah(invoice.amount) }}
                                    </td>
                                    <td class="px-3 py-2">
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
                                    <td class="px-3 py-2">
                                        <span
                                            v-if="invoice.payments.length === 0"
                                            class="text-muted-foreground"
                                        >
                                            -
                                        </span>
                                        <p
                                            v-for="payment in invoice.payments"
                                            :key="payment.id"
                                        >
                                            {{
                                                formatDateTime(payment.paid_at)
                                            }}
                                            ·
                                            {{
                                                paymentMethodLabel[
                                                    payment.method
                                                ]
                                            }}
                                            {{ formatRupiah(payment.amount) }}
                                            <span
                                                v-if="payment.collector"
                                                class="text-muted-foreground"
                                            >
                                                · {{ payment.collector.name }}
                                            </span>
                                            <span
                                                v-if="payment.is_history"
                                                class="text-muted-foreground"
                                            >
                                                · Data lama
                                            </span>
                                            <span
                                                v-if="payment.reference"
                                                class="block text-muted-foreground"
                                            >
                                                {{ payment.reference }}
                                            </span>
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section>
                    <h3 class="mb-2 font-medium">Komisi dari Client Ini</h3>
                    <p
                        v-if="detail.commissions.length === 0"
                        class="rounded-lg border border-dashed p-4 text-center text-xs text-muted-foreground"
                    >
                        Belum ada komisi.
                    </p>
                    <div
                        v-else
                        class="overflow-x-auto rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
                    >
                        <table class="w-full text-xs">
                            <thead class="bg-muted/50 text-left">
                                <tr>
                                    <th class="px-3 py-2 font-medium">
                                        Tanggal
                                    </th>
                                    <th class="px-3 py-2 font-medium">Jenis</th>
                                    <th class="px-3 py-2 font-medium">
                                        Periode
                                    </th>
                                    <th class="px-3 py-2 font-medium">Sales</th>
                                    <th class="px-3 py-2 font-medium">
                                        Jumlah
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Status
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="commission in detail.commissions"
                                    :key="commission.id"
                                    class="border-t border-sidebar-border/70 dark:border-sidebar-border"
                                >
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ formatDate(commission.created_at) }}
                                        <span
                                            v-if="commission.is_history"
                                            class="block text-muted-foreground"
                                        >
                                            Data lama
                                        </span>
                                    </td>
                                    <td class="px-3 py-2">
                                        {{
                                            commission.type === 'first_join'
                                                ? 'First Join'
                                                : 'Bulanan'
                                        }}
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{
                                            commission.invoice_id
                                                ? (periodByInvoiceId.get(
                                                      commission.invoice_id,
                                                  ) ?? '-')
                                                : '-'
                                        }}
                                    </td>
                                    <td class="px-3 py-2">
                                        {{ commission.sales.name }}
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ formatRupiah(commission.amount) }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <Badge
                                            :variant="
                                                commission.status === 'paid'
                                                    ? 'default'
                                                    : 'secondary'
                                            "
                                        >
                                            {{
                                                commission.status === 'paid'
                                                    ? 'Lunas'
                                                    : 'Pending'
                                            }}
                                        </Badge>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="detail.package_changes.length > 0">
                    <h3 class="mb-2 font-medium">Riwayat Paket</h3>
                    <ul class="flex flex-col gap-1 text-xs">
                        <li
                            v-for="change in detail.package_changes"
                            :key="change.id"
                        >
                            {{
                                formatPeriod(
                                    change.effective_month,
                                    change.effective_year,
                                )
                            }}:
                            {{ change.old_package?.name ?? '-' }}
                            <span
                                v-if="change.old_price !== null"
                                class="text-muted-foreground"
                                >({{ formatRupiah(change.old_price) }})</span
                            >
                            → {{ change.new_package?.name ?? '-' }}
                            <span class="text-muted-foreground"
                                >({{ formatRupiah(change.new_price) }})</span
                            >
                            <span
                                v-if="change.changed_by"
                                class="text-muted-foreground"
                            >
                                · oleh {{ change.changed_by.name }}
                            </span>
                        </li>
                    </ul>
                </section>

                <section v-if="detail.work_orders.length > 0">
                    <h3 class="mb-2 font-medium">Work Order Teknisi</h3>
                    <ul class="flex flex-col gap-1 text-xs">
                        <li
                            v-for="workOrder in detail.work_orders"
                            :key="workOrder.id"
                        >
                            <strong>{{
                                workOrderTypeLabel[workOrder.type] ??
                                workOrder.type
                            }}</strong>
                            · {{ workOrderStatusLabel[workOrder.status] }} ·
                            {{ workOrder.teknisi?.name ?? 'Belum ditugaskan' }}
                            <span class="text-muted-foreground">
                                ·
                                {{
                                    workOrder.completed_at
                                        ? `Selesai ${formatDate(workOrder.completed_at)}`
                                        : workOrder.scheduled_at
                                          ? `Jadwal ${formatDate(workOrder.scheduled_at)}`
                                          : '-'
                                }}
                            </span>
                            <span
                                v-if="workOrder.notes"
                                class="block text-muted-foreground"
                            >
                                {{ workOrder.notes }}
                            </span>
                        </li>
                    </ul>
                </section>

                <section v-if="detail.complaints.length > 0">
                    <h3 class="mb-2 font-medium">Keluhan</h3>
                    <ul class="flex flex-col gap-1 text-xs">
                        <li
                            v-for="complaint in detail.complaints"
                            :key="complaint.id"
                        >
                            {{ formatDate(complaint.created_at) }} ·
                            {{ complaint.subject }}
                            <span class="text-muted-foreground">
                                · {{ complaintStatusLabel[complaint.status] }}
                            </span>
                        </li>
                    </ul>
                </section>

                <section v-if="detail.photos.length > 0">
                    <h3 class="mb-2 font-medium">Foto</h3>
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                        <a
                            v-for="photo in detail.photos"
                            :key="photo.id"
                            :href="photo.foto_link"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <img
                                :src="photo.foto_link"
                                alt="Foto client"
                                loading="lazy"
                                class="aspect-square w-full rounded-md border object-cover"
                            />
                        </a>
                    </div>
                </section>
            </div>
        </DialogContent>
    </Dialog>
</template>
