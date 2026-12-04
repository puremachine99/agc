<?php

namespace App\Notifications;

use App\Models\Commission;
use Illuminate\Notifications\Notification;

class CommissionPaid extends Notification
{
    public function __construct(private readonly Commission $commission) {}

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
        $this->commission->loadMissing('client:id,name');

        $jenis = $this->commission->type === 'first_join' ? 'First Join' : 'Bulanan';
        $amount = number_format($this->commission->amount, 0, ',', '.');

        return [
            'title' => 'Komisi Dibayar',
            'message' => "Komisi Rp{$amount} ({$jenis}) untuk client \"{$this->commission->client->name}\" telah dibayarkan.",
            'url' => route('sales.commissions'),
        ];
    }
}
