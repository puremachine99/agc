<?php

namespace App\Rules;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The submitted role slugs must exist, and every role being added or removed
 * must be one the acting user is allowed to assign (see
 * {@see User::canAssignRole()}). Roles the target already holds and keeps are
 * left alone, so editing a user's name never trips over a role the actor
 * couldn't have granted.
 */
class AssignableRoles implements ValidationRule
{
    /**
     * @param  list<string>  $currentRoles  The target user's roles before the change.
     */
    public function __construct(
        private readonly ?User $actor,
        private readonly array $currentRoles = [],
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $submitted = array_values(array_unique(array_filter((array) $value, 'is_string')));
        $roles = Role::query()->whereIn('slug', [...$submitted, ...$this->currentRoles])->get()->keyBy('slug');

        $unknown = array_diff($submitted, $roles->keys()->all());

        if ($unknown !== []) {
            $fail('Role tidak dikenal: '.implode(', ', $unknown).'.');

            return;
        }

        $changed = array_merge(
            array_diff($submitted, $this->currentRoles),
            array_diff($this->currentRoles, $submitted),
        );

        $forbidden = collect($changed)
            ->map(fn (string $slug): ?Role => $roles->get($slug))
            ->filter()
            ->reject(fn (Role $role): bool => (bool) $this->actor?->canAssignRole($role))
            ->map(fn (Role $role): string => $role->name);

        if ($forbidden->isNotEmpty()) {
            $fail('Anda tidak bisa memberikan atau mencabut role '.$forbidden->implode(', ').' karena hak aksesnya melebihi milik Anda.');
        }
    }
}
