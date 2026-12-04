<script setup lang="ts">
import { Head, useHttp } from '@inertiajs/vue3';
import { Wifi } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import PortalInvoiceController from '@/actions/App/Http/Controllers/Portal/InvoiceController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { formatRupiah } from '@/lib/format';

type InvoiceStatus = 'unpaid' | 'pending' | 'paid' | 'failed';

type PaymentEntry = {
    id: number;
    method: 'midtrans' | 'cash' | 'transfer';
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
    payments: PaymentEntry[];
};

const props = defineProps<{
    client: {
        id: number;
        name: string;
        phone: string | null;
        email: string | null;
        router_ip: string | null;
    };
    invoices: Invoice[];
}>();

const http = useHttp();

const statusLabel: Record<InvoiceStatus, string> = {
    unpaid: 'Belum Dibayar',
    pending: 'Menunggu Pembayaran',
    paid: 'Lunas',
    failed: 'Gagal',
};

const statusVariant: Record<
    InvoiceStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    unpaid: 'outline',
    pending: 'secondary',
    paid: 'default',
    failed: 'destructive',
};

const monthNames = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

function formatPeriod(invoice: Invoice): string {
    return `${monthNames[invoice.period_month - 1]} ${invoice.period_year}`;
}

function formatDate(date: string | null): string {
    if (!date) {
        return '-';
    }

    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(
        new Date(date),
    );
}

const currentInvoices = computed(() =>
    props.invoices.filter((invoice) => invoice.status !== 'paid'),
);
const historyInvoices = computed(() =>
    props.invoices.filter((invoice) => invoice.status === 'paid'),
);

const routerUrl = computed(() =>
    props.client.router_ip ? `http://${props.client.router_ip}` : null,
);

const payingId = ref<number | null>(null);

async function payInvoice(invoice: Invoice) {
    payingId.value = invoice.id;

    try {
        const result = (await http.submit(
            PortalInvoiceController.pay(invoice.id),
        )) as { redirect_url: string };

        window.open(result.redirect_url, '_blank');
    } catch {
        toast.error(
            'Gagal memulai pembayaran. Silakan coba lagi atau hubungi kami.',
        );
    } finally {
        payingId.value = null;
    }
}
</script>

<template>
    <Head title="Tagihan Saya" />

    <div class="space-y-8">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">
                Halo, {{ client.name }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Berikut tagihan dan riwayat pembayaran Anda.
            </p>
        </div>

        <Card v-if="routerUrl">
            <CardContent
                class="flex flex-wrap items-center justify-between gap-4"
            >
                <div>
                    <p class="font-medium">Pengaturan WiFi</p>
                    <p class="text-sm text-muted-foreground">
                        Ganti nama WiFi (SSID) dan password lewat halaman modem
                        Anda. Hanya bisa dibuka saat tersambung ke WiFi rumah.
                    </p>
                </div>
                <Button as-child variant="outline">
                    <a :href="routerUrl" target="_blank" rel="noopener">
                        <Wifi class="size-4" />
                        Ganti SSID &amp; Password
                    </a>
                </Button>
            </CardContent>
        </Card>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold">Tagihan Saat Ini</h2>

            <p
                v-if="!currentInvoices.length"
                class="text-sm text-muted-foreground"
            >
                Tidak ada tagihan yang perlu dibayar saat ini.
            </p>

            <Card v-for="invoice in currentInvoices" :key="invoice.id">
                <CardHeader
                    class="flex flex-row items-start justify-between gap-4"
                >
                    <div>
                        <CardTitle>{{ formatPeriod(invoice) }}</CardTitle>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Jatuh tempo: {{ formatDate(invoice.due_date) }}
                        </p>
                    </div>
                    <Badge :variant="statusVariant[invoice.status]">
                        {{ statusLabel[invoice.status] }}
                    </Badge>
                </CardHeader>
                <CardContent
                    class="flex flex-wrap items-center justify-between gap-4"
                >
                    <p class="text-2xl font-bold">
                        {{ formatRupiah(invoice.amount) }}
                    </p>
                    <Button
                        :disabled="payingId === invoice.id"
                        @click="payInvoice(invoice)"
                    >
                        <Spinner v-if="payingId === invoice.id" />
                        Bayar Sekarang
                    </Button>
                </CardContent>
            </Card>
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold">Riwayat Tagihan</h2>

            <p
                v-if="!historyInvoices.length"
                class="text-sm text-muted-foreground"
            >
                Belum ada riwayat pembayaran.
            </p>

            <div v-else class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Periode</th>
                            <th class="px-4 py-3 font-medium">Jumlah</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Tanggal Bayar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="invoice in historyInvoices"
                            :key="invoice.id"
                        >
                            <td class="px-4 py-3">
                                {{ formatPeriod(invoice) }}
                            </td>
                            <td class="px-4 py-3">
                                {{ formatRupiah(invoice.amount) }}
                            </td>
                            <td class="px-4 py-3">
                                <Badge :variant="statusVariant[invoice.status]">
                                    {{ statusLabel[invoice.status] }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3">
                                {{ formatDate(invoice.paid_at) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
