import { ref } from 'vue';
import { toast } from 'vue-sonner';
import InvoiceController from '@/actions/App/Http/Controllers/Billing/InvoiceController';

type HistoryPayment = {
    id: number;
    method: 'midtrans' | 'cash' | 'transfer';
    amount: number;
    reference: string | null;
    paid_at: string;
    collector: { id: number; name: string } | null;
};

type HistoryInvoice = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: 'unpaid' | 'pending' | 'paid' | 'failed';
    due_date: string;
    payments: HistoryPayment[];
};

type HistoryPackageChange = {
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

export type ClientHistory = {
    invoices: HistoryInvoice[];
    package_changes: HistoryPackageChange[];
};

/** An invoice row whose client carries its full billing history. */
export type WithClientHistory<T extends { client: object }> = T & {
    client: T['client'] & ClientHistory;
};

/**
 * Table rows only carry the client's own details; the billing history the
 * detail and payment dialogs need is fetched when one of them opens.
 */
export function useInvoiceClientHistory() {
    const loadingInvoiceId = ref<number | null>(null);

    async function withClientHistory<T extends { id: number; client: object }>(
        invoice: T,
    ): Promise<WithClientHistory<T> | null> {
        if (loadingInvoiceId.value !== null) {
            return null;
        }

        loadingInvoiceId.value = invoice.id;

        try {
            const response = await fetch(
                InvoiceController.clientHistoryFor.url(invoice.id),
                {
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const history = (await response.json()) as ClientHistory;

            return {
                ...invoice,
                client: { ...invoice.client, ...history },
            } as WithClientHistory<T>;
        } catch {
            toast.error('Gagal memuat riwayat pelanggan. Coba lagi.');

            return null;
        } finally {
            loadingInvoiceId.value = null;
        }
    }

    return { loadingInvoiceId, withClientHistory };
}
