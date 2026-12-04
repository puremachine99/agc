<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Set the same amount and/or due date on several invoices at once. Each
 * field is optional — a field left empty keeps every invoice's own value —
 * but at least one must be given.
 */
class BulkUpdateInvoicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'invoice_ids' => ['required', 'array', 'min:1', 'max:500'],
            'invoice_ids.*' => ['integer', 'distinct'],
            'amount' => ['nullable', 'required_without:due_date', 'numeric', 'min:0', 'max:100000000'],
            'due_date' => ['nullable', 'required_without:amount', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'invoice_ids.required' => 'Pilih minimal satu invoice.',
            'amount.required_without' => 'Isi jumlah atau jatuh tempo yang mau diubah.',
            'due_date.required_without' => 'Isi jumlah atau jatuh tempo yang mau diubah.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amount' => 'jumlah',
            'due_date' => 'jatuh tempo',
        ];
    }
}
