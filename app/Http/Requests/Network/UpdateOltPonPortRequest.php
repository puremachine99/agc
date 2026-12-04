<?php

namespace App\Http\Requests\Network;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOltPonPortRequest extends FormRequest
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
            'pon_number' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('olt_pon_ports', 'pon_number')
                    ->where('olt_id', $this->route('olt')?->id)
                    ->ignore($this->route('ponPort')),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'output_power_dbm' => [Rule::requiredIf(fn (): bool => $this->boolean('is_active', true)), 'nullable', 'numeric', 'between:-60,20'],
        ];
    }
}
