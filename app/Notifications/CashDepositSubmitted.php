<?php

namespace App\Notifications;

use App\Models\CashDeposit;
use Illuminate\Notifications\Notification;

class CashDepositSubmitted extends Notification
{
    public function __construct(private readonly CashDeposit $deposit) {}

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
        $this->deposit->loadMissing('collector:id,name');

        $amount = number_format($this->deposit->amount, 0, ',', '.');
        $how = $this->deposit->method === 'transfer' ? 'mentransfer' : 'menyetor tunai';

        return [
            'title' => 'Setoran Menunggu Verifikasi',
            'message' => "{$this->deposit->collector?->name} {$how} Rp{$amount} ({$this->deposit->payments_count} pembayaran). Cek bukti lalu terima atau tolak.",
            'url' => route('collector.deposits.index'),
        ];
    }
}
