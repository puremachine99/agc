<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class RecordPaymentHistoryRequest extends FormRequest
{
    /** How far ahead a month may be paid in advance. */
    public const MAX_MONTHS_AHEAD = 24;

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
            'rows' => ['required', 'array', 'min:1', 'max:120'],
            'rows.*.paid_at' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            // Set for months paid in advance; a past month is taken from its paid date.
            'rows.*.period' => [
                'bail',
                'nullable',
                'date_format:Y-m',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $period = Carbon::createFromFormat('!Y-m', (string) $value);
                    $latest = Carbon::now()->startOfMonth()->addMonthsNoOverflow(self::MAX_MONTHS_AHEAD);

                    if ($period && $period->greaterThan($latest)) {
                        $fail('Bayar di muka paling jauh '.self::MAX_MONTHS_AHEAD.' bulan ke depan.');
                    }
                },
            ],
            'method' => ['required', 'in:cash,transfer'],
            'reference' => ['nullable', 'string', 'max:255'],
            'collector_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
