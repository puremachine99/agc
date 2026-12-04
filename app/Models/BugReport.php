<?php

namespace App\Models;

use App\Notifications\NewBugReport;
use Database\Factories\BugReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An error a user reported from inside the app: their screenshot and note,
 * plus everything captured automatically for debugging (URL, account,
 * browser, recent console and server errors).
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $impersonator_id
 * @property string $note
 * @property string $screenshot_path
 * @property string $url
 * @property string|null $page_component
 * @property string|null $user_agent
 * @property string|null $ip_address
 * @property array<string, mixed>|null $context
 * @property 'open'|'resolved' $status
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'impersonator_id', 'note', 'screenshot_path', 'url', 'page_component', 'user_agent', 'ip_address', 'context', 'status', 'resolved_by', 'resolved_at'])]
class BugReport extends Model
{
    /** @use HasFactory<BugReportFactory> */
    use HasFactory;

    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    /** Private disk: a screenshot can show client and money data. */
    public const SCREENSHOT_DISK = 'local';

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (BugReport $report) {
            User::query()
                ->withPermission('developer.bug_reports')
                ->each(fn (User $user) => $user->notify(new NewBugReport($report)));
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
