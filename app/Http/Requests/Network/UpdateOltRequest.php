<?php

namespace App\Http\Requests\Network;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOltRequest extends FormRequest
{
    public const MAX_PON_PORTS = 64;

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
            'code' => ['required', 'string', 'max:50', Rule::unique('olts', 'code')->ignore($this->route('olt'))],
            'name' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'pon_ports' => ['sometimes', 'array', 'max:'.self::MAX_PON_PORTS],
            'pon_ports.*.is_active' => ['required', 'boolean'],
            'pon_ports.*.output_power_dbm' => ['nullable', 'required_if_accepted:pon_ports.*.is_active', 'numeric', 'between:-60,20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pon_ports.*.output_power_dbm.required_if_accepted' => 'Isi power (dBm) untuk PON yang aktif.',
        ];
    }
}
