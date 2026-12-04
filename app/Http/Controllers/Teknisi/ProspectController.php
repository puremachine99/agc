<?php

namespace App\Http\Controllers\Teknisi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teknisi\StoreProspectRequest;
use App\Http\Requests\Teknisi\UpdateProspectRequest;
use App\Models\Client;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Data calon PSB: name, package, WhatsApp number, location and house photo of
 * a client waiting to be installed. The office adds it; the teknisi assigned
 * to the PSB work order may correct it in the field.
 */
class ProspectController extends Controller
{
    private const PHOTO_DISK = 'local';

    private const PHOTO_FOLDER = 'house-photos';

    public function store(StoreProspectRequest $request): RedirectResponse
    {
        $client = Client::create([
            ...$request->safe()->except('house_photo'),
            'status' => Client::STATUS_PENDING_INSTALLATION,
            'joined_at' => now(),
        ]);

        $this->storePhoto($request, $client);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Calon PSB {$client->name} ditambahkan. Pilih di work order."]);

        return back();
    }

    public function update(UpdateProspectRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $client = $this->editableProspect($request, $workOrder);

        $client->update($request->safe()->except('house_photo'));
        $this->storePhoto($request, $client);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data calon PSB diperbarui.']);

        return back();
    }

    /**
     * The house photo, shown to the office and to the teknisi on the job.
     */
    public function photo(Request $request, WorkOrder $workOrder): StreamedResponse
    {
        $this->authorizeJob($request, $workOrder);

        $path = $workOrder->client?->house_photo_path;

        abort_unless($path && Storage::disk(self::PHOTO_DISK)->exists($path), 404);

        return Storage::disk(self::PHOTO_DISK)->response($path);
    }

    private function editableProspect(Request $request, WorkOrder $workOrder): Client
    {
        $this->authorizeJob($request, $workOrder);

        abort_unless($workOrder->type === 'psb', 404);

        $client = $workOrder->client;

        abort_unless($client?->status === Client::STATUS_PENDING_INSTALLATION, 403, 'Hanya calon PSB yang belum terpasang yang bisa diubah.');

        return $client;
    }

    /**
     * Whoever sees every work order, or the teknisi paired on this one.
     */
    private function authorizeJob(Request $request, WorkOrder $workOrder): void
    {
        $user = $request->user();

        if ($user->can('work_orders.view_all') || $user->can('work_orders.assign')) {
            return;
        }

        abort_unless($user->teknisi && $workOrder->isAssignedTo($user->teknisi), 403);
    }

    private function storePhoto(Request $request, Client $client): void
    {
        if (! $request->hasFile('house_photo')) {
            return;
        }

        $path = Storage::disk(self::PHOTO_DISK)->putFile(self::PHOTO_FOLDER, $request->file('house_photo'));
        $previous = $client->house_photo_path;

        $client->update(['house_photo_path' => $path ?: $previous]);

        if ($path && $previous) {
            Storage::disk(self::PHOTO_DISK)->delete($previous);
        }
    }
}
