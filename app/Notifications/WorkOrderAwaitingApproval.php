<?php

namespace App\Notifications;

use App\Models\WorkOrder;
use Illuminate\Notifications\Notification;

/**
 * Tells the office a teknisi finished a job that now needs its ACC.
 */
class WorkOrderAwaitingApproval extends Notification
{
    public function __construct(private readonly WorkOrder $workOrder) {}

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
        $this->workOrder->loadMissing('client:id,name', 'teknisi:id,name');

        $target = $this->workOrder->client?->name ?? 'pembukaan jaringan';
        $teknisi = $this->workOrder->teknisi?->name ?? 'Teknisi';

        return [
            'title' => 'Work order menunggu ACC',
            'message' => "{$teknisi} menandai pekerjaan {$target} selesai. Cek lalu ACC clear atau kembalikan.",
            'url' => route('teknisi.work-orders.index'),
        ];
    }
}
