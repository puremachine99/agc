<?php

namespace App\Notifications;

use App\Models\CashDeposit;
use Illuminate\Notifications\Notification;

class CashDepositReviewed extends Notification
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
        $amount = number_format($this->deposit->amount, 0, ',', '.');
        $approved = $this->deposit->status === CashDeposit::APPROVED;

        return [
            'title' => $approved ? 'Setoran Diterima' : 'Setoran Ditolak',
            'message' => $approved
                ? "Setoran Rp{$amount} ({$this->deposit->payments_count} pembayaran) sudah diterima kantor."
                : "Setoran Rp{$amount} ditolak: {$this->deposit->review_note}. Pembayarannya kembali ke saldo Anda, silakan setor ulang.",
            'url' => route('collector.deposits.index'),
        ];
    }
}
