<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['sales_id', 'collector_list_id', 'package_id', 'odp_id', 'name', 'email', 'phone', 'password', 'address', 'village', 'district', 'city', 'province', 'latitude', 'longitude', 'house_photo_path', 'diagram_x', 'diagram_y', 'router_ip', 'bandwidth_source_id', 'modem_sn', 'status', 'billing_due_day', 'joined_at'])]
#[Hidden(['password', 'remember_token', 'house_photo_path'])]
class Client extends Authenticatable
{
    use SoftDeletes;

    /**
     * Entered by sales but not yet installed — excluded from invoicing until
     * the PSB work order is completed.
     */
    public const STATUS_PENDING_INSTALLATION = 'pending_installation';

    public const STATUS_ACTIVE = 'active';

    /**
     * Berhenti berlangganan — IP router dan SN modemnya dilepas supaya bisa
     * dipakai client lain.
     */
    public const STATUS_INACTIVE = 'inactive';

    /** Diputus sementara (mis. telat bayar); IP router dan SN modem tetap. */
    public const STATUS_SUSPENDED = 'suspended';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'joined_at' => 'date:Y-m-d',
            'billing_resumed_at' => 'date:Y-m-d',
            'latitude' => 'float',
            'longitude' => 'float',
            'diagram_x' => 'float',
            'diagram_y' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Client $client) {
            // Billing is due on the day of installation (installed 20 Jan,
            // first bill due 20 Feb), unless a due day is set explicitly.
            if ($client->joined_at && $client->isDirty('joined_at') && ! $client->isDirty('billing_due_day')) {
                $client->billing_due_day = $client->joined_at->day;
            }

            // Coming back from nonaktif: the months it was off are not billed.
            if ($client->isDirty('status')
                && $client->status === self::STATUS_ACTIVE
                && $client->getOriginal('status') === self::STATUS_INACTIVE) {
                $client->billing_resumed_at = now()->toDateString();
            }
        });
    }

    public function odp(): BelongsTo
    {
        return $this->belongsTo(Odp::class);
    }

    public function sales(): BelongsTo
    {
        return $this->belongsTo(Sales::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function collectorList(): BelongsTo
    {
        return $this->belongsTo(CollectorList::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function packageChanges(): HasMany
    {
        return $this->hasMany(ClientPackageChange::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ClientPhoto::class);
    }

    public function odpPort(): HasOne
    {
        return $this->hasOne(OdpPort::class);
    }
}
