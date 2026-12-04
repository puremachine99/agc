<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSalesTeamMemberRequest extends FormRequest
{
    /**
     * Only a sales who is themselves a "kepala" (no parent_sales_id) may
     * add a referral beneath them.
     */
    public function authorize(): bool
    {
        $sales = $this->user()?->sales;

        return $sales !== null && $sales->parent_sales_id === null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}
