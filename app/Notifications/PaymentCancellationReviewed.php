<?php

namespace App\Notifications;

use App\Models\PaymentCancellationRequest;
use Illuminate\Notifications\Notification;

class PaymentCancellationReviewed extends Notification
{
    public function __construct(private readonly PaymentCancellationRequest $cancellation) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $snapshot = $this->cancellation->snapshot;
        $amount = number_format((float) $snapshot['amount'], 0, ',', '.');
        $approved = $this->cancellation->status === PaymentCancellationRequest::APPROVED;
        $note = $this->cancellation->review_note ? " Catatan admin: {$this->cancellation->review_note}" : '';

        return [
            'title' => $approved ? 'Pembatalan Pembayaran Disetujui' : 'Pembatalan Pembayaran Ditolak',
            'message' => ($approved
                ? "Pembayaran {$snapshot['client']} Rp{$amount} sudah dibatalkan admin."
                : "Pembayaran {$snapshot['client']} Rp{$amount} tetap tercatat.").$note,
            'url' => route('collector.deposits.index'),
        ];
    }
}
