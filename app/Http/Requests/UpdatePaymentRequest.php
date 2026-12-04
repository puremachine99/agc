<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentRequest extends FormRequest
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
            'method' => ['required', 'in:cash,transfer'],
            'held_by' => ['sometimes', 'in:collector,admin'],
            'collector_id' => ['nullable', 'integer', 'exists:users,id'],
            'reference' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
        ];
    }
}
