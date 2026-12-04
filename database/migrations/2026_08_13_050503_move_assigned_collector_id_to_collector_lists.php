<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Per client, the collector of their most recent assigned invoice
        // becomes that client's initial collector list — so existing
        // collectors keep whatever they were already working on.
        $latestAssignmentPerClient = DB::table('invoices')
            ->whereNotNull('assigned_collector_id')
            ->orderBy('client_id')
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderByDesc('id')
            ->get(['client_id', 'assigned_collector_id'])
            ->unique('client_id')
            ->pluck('assigned_collector_id', 'client_id');

        $clientIdsByCollectorId = $latestAssignmentPerClient->reduce(
            function (array $groups, int $collectorId, int $clientId) {
                $groups[$collectorId][] = $clientId;

                return $groups;
            },
            []
        );

        foreach ($clientIdsByCollectorId as $collectorId => $clientIds) {
            $collectorName = DB::table('users')->where('id', $collectorId)->value('name') ?? "User #{$collectorId}";

            $listId = DB::table('collector_lists')->insertGetId([
                'name' => "Migrasi - {$collectorName}",
                'collector_id' => $collectorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('clients')->whereIn('id', $clientIds)->update(['collector_list_id' => $listId]);
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_collector_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('assigned_collector_id')->nullable()->after('client_id')->constrained('users')->nullOnDelete();
        });
    }
};
