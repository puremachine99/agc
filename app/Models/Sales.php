<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'parent_sales_id', 'name', 'phone', 'bank_name', 'bank_account_number', 'bank_account_name', 'status'])]
class Sales extends Model
{
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Keep the linked user's role in step with this sales' place in the
     * team: "sales_referral" while they have a kepala, "sales" otherwise.
     * Their other roles (collector, teknisi, ...) are left alone.
     */
    public function syncUserRole(): void
    {
        $user = $this->user;

        if (! $user || ! $user->isSalesPerson()) {
            return;
        }

        $wanted = $this->parent_sales_id !== null ? Role::SALES_REFERRAL : Role::SALES;

        // Swap in place, so the user's other roles keep their order.
        $roles = collect($user->roles ?? [])
            ->map(fn (string $role): string => in_array($role, Role::SALES_ROLES, true) ? $wanted : $role)
            ->unique()
            ->values()
            ->all();

        if ($roles !== $user->roles) {
            $user->update(['roles' => $roles]);
        }
    }

    public function parentSales(): BelongsTo
    {
        return $this->belongsTo(Sales::class, 'parent_sales_id');
    }

    /**
     * @return HasMany<Sales, $this>
     */
    public function childSales(): HasMany
    {
        return $this->hasMany(Sales::class, 'parent_sales_id');
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * @return HasMany<SalesCommissionRule, $this>
     */
    public function commissionRules(): HasMany
    {
        return $this->hasMany(SalesCommissionRule::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    /**
     * Why this sales cannot be erased for good, or null when it can: it is
     * clean only while it has no clients (trashed ones included), no
     * commission or payout, and nobody reports to it.
     */
    public function deletionBlocker(): ?string
    {
        $clients = $this->clients()->withTrashed()->count();

        if ($clients > 0) {
            return "Sales ini punya {$clients} client (termasuk yang ada di Sampah). Pindahkan client-nya ke sales lain, atau cukup nonaktifkan.";
        }

        if ($this->commissions()->exists() || $this->commissionPayouts()->exists()) {
            return 'Sales ini sudah punya riwayat komisi. Nonaktifkan saja supaya riwayatnya tetap utuh.';
        }

        if ($this->childSales()->exists()) {
            return 'Sales ini masih jadi kepala bagi sales referral. Pindahkan referralnya dulu.';
        }

        return null;
    }

    public function commissionPayouts(): HasMany
    {
        return $this->hasMany(CommissionPayout::class);
    }

    /**
     * Whether a payroll transfer can be sent: bank, account number and
     * account holder are all filled in.
     */
    public function hasBankAccount(): bool
    {
        return filled($this->bank_name) && filled($this->bank_account_number) && filled($this->bank_account_name);
    }
}
