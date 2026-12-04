<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCollectionAttemptRequest;
use App\Models\CollectionAttempt;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CollectionAttemptController extends Controller
{
    /**
     * Record a visit that ended without payment: the reason and the day the
     * collector agreed to come back. The bill moves to that day on the
     * collection schedule; its due date (and how late it is) stays as is.
     */
    public function store(StoreCollectionAttemptRequest $request, Invoice $invoice): RedirectResponse
    {
        $user = $request->user();
        $invoice->loadMissing('client.collectorList');

        abort_if(
            ! $user->can('collector.view_all') && $invoice->client->collectorList?->collector_id !== $user->id,
            403,
            'Tagihan ini tidak ditugaskan ke Anda.',
        );

        if ($invoice->status === 'paid' || (float) $invoice->amount <= 0) {
            throw ValidationException::withMessages([
                'note' => 'Tagihan ini sudah lunas, tidak perlu dijadwalkan ulang.',
            ]);
        }

        $nextVisit = Carbon::createFromFormat('!Y-m-d', $request->validated('next_visit_on'));

        DB::transaction(function () use ($invoice, $request, $user, $nextVisit): void {
            CollectionAttempt::create([
                'invoice_id' => $invoice->id,
                'collector_id' => $user->id,
                'note' => $request->validated('note'),
                'next_visit_on' => $nextVisit,
            ]);

            $invoice->update(['collect_on' => $nextVisit]);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$invoice->client->name} dijadwalkan ditagih lagi ".$nextVisit->translatedFormat('j F Y').'.',
        ]);

        return back();
    }
}
