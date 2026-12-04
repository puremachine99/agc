<?php

namespace App\Notifications;

use App\Models\Client;
use Illuminate\Notifications\Notification;

/**
 * Tells admins a sales just signed up a client who now needs a PSB work order.
 */
class NewClientRegistered extends Notification
{
    public function __construct(private readonly Client $client) {}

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
        $this->client->loadMissing('sales:id,name');

        return [
            'title' => 'Client Baru Perlu Dipasang',
            'message' => "Sales \"{$this->client->sales?->name}\" mendaftarkan \"{$this->client->name}\". Buat WO PSB untuk pemasangan.",
            'url' => route('teknisi.work-orders.index', ['client_id' => $this->client->id, 'type' => 'psb']),
        ];
    }
}
