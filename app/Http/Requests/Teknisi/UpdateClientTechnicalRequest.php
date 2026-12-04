<?php

namespace App\Http\Requests\Teknisi;

use App\Models\Odp;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateClientTechnicalRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A teknisi only ever touches a client's technical fields here — never
     * sales/package/billing data, which stay admin/sales concerns.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'odp_id' => [
                'nullable', 'integer', 'exists:odps,id',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $odp = Odp::withCount(['clients' => fn ($query) => $query->where('id', '!=', $this->route('client')?->id)])->find($value);

                    if ($odp && $odp->clients_count >= $odp->capacity_ports) {
                        $fail('ODP yang dipilih sudah penuh, pilih ODP lain.');
                    }
                },
            ],
            'router_ip' => ['nullable', 'string', 'max:255'],
        ];
    }
}
