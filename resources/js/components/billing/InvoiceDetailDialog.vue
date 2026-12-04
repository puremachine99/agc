<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { usePermissions } from '@/composables/usePermissions';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';

type InvoiceStatus = 'unpaid' | 'pending' | 'paid' | 'failed';
type PaymentMethod = 'midtrans' | 'cash' | 'transfer';

type PaymentEntry = {
    id: number;
    method: PaymentMethod;
    amount: number;
    reference: string | null;
    paid_at: string;
    collector: { id: number; name: string } | null;
};

type ClientInvoiceSummary = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
    due_date: string;
    payments: PaymentEntry[];
};

type PackageChangeEntry = {
    id: number;
    old_package: { id: number; name: string } | null;
    old_price: number | null;
    new_package: { id: number; name: string } | null;
    new_price: number;
    effective_month: number;
    effective_year: number;
    changed_by: { id: number; name: string } | null;
    note: string | null;
};

type InvoiceDetail = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: InvoiceStatus;
    due_date: string;
    client: {
        id: number;
        name: string;
        phone: string | null;
        address: string | null;
        district: string | null;
        city: string | null;
        province: string | null;
        latitude: number | null;
        longitude: number | null;
        joined_at: string;
        sales: { id: number; name: string; phone: string | null } | null;
        package: { id: number; name: string; price: number } | null;
        collector_list: {
            id: number;
            name: string;
            collector: { id: number; name: string } | null;
        } | null;
        invoices: ClientInvoiceSummary[];
        package_changes: PackageChangeEntry[];
    };
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    invoice: InvoiceDetail | null;
    /** Whether the "Bayar Midtrans" action should be offered (admin-only page). */
    showGatewayAction?: boolean;
    gatewayLoading?: boolean;
    /** Whether the "Ubah Paket" action should be offered (also gated to admins). */
    allowPackageChange?: boolean;
    /** Whether the "Hapus Invoice" action should be offered (admin-only page). */
    allowDelete?: boolean;
    /** Whether "Edit Invoice" should be offered (the page decides by status and permission). */
    allowEdit?: boolean;
}>();

const emit = defineEmits<{
    (e: 'pay-cash'): void;
    (e: 'pay-gateway'): void;
    (e: 'change-package'): void;
    (e: 'delete'): void;
    (e: 'edit'): void;
}>();

const { can } = usePermissions();

const statusLabel: Record<InvoiceStatus, string> = {
    unpaid: 'Belum Bayar',
    pending: 'Menunggu',
    paid: 'Lunas',
    failed: 'Gagal',
};

const statusVariant: Record<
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

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}

function daysUntilDue(dueDate: string): number {
    const due = new Date(dueDate);
    due.setHours(0, 0, 0, 0);

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return Math.round(
        (due.getTime() - today.getTime()) / (1000 * 60 * 60 * 24),
    );
}

function dueLabel(dueDate: string): string {
    const days = daysUntilDue(dueDate);

    if (days < 0) {
        return `Terlambat ${Math.abs(days)} hari`;
    }

    if (days === 0) {
        return 'Jatuh tempo hari ini';
    }

    return `H-${days}`;
}

function dueVariant(dueDate: string): 'default' | 'secondary' | 'destructive' {
    const days = daysUntilDue(dueDate);

    if (days < 0) {
        return 'destructive';
    }

    if (days <= 1) {
        return 'secondary';
    }

    return 'default';
}

const unpaidInvoices = computed(
    () =>
        props.invoice?.client.invoices.filter(
            (invoice) => invoice.status !== 'paid',
        ) ?? [],
);

const unpaidTotal = computed(() =>
    unpaidInvoices.value.reduce((sum, invoice) => sum + invoice.amount, 0),
);

const packageChanges = computed(
    () => props.invoice?.client.package_changes ?? [],
);

const paymentHistory = computed(() => {
    if (!props.invoice) {
        return [];
    }

    return props.invoice.client.invoices
        .flatMap((invoice) =>
            invoice.payments.map((payment) => ({
                ...payment,
                period_month: invoice.period_month,
                period_year: invoice.period_year,
            })),
        )
        .sort(
            (a, b) =>
                new Date(b.paid_at).getTime() - new Date(a.paid_at).getTime(),
        );
});

/**
 * wa.me link with a ready-to-send payment receipt, so the customer has
 * proof of a cash payment ("saya sudah bayar" disputes).
 */
function receiptWhatsappUrl(payment: {
    amount: number;
    paid_at: string;
    period_month: number;
    period_year: number;
    collector: { name: string } | null;
}): string | null {
    const phone = props.invoice?.client.phone?.replace(/\D/g, '');

    if (!props.invoice || !phone) {
        return null;
    }

    const normalizedPhone = phone.startsWith('0')
        ? `62${phone.slice(1)}`
        : phone;
    const message = [
        `Bukti pembayaran internet`,
        `Pelanggan: ${props.invoice.client.name}`,
        `Periode: ${formatPeriod(payment.period_month, payment.period_year)}`,
        `Jumlah: ${formatRupiah(payment.amount)}`,
        `Tanggal: ${formatDateTime(payment.paid_at)}`,
        `Diterima oleh: ${payment.collector?.name ?? '-'}`,
        'Terima kasih.',
    ].join('\n');

    return `https://wa.me/${normalizedPhone}?text=${encodeURIComponent(message)}`;
}

const mapUrl = computed(() => {
    const client = props.invoice?.client;

    if (!client?.latitude || !client?.longitude) {
        return null;
    }

    return `https://www.google.com/maps?q=${client.latitude},${client.longitude}`;
});

function fullAddress(): string {
    const client = props.invoice?.client;

    if (!client) {
        return '-';
    }

    return (
        [client.address, client.district, client.city, client.province]
            .filter(Boolean)
            .join(', ') || '-'
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>
                    {{ invoice?.client.name }}
                    <span
                        v-if="invoice"
                        class="text-sm font-normal text-muted-foreground"
                    >
                        ({{ invoice.client.id }})
                    </span>
                </DialogTitle>
            </DialogHeader>

            <template v-if="invoice">
                <dl class="grid grid-cols-3 gap-x-4 gap-y-3 text-sm">
                    <dt class="text-muted-foreground">No. HP</dt>
                    <dd class="col-span-2">
                        {{ invoice.client.phone ?? '-' }}
                    </dd>

                    <dt class="text-muted-foreground">Alamat</dt>
                    <dd class="col-span-2">
                        {{ fullAddress() }}
                        <a
                            v-if="mapUrl"
                            :href="mapUrl"
                            target="_blank"
                            rel="noopener"
                            class="ml-1 inline-flex items-center gap-0.5 text-primary hover:underline"
                        >
                            Lihat peta
                            <ExternalLink class="size-3" />
                        </a>
                    </dd>

                    <dt class="text-muted-foreground">Sales</dt>
                    <dd class="col-span-2">
                        {{ invoice.client.sales?.name ?? '-' }}
                        <span
                            v-if="invoice.client.sales?.phone"
                            class="text-muted-foreground"
                        >
                            ({{ invoice.client.sales.phone }})
                        </span>
                    </dd>

                    <dt class="text-muted-foreground">Paket</dt>
                    <dd class="col-span-2 flex items-center gap-2">
                        <span>
                            {{ invoice.client.package?.name ?? '-' }}
                            <span v-if="invoice.client.package">
                                ({{
                                    formatRupiah(invoice.client.package.price)
                                }}/bln)
                            </span>
                        </span>
                        <Button
                            v-if="
                                can('invoices.change_package') &&
                                allowPackageChange
                            "
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-6 px-2 text-xs"
                            @click="emit('change-package')"
                        >
                            Ubah Paket
                        </Button>
                    </dd>

                    <dt class="text-muted-foreground">Tgl. Pasang</dt>
                    <dd class="col-span-2">
                        {{ formatDate(invoice.client.joined_at) }}
                    </dd>

                    <dt class="text-muted-foreground">Ditugaskan ke</dt>
                    <dd class="col-span-2">
                        {{
                            invoice.client.collector_list?.collector?.name ??
                            '-'
                        }}
                    </dd>
                </dl>

                <div
                    class="mt-2 rounded-lg border border-sidebar-border/70 p-3 dark:border-sidebar-border"
                >
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-medium">
                            Tagihan
                            {{
                                formatPeriod(
                                    invoice.period_month,
                                    invoice.period_year,
                                )
                            }}
                        </p>
                        <Badge :variant="statusVariant[invoice.status]">
                            {{ statusLabel[invoice.status] }}
                        </Badge>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ formatRupiah(invoice.amount) }} · Jatuh tempo
                        {{ formatDate(invoice.due_date) }}
                        <Badge
                            v-if="invoice.status !== 'paid'"
                            :variant="dueVariant(invoice.due_date)"
                            class="ml-1"
                        >
                            {{ dueLabel(invoice.due_date) }}
                        </Badge>
                    </p>
                    <p
                        v-if="unpaidInvoices.length > 0"
                        class="mt-2 text-sm text-destructive"
                    >
                        Menunggak {{ unpaidInvoices.length }} bulan ({{
                            formatRupiah(unpaidTotal)
                        }})
                    </p>
                </div>

                <div class="mt-2 flex flex-col gap-2">
                    <h3 class="text-sm font-medium">Riwayat Pembayaran</h3>

                    <div
                        v-if="paymentHistory.length === 0"
                        class="rounded-lg border border-dashed border-sidebar-border/70 p-4 text-center text-xs text-muted-foreground dark:border-sidebar-border"
                    >
                        Belum ada pembayaran tercatat.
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
                                        Jumlah
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Metode
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Kolektor
                                    </th>
                                    <th class="px-3 py-2 font-medium">
                                        Tanggal
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="payment in paymentHistory"
                                    :key="payment.id"
                                    class="border-t border-sidebar-border/70 dark:border-sidebar-border"
                                >
                                    <td class="px-3 py-2 align-middle">
                                        {{
                                            formatPeriod(
                                                payment.period_month,
                                                payment.period_year,
                                            )
                                        }}
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ formatRupiah(payment.amount) }}
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ paymentMethodLabel[payment.method] }}
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ payment.collector?.name ?? '-' }}
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ formatDateTime(payment.paid_at) }}
                                        <a
                                            v-if="receiptWhatsappUrl(payment)"
                                            :href="
                                                receiptWhatsappUrl(payment) ??
                                                undefined
                                            "
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="block text-xs text-green-600 underline-offset-2 hover:underline"
                                        >
                                            Kirim bukti via WA
                                        </a>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div
                    v-if="packageChanges.length > 0"
                    class="mt-2 flex flex-col gap-2"
                >
                    <h3 class="text-sm font-medium">Riwayat Paket</h3>

                    <div
                        class="overflow-x-auto rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
                    >
                        <table class="w-full text-xs">
                            <thead class="bg-muted/50 text-left">
                                <tr>
                                    <th class="px-3 py-2 font-medium">
                                        Berlaku Mulai
                                    </th>
                                    <th class="px-3 py-2 font-medium">Dari</th>
                                    <th class="px-3 py-2 font-medium">Ke</th>
                                    <th class="px-3 py-2 font-medium">
                                        Diubah oleh
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="change in packageChanges"
                                    :key="change.id"
                                    class="border-t border-sidebar-border/70 dark:border-sidebar-border"
                                >
                                    <td class="px-3 py-2 align-middle">
                                        {{
                                            formatPeriod(
                                                change.effective_month,
                                                change.effective_year,
                                            )
                                        }}
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ change.old_package?.name ?? '-' }}
                                        <span
                                            v-if="change.old_price !== null"
                                            class="text-muted-foreground"
                                        >
                                            ({{
                                                formatRupiah(change.old_price)
                                            }})
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ change.new_package?.name ?? '-' }}
                                        <span class="text-muted-foreground">
                                            ({{
                                                formatRupiah(change.new_price)
                                            }})
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 align-middle">
                                        {{ change.changed_by?.name ?? '-' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <DialogFooter
                    v-if="
                        invoice.status !== 'paid' ||
                        allowEdit ||
                        (allowDelete && can('invoices.delete'))
                    "
                >
                    <Button
                        v-if="
                            allowDelete &&
                            can('invoices.delete') &&
                            invoice.status !== 'pending'
                        "
                        variant="destructive"
                        class="sm:mr-auto"
                        @click="emit('delete')"
                    >
                        Hapus Invoice
                    </Button>
                    <Button
                        v-if="allowEdit"
                        variant="outline"
                        @click="emit('edit')"
                    >
                        Edit Invoice
                    </Button>
                    <Button
                        v-if="
                            invoice.status !== 'paid' &&
                            can('invoices.pay_online') &&
                            showGatewayAction
                        "
                        variant="outline"
                        :disabled="gatewayLoading"
                        @click="emit('pay-gateway')"
                    >
                        Bayar Midtrans
                    </Button>
                    <Button
                        v-if="
                            invoice.status !== 'paid' &&
                            can('collector.collect_cash')
                        "
                        @click="emit('pay-cash')"
                        >Terima Bayaran</Button
                    >
                </DialogFooter>
            </template>
        </DialogContent>
    </Dialog>
</template>
