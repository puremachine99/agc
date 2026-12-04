<?php

namespace App\Http\Requests\Finance;

use App\Models\ExpenseCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExpenseRequest extends FormRequest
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
            'spent_at' => ['required', 'date'],
            'category' => ['required', Rule::exists('expense_categories', 'key')->where('is_active', true)],
            // Installation material and lent devices are booked against a client.
            'client_id' => [
                Rule::requiredIf(fn (): bool => in_array($this->input('category'), ExpenseCategory::perClientKeys(), true)),
                'nullable',
                'integer',
                'exists:clients,id',
            ],
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999999'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_recurring' => ['sometimes', 'boolean'],
            'receipt' => ['nullable', 'file', 'image', 'max:5120'],
            'remove_receipt' => ['nullable', 'boolean'],
        ];
    }
}
