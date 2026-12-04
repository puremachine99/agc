<?php

namespace App\Http\Requests\Network;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOdpPortRequest extends FormRequest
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
            'port_number' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('odp_ports', 'port_number')
                    ->where('odp_id', $this->route('odp')?->id)
                    ->ignore($this->route('port')),
            ],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'label' => ['nullable', 'string', 'max:255'],
            'client_address' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'cable_brought_m' => ['nullable', 'numeric', 'min:0'],
            'cable_remaining_m' => ['nullable', 'numeric', 'min:0', 'lte:cable_brought_m'],
            'splice_notes' => ['nullable', 'string'],
            'foto' => ['nullable', 'file', 'image', 'max:5120'],
        ];
    }
}
