<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientPhoto;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Deleting a client in two steps: first to the trash (soft delete, can be
 * restored), then, for a client entered by mistake, removed for good.
 */
class ClientDeletionService
{
    /** Disk of the house photo a teknisi takes during a survey. */
    private const HOUSE_PHOTO_DISK = 'local';

    public function __construct(private readonly ClientPhotoService $photos) {}

    /**
     * Move a client to the trash. Refused while it still has a bill to
     * collect, so a deleted client never shows up on a collector's list.
     *
     * @throws ValidationException
     */
    public function trash(Client $client): void
    {
        $outstanding = $client->invoices()
            ->where('status', '!=', 'paid')
            ->where('amount', '>', 0)
            ->count();

        if ($outstanding > 0) {
            throw ValidationException::withMessages([
                'client' => "Client ini masih punya {$outstanding} tagihan belum lunas. Lunasi atau hapus tagihannya dulu di halaman Invoice, atau ubah status client ke Nonaktif.",
            ]);
        }

        $client->delete();
    }

    public function restore(Client $client): void
    {
        $client->restore();
    }

    /**
     * Remove a trashed client and everything that hangs off it (invoices,
     * work orders, photos…). Only for a client entered by mistake: one with
     * any payment on record is refused, so money history is never lost.
     *
     * @throws ValidationException
     */
    public function forceDelete(Client $client): void
    {
        if (! $client->trashed()) {
            throw ValidationException::withMessages([
                'client' => 'Hapus client ke sampah dulu sebelum menghapus permanen.',
            ]);
        }

        $hasPayments = Payment::query()
            ->whereIn('invoice_id', $client->invoices()->select('id'))
            ->exists();

        if ($hasPayments) {
            throw ValidationException::withMessages([
                'client' => 'Client ini sudah punya riwayat pembayaran, jadi tidak bisa dihapus permanen. Biarkan di sampah atau pulihkan dan ubah statusnya ke Nonaktif.',
            ]);
        }

        if ($client->workOrders()->where('status', 'completed')->exists()) {
            throw ValidationException::withMessages([
                'client' => 'Client ini punya work order yang sudah selesai (ongkos teknisi tercatat di sana), jadi tidak bisa dihapus permanen.',
            ]);
        }

        $housePhoto = $client->house_photo_path;

        DB::transaction(function () use ($client): void {
            $client->photos()->get()->each(fn (ClientPhoto $photo) => $this->photos->delete($photo));
            $client->forceDelete();
        });

        if ($housePhoto) {
            Storage::disk(self::HOUSE_PHOTO_DISK)->delete($housePhoto);
        }
    }
}
