<?php

namespace App\Models;

use App\Services\Authorization\PermissionCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property list<string>|null $roles Role slugs, see {@see Role}.
 */
#[Fillable(['name', 'email', 'phone', 'roles', 'password', 'theme', 'uses_admin_account'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Colour themes a user can pick for their own UI; mirrored by the
     * `[data-theme]` blocks in resources/css/app.css.
     *
     * @var list<string>
     */
    public const THEMES = ['default', 'tech', 'lux', 'professional'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'roles' => 'array',
            'uses_admin_account' => 'boolean',
        ];
    }

    /**
     * Role records resolved for the current `roles` value, memoized per
     * instance and refreshed whenever the slugs change.
     *
     * @var array{key: string, roles: Collection<int, Role>}|null
     */
    private ?array $resolvedRoles = null;

    /**
     * Whether the user holds the given role slug. Use this for identity
     * (e.g. "is a sales person"); use {@see hasPermission()} or `can()` for
     * access control.
     */
    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles ?? [], true);
    }

    /**
     * Whether the user is a sales person: a kepala ("sales") or a sales
     * working under one ("sales_referral").
     */
    public function isSalesPerson(): bool
    {
        return array_intersect(Role::SALES_ROLES, $this->roles ?? []) !== [];
    }

    /**
     * @return Collection<int, Role>
     */
    public function roleRecords(): Collection
    {
        $slugs = array_values(array_unique($this->roles ?? []));
        $key = implode(',', $slugs);

        if ($this->resolvedRoles === null || $this->resolvedRoles['key'] !== $key) {
            $this->resolvedRoles = [
                'key' => $key,
                'roles' => $slugs === [] ? new Collection : Role::query()->whereIn('slug', $slugs)->get(),
            ];
        }

        return $this->resolvedRoles['roles'];
    }

    public function isSuperAdmin(): bool
    {
        return $this->roleRecords()->contains(fn (Role $role): bool => $role->is_super_admin);
    }

    /**
     * Every permission granted through the user's roles.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        if ($this->isSuperAdmin()) {
            return PermissionCatalog::all();
        }

        return PermissionCatalog::normalize(
            $this->roleRecords()->flatMap(fn (Role $role): array => $role->grantedPermissions()),
        );
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isSuperAdmin() || in_array($permission, $this->permissions(), true);
    }

    /**
     * A user may only hand out access they hold themselves: the super admin
     * role can only be assigned by a super admin, and any other role only
     * when all of its permissions are already the user's own.
     */
    public function canAssignRole(Role $role): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return ! $role->is_super_admin
            && array_diff($role->grantedPermissions(), $this->permissions()) === [];
    }

    /**
     * Only a super admin may edit, delete, or impersonate a super admin, so
     * nobody can take over an account with more access than their own.
     */
    public function canManageUser(User $target): bool
    {
        return $this->isSuperAdmin() || ! $target->isSuperAdmin();
    }

    /**
     * Number of users holding the super admin role.
     */
    public static function superAdminCount(): int
    {
        return static::query()->whereJsonContains('roles', Role::SUPER_ADMIN)->count();
    }

    /**
     * Users who have the given permission through any of their roles.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithPermission(Builder $query, string $permission): void
    {
        $slugs = Role::query()
            ->get()
            ->filter(fn (Role $role): bool => in_array($permission, $role->grantedPermissions(), true))
            ->pluck('slug');

        if ($slugs->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $query) use ($slugs): void {
            foreach ($slugs as $slug) {
                $query->orWhereJsonContains('roles', $slug);
            }
        });
    }

    /**
     * Users holding the "collector" role (the ones who can be given a
     * collection list).
     *
     * @param  Builder<User>  $query
     */
    public function scopeCollectors(Builder $query): void
    {
        $query->whereJsonContains('roles', 'collector');
    }

    /**
     * Payments this user recorded as a collector.
     *
     * @return HasMany<Payment, $this>
     */
    public function collectedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'collector_id');
    }

    public function sales(): HasOne
    {
        return $this->hasOne(Sales::class);
    }

    public function teknisi(): HasOne
    {
        return $this->hasOne(Teknisi::class);
    }
}
