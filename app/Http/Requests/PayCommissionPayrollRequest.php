<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class PayCommissionPayrollRequest extends FormRequest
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
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => [
                'required',
                'integer',
                'between:1,12',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $period = Carbon::create((int) $this->input('year'), (int) $value, 1);

                    if ($period->isAfter(Carbon::now()->startOfMonth())) {
                        $fail('Payroll untuk bulan yang belum berjalan tidak bisa dibayar.');
                    }
                },
            ],
            'sales_ids' => ['required', 'array', 'min:1'],
            'sales_ids.*' => ['integer', 'distinct', 'exists:sales,id'],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sales_ids.required' => 'Pilih minimal satu sales.',
        ];
    }
}
