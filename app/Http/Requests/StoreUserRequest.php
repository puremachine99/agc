<?php

namespace App\Http\Requests;

use App\Rules\AssignableRoles;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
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
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8'],
            'roles' => ['required', 'array', 'min:1', new AssignableRoles($this->user())],
            'roles.*' => ['string', 'distinct'],
            'uses_admin_account' => ['sometimes', 'boolean'],
            'teknisi_type' => [
                Rule::requiredIf(fn () => in_array('teknisi', (array) $this->input('roles', []), true)),
                Rule::in(['maintenance', 'psb']),
            ],
        ];
    }
}
