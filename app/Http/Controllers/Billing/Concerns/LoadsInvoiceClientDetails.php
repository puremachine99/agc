<?php

namespace App\Http\Controllers\Billing\Concerns;

use App\Models\Client;

/**
 * What an invoice row carries about its client. A table row only needs the
 * client's own details; the client's full billing history (every invoice
 * with its payments, package changes) is heavy, so it is fetched only when
 * a detail or payment dialog opens (see {@see clientHistory()}).
 */
trait LoadsInvoiceClientDetails
{
    /**
     * @return list<string>
     */
    private function clientDetailRelations(): array
    {
        return [
            'client:id,name,phone,address,village,district,city,province,latitude,longitude,sales_id,collector_list_id,package_id,joined_at',
            'client.sales:id,name,phone',
            'client.collectorList:id,name,collector_id',
            'client.collectorList.collector:id,name',
            'client.package:id,name,price',
        ];
    }

    /**
     * The client's billing history for the detail and payment dialogs,
     * newest first, with only the fields those dialogs show.
     *
     * @return array{invoices: mixed, package_changes: mixed}
     */
    private function clientHistory(Client $client): array
    {
        $client->load([
            'invoices' => fn ($query) => $query
                ->select(['id', 'client_id', 'period_month', 'period_year', 'amount', 'status', 'due_date', 'paid_at'])
                ->orderByDesc('period_year')
                ->orderByDesc('period_month'),
            'invoices.payments' => fn ($query) => $query
                ->select(['id', 'invoice_id', 'collector_id', 'method', 'amount', 'reference', 'paid_at'])
                ->with('collector:id,name')
                ->orderByDesc('paid_at'),
            'packageChanges' => fn ($query) => $query
                ->with(['oldPackage:id,name', 'newPackage:id,name'])
                ->orderByDesc('effective_year')
                ->orderByDesc('effective_month')
                ->orderByDesc('id'),
        ]);

        return [
            'invoices' => $client->invoices,
            'package_changes' => $client->packageChanges,
        ];
    }
}
