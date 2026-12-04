<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\User;
use App\Rules\AssignableRoles;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    /**
     * Only a super admin may edit a super admin account.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->canManageUser($this->targetUser());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->targetUser())],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:8'],
            'roles' => ['required', 'array', 'min:1', new AssignableRoles($this->user(), $this->targetUser()->roles ?? [])],
            'roles.*' => ['string', 'distinct'],
            'uses_admin_account' => ['sometimes', 'boolean'],
            'teknisi_type' => [
                Rule::requiredIf(fn () => in_array('teknisi', (array) $this->input('roles', []), true)),
                Rule::in(['maintenance', 'psb']),
            ],
        ];
    }

    /**
     * The app must always keep at least one super admin.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $target = $this->targetUser();
                $keepsSuperAdmin = in_array(Role::SUPER_ADMIN, (array) $this->input('roles', []), true);

                if ($target->hasRole(Role::SUPER_ADMIN) && ! $keepsSuperAdmin && User::superAdminCount() <= 1) {
                    $validator->errors()->add('roles', 'Role Admin tidak bisa dicabut dari admin terakhir.');
                }
            },
        ];
    }

    private function targetUser(): User
    {
        /** @var User */
        return $this->route('user');
    }
}
