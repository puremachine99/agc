<?php

namespace App\Http\Requests;

use App\Models\Client;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Sales;
use App\Rules\PackageAvailableToSales;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateClientRequest extends FormRequest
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
            'package_id' => ['nullable', 'integer', 'exists:packages,id', new PackageAvailableToSales(Sales::find($this->input('sales_id')), $this->route('client'))],
            'odp_id' => [
                'nullable', 'integer', 'exists:odps,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $odp = Odp::withCount(['clients' => fn ($query) => $query->where('id', '!=', $this->route('client')?->id)])->find($value);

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
                        ->where('client_id', '!=', $this->route('client')?->id)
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

    /**
     * A withdrawn (nonaktif) client keeps its IP router and modem serial as a
     * record, and another client may take them over. So when the client
     * comes back to active, the old values must still be free — otherwise
     * new ones have to be filled in.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $client = $this->route('client');

                if (! $client instanceof Client
                    || $client->status !== Client::STATUS_INACTIVE
                    || $this->input('status') !== Client::STATUS_ACTIVE) {
                    return;
                }

                $labels = ['router_ip' => 'IP router', 'modem_sn' => 'SN modem'];

                foreach ($labels as $field => $label) {
                    $value = trim((string) ($this->has($field) ? $this->input($field) : $client->{$field}));

                    if ($value === '') {
                        continue;
                    }

                    $holder = Client::query()
                        ->where('status', Client::STATUS_ACTIVE)
                        ->whereKeyNot($client->getKey())
                        ->whereRaw("lower(trim({$field})) = ?", [mb_strtolower($value)])
                        ->first(['id', 'name']);

                    if ($holder) {
                        $validator->errors()->add(
                            $field,
                            "{$label} {$value} sudah dipakai {$holder->name}. Isi {$label} yang baru untuk mengaktifkan kembali client ini.",
                        );
                    }
                }
            },
        ];
    }
}
