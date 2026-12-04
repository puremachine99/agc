<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $sales = $this->route('sale');

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'regex:/^[0-9]{5,30}$/'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'parent_sales_id' => [
                'nullable',
                'integer',
                Rule::exists('sales', 'id')->whereNull('parent_sales_id'),
                Rule::notIn([$sales?->id]),
                function ($attribute, $value, $fail) use ($sales) {
                    if ($value && $sales && $sales->childSales()->exists()) {
                        $fail('Sales ini sudah punya referral sendiri, tidak bisa dijadikan referral dari sales lain.');
                    }
                },
            ],
        ];
    }

    /**
     * Account numbers are typed with spaces or dashes; keep the digits.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('bank_account_number')) {
            $this->merge(['bank_account_number' => preg_replace('/[\s.\-]/', '', (string) $this->input('bank_account_number'))]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bank_account_number.regex' => 'Nomor rekening hanya boleh berisi angka (5–30 digit).',
        ];
    }
}
