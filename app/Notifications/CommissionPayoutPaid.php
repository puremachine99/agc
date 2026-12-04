<?php

namespace App\Notifications;

use App\Models\CommissionPayout;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class CommissionPayoutPaid extends Notification
{
    public function __construct(private readonly CommissionPayout $payout) {}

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
        $amount = number_format($this->payout->amount, 0, ',', '.');
        $period = Carbon::create($this->payout->period_year, $this->payout->period_month, 1)->locale('id')->translatedFormat('F Y');
        $account = $this->payout->bank_account_number
            ? " ke rekening {$this->payout->bank_name} {$this->payout->bank_account_number}"
            : '';

        return [
            'title' => 'Komisi Dibayar',
            'message' => "Payroll komisi {$period} sebesar Rp{$amount} ({$this->payout->commissions_count} komisi) telah ditransfer{$account}.",
            'url' => route('sales.commissions'),
        ];
    }
}
