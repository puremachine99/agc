<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class InvoiceDueSoonDigest extends Notification
{
    public function __construct(
        private readonly int $count,
        private readonly float $totalAmount,
    ) {}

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
        $amount = number_format($this->totalAmount, 0, ',', '.');

        return [
            'title' => 'Tagihan Perlu Ditagih',
            'message' => "{$this->count} tagihan (total Rp{$amount}) perlu ditagih dalam 3 hari atau sudah terlambat. Lihat jadwalnya.",
            'url' => route('collector.schedule'),
        ];
    }
}
