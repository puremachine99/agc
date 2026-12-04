<?php

namespace App\Models;

use App\Notifications\NewComplaint;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['client_id', 'subject', 'description', 'status'])]
class Complaint extends Model
{
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    protected static function booted(): void
    {
        static::created(function (Complaint $complaint) {
            User::query()
                ->withPermission('complaints.update_status')
                ->each(fn (User $user) => $user->notify(new NewComplaint($complaint)));
        });
    }
}
