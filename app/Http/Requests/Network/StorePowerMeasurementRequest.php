<?php

namespace App\Http\Requests\Network;

use Illuminate\Foundation\Http\FormRequest;

class StorePowerMeasurementRequest extends FormRequest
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
        return [
            'power_dbm' => ['required', 'numeric', 'between:-60,15'],
            'wavelength_nm' => ['nullable', 'integer', 'in:1310,1490,1550,1625'],
            'measured_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'power_dbm' => 'hasil ukur (dBm)',
            'wavelength_nm' => 'panjang gelombang',
            'measured_at' => 'waktu ukur',
            'notes' => 'catatan',
        ];
    }
}
