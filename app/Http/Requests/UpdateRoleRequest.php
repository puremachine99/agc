<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Services\Authorization\PermissionCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    /**
     * The super admin role always has full access and can't be edited.
     */
    public function authorize(): bool
    {
        return ! $this->targetRole()->is_super_admin;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'permissions' => array_values((array) $this->input('permissions', [])),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('roles', 'name')->ignore($this->targetRole())],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::all())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Nama role ini sudah dipakai.',
            'permissions.*.in' => 'Ada hak akses yang tidak dikenal.',
        ];
    }

    /**
     * The permission set to store. A user can only toggle permissions they
     * hold themselves; any other permission keeps its current state.
     *
     * @return list<string>
     */
    public function resolvedPermissions(): array
    {
        $requested = PermissionCatalog::normalize($this->validated('permissions'));
        $actor = $this->user();

        if ($actor->isSuperAdmin()) {
            return $requested;
        }

        $own = $actor->permissions();
        $current = $this->targetRole()->grantedPermissions();

        return PermissionCatalog::normalize([
            ...array_intersect($requested, $own),
            ...array_diff($current, $own),
        ]);
    }

    private function targetRole(): Role
    {
        /** @var Role */
        return $this->route('role');
    }
}
