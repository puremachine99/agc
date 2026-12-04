<?php

namespace App\Http\Requests;

use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Sales;
use App\Rules\PackageAvailableToSales;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClientRequest extends FormRequest
{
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
            'sales_id' => ['required', 'integer', 'exists:sales,id'],
            'package_id' => ['nullable', 'integer', 'exists:packages,id', new PackageAvailableToSales(Sales::find($this->input('sales_id')))],
            'odp_id' => [
                'nullable', 'integer', 'exists:odps,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $odp = Odp::withCount('clients')->find($value);

                    if ($odp && $odp->clients_count >= $odp->capacity_ports) {
                        $fail('ODP yang dipilih sudah penuh, pilih ODP lain.');
                    }
                },
            ],
            'port_number' => [
                'nullable', 'integer', 'min:1',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $odp = Odp::find($this->input('odp_id'));

                    if (! $odp) {
                        return;
                    }

                    if ($value > $odp->capacity_ports) {
                        $fail("Port melebihi kapasitas ODP ini ({$odp->capacity_ports} port).");

                        return;
                    }

                    $taken = OdpPort::where('odp_id', $odp->id)
                        ->where('port_number', $value)
                        ->exists();

                    if ($taken) {
                        $fail('Port ini sudah dipakai client lain di ODP tersebut.');
                    }
                },
            ],
            'cable_used_m' => ['nullable', 'numeric', 'min:0'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'fotos' => ['nullable', 'array', 'max:10'],
            'fotos.*' => ['file', 'image', 'max:5120'],
            'village' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'router_ip' => ['nullable', 'string', 'max:255'],
            'bandwidth_source_id' => ['nullable', 'integer', 'exists:bandwidth_sources,id'],
            'modem_sn' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['pending_installation', 'active', 'inactive', 'suspended'])],
            'joined_at' => ['required', 'date'],
        ];
    }
}
