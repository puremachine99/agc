<?php

namespace App\Notifications;

use App\Models\WorkOrder;
use Illuminate\Notifications\Notification;

/**
 * Tells the teknisi whether the office accepted their work as clear, or sent
 * it back with what is still missing.
 */
class WorkOrderReviewed extends Notification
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

        $target = $this->workOrder->client?->name ?? 'pembukaan jaringan';
        $approved = $this->workOrder->status === 'completed';

        return [
            'title' => $approved ? 'Work order di-ACC clear' : 'Work order belum clear',
            'message' => $approved
                ? "Pekerjaan {$target} sudah di-ACC admin."
                : "Pekerjaan {$target} belum clear: {$this->workOrder->review_note}",
            'url' => route('teknisi.work-orders.index'),
        ];
    }
}
