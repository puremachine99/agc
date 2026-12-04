<?php

namespace App\Notifications;

use App\Models\BugReport;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class NewBugReport extends Notification
{
    public function __construct(private readonly BugReport $report) {}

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
        $this->report->loadMissing('user:id,name');

        $reporter = $this->report->user->name ?? 'User';

        return [
            'title' => 'Laporan Error Baru',
            'message' => "{$reporter}: ".Str::limit($this->report->note, 120),
            'url' => route('developer.bug-reports.index', ['report' => $this->report->id]),
        ];
    }
}
