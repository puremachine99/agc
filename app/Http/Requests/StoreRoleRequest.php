<?php

namespace App\Http\Requests;

use App\Services\Authorization\PermissionCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug((string) $this->input('name'), '_'),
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
            'name' => ['required', 'string', 'max:50', Rule::unique('roles', 'name')],
            'slug' => ['required', 'string', 'max:50', Rule::unique('roles', 'slug')],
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
            'slug.unique' => 'Nama role ini terlalu mirip dengan role lain, gunakan nama lain.',
            'slug.required' => 'Nama role harus mengandung huruf atau angka.',
            'permissions.*.in' => 'Ada hak akses yang tidak dikenal.',
        ];
    }

    /**
     * A user can't create a role with more access than they have.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $actor = $this->user();

                if ($actor === null || $actor->isSuperAdmin()) {
                    return;
                }

                $beyondOwnAccess = array_diff(
                    PermissionCatalog::normalize((array) $this->input('permissions', [])),
                    $actor->permissions(),
                );

                if ($beyondOwnAccess !== []) {
                    $validator->errors()->add('permissions', 'Anda tidak bisa memberikan hak akses yang tidak Anda miliki: '.implode(', ', $beyondOwnAccess).'.');
                }
            },
        ];
    }
}
