<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Client;

/**
 * Everything the client detail popup shows: profile, network, billing,
 * payments, commissions, package history, work orders and complaints.
 */
trait LoadsClientDetail
{
    /**
     * @param  list<int>|null  $commissionSalesIds  Only show commissions of these sales; null shows all.
     */
    private function loadClientDetail(Client $client, ?array $commissionSalesIds = null): Client
    {
        $client->load([
            'sales:id,name,phone,parent_sales_id',
            'sales.parentSales:id,name',
            'package:id,name,price',
            'collectorList:id,name,collector_id',
            'collectorList.collector:id,name',
            'odp:id,code,name',
            'odpPort:id,odp_id,client_id,port_number,label,final_power_db',
            'photos:id,client_id,foto_link',
            'invoices' => fn ($query) => $query
                ->select(['id', 'client_id', 'period_month', 'period_year', 'amount', 'status', 'due_date', 'paid_at'])
                ->orderByDesc('period_year')
                ->orderByDesc('period_month'),
            'invoices.payments' => fn ($query) => $query
                ->select(['id', 'invoice_id', 'collector_id', 'method', 'amount', 'reference', 'is_history', 'paid_at'])
                ->with('collector:id,name')
                ->orderByDesc('paid_at'),
            'commissions' => fn ($query) => $query
                ->select(['id', 'client_id', 'sales_id', 'invoice_id', 'type', 'amount', 'status', 'is_history', 'paid_at', 'created_at'])
                ->when($commissionSalesIds !== null, fn ($query) => $query->whereIn('sales_id', $commissionSalesIds))
                ->with('sales:id,name')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            'packageChanges' => fn ($query) => $query
                ->with(['oldPackage:id,name', 'newPackage:id,name', 'changedBy:id,name'])
                ->orderByDesc('effective_year')
                ->orderByDesc('effective_month')
                ->orderByDesc('id'),
            'workOrders' => fn ($query) => $query
                ->select(['id', 'client_id', 'teknisi_id', 'type', 'status', 'scheduled_at', 'completed_at', 'notes'])
                ->with('teknisi:id,name')
                ->latest(),
            'complaints' => fn ($query) => $query
                ->select(['id', 'client_id', 'subject', 'status', 'created_at'])
                ->latest(),
        ]);

        return $client->makeHidden(['email_verified_at', 'diagram_x', 'diagram_y']);
    }
}
