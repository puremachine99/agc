<?php

namespace App\Http\Requests\Network;

use Illuminate\Foundation\Http\FormRequest;

class SimulateClientRequest extends FormRequest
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
            'port_number' => ['required', 'integer', 'min:1', 'max:256'],
            'cable_m' => ['nullable', 'numeric', 'min:0', 'max:20000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'port_number' => 'nomor port',
            'cable_m' => 'panjang kabel drop',
        ];
    }
}
