<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCollectionAttemptRequest extends FormRequest
{
    /**
     * Whether the bill is on the user's own lists is checked in the controller.
     */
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
            'note' => ['required', 'string', 'max:1000'],
            'next_visit_on' => ['required', 'date_format:Y-m-d', 'after:today', 'before_or_equal:'.now()->addMonths(3)->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Tulis keterangan kenapa penagihan gagal.',
            'next_visit_on.required' => 'Pilih kapan ditagih lagi.',
            'next_visit_on.after' => 'Tanggal tagih ulang paling cepat besok.',
            'next_visit_on.before_or_equal' => 'Tanggal tagih ulang paling lambat 3 bulan lagi.',
        ];
    }
}
