<?php

namespace App\Http\Requests;

use App\Models\Client;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * A year to bill, and optionally one month of it (no month = the whole
 * year). Any year from the first client's installation up to this year can
 * be billed; each client is only billed for months after their own
 * installation, and never twice for the same month.
 */
class GenerateMonthlyInvoicesRequest extends FormRequest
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
            'year' => ['required', 'integer', Rule::in(self::availableYears())],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'year.in' => 'Tagihan hanya bisa dibuat dari tahun pemasangan client pertama sampai tahun ini.',
        ];
    }

    /**
     * From this year back to the year the first client was installed,
     * newest first.
     *
     * @return list<int>
     */
    public static function availableYears(): array
    {
        $thisYear = Carbon::now()->year;
        $firstJoined = Client::query()->min('joined_at');
        $firstYear = $firstJoined ? min($thisYear, Carbon::parse($firstJoined)->year) : $thisYear;

        return range($thisYear, $firstYear);
    }

    public function year(): int
    {
        return (int) $this->validated('year');
    }

    public function month(): ?int
    {
        $month = $this->validated('month');

        return $month === null ? null : (int) $month;
    }
}
