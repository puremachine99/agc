<?php

namespace App\Notifications;

use App\Models\WorkOrder;
use Illuminate\Notifications\Notification;

class WorkOrderAssigned extends Notification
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
        $this->workOrder->loadMissing('client:id,name');

        $jenis = match ($this->workOrder->type) {
            'psb' => 'Pemasangan Baru',
            'jaringan' => 'Pembukaan Jaringan',
            default => 'Maintenance',
        };
        $jadwal = $this->workOrder->scheduled_at?->translatedFormat('d M Y H:i');
        $target = $this->workOrder->client
            ? "client \"{$this->workOrder->client->name}\""
            : 'pembukaan jaringan baru';

        return [
            'title' => "Tugas Baru: {$jenis}",
            'message' => "Kamu ditugaskan mengerjakan {$target}"
                .($jadwal ? ", dijadwalkan {$jadwal}" : '').'.',
            'url' => route('teknisi.work-orders.index'),
        ];
    }
}
