<?php

namespace App\Models;

use App\Services\Authorization\PermissionCatalog;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A named set of permissions. Users reference roles by slug in their
 * `roles` JSON column. System roles (admin, sales, sales_referral, teknisi, collector) also
 * drive profile records and can't be deleted; the super admin role always
 * holds every permission and can't be edited.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property list<string>|null $permissions
 * @property bool $is_system
 * @property bool $is_super_admin
 */
#[Fillable(['slug', 'name', 'description', 'permissions'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    public const SUPER_ADMIN = 'admin';

    /** A sales with no kepala above them. */
    public const SALES = 'sales';

    /** A sales working under a kepala; switched automatically, see {@see Sales::syncUserRole()}. */
    public const SALES_REFERRAL = 'sales_referral';

    /** Roles whose users get a sales profile. */
    public const SALES_ROLES = [self::SALES, self::SALES_REFERRAL];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system' => 'boolean',
            'is_super_admin' => 'boolean',
        ];
    }

    /**
     * The permissions this role effectively grants.
     *
     * @return list<string>
     */
    public function grantedPermissions(): array
    {
        return $this->is_super_admin
            ? PermissionCatalog::all()
            : PermissionCatalog::normalize($this->permissions ?? []);
    }

    /**
     * Users holding this role.
     *
     * @return Builder<User>
     */
    public function users(): Builder
    {
        return User::query()->whereJsonContains('roles', $this->slug);
    }
}
