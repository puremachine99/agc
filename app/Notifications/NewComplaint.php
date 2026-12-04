<?php

namespace App\Notifications;

use App\Models\Complaint;
use Illuminate\Notifications\Notification;

class NewComplaint extends Notification
{
    public function __construct(private readonly Complaint $complaint) {}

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
        $this->complaint->loadMissing('client:id,name');

        return [
            'title' => 'Komplain Baru',
            'message' => "Client \"{$this->complaint->client->name}\" melaporkan: {$this->complaint->subject}",
            'url' => route('complaints.index'),
        ];
    }
}
