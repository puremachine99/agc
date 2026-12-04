<?php

namespace App\Notifications;

use App\Models\PaymentCancellationRequest;
use Illuminate\Notifications\Notification;

class PaymentCancellationRequested extends Notification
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
        $this->cancellation->loadMissing('requester:id,name');
        $snapshot = $this->cancellation->snapshot;
        $amount = number_format((float) $snapshot['amount'], 0, ',', '.');

        return [
            'title' => 'Pengajuan Pembatalan Pembayaran',
            'message' => "{$this->cancellation->requester?->name} minta pembayaran {$snapshot['client']} Rp{$amount} dibatalkan: {$this->cancellation->reason}",
            'url' => route('collector.deposits.index'),
        ];
    }
}
