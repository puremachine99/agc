<?php

namespace App\Http\Requests\Teknisi;

use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\WorkOrder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only users with `work_orders.assign` may reassign a work order's client, teknisi pair, type, or
     * planned route; a teknisi's submission always keeps the values the admin
     * assigned. The ODP/port stay editable for the teknisi only when the
     * admin left them empty.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()?->can('work_orders.assign')) {
            return;
        }

        /** @var WorkOrder $workOrder */
        $workOrder = $this->route('work_order');

        $this->merge([
            'client_id' => $workOrder->client_id,
            'teknisi_id' => $workOrder->teknisi_id,
            'partner_teknisi_id' => $workOrder->partner_teknisi_id,
            'type' => $workOrder->type,
            'planned_cable_m' => $workOrder->planned_cable_m,
            'labor_cost' => $workOrder->labor_cost,
            'route_latitude' => $workOrder->route_latitude,
            'route_longitude' => $workOrder->route_longitude,
            'route_note' => $workOrder->route_note,
        ]);

        $plannedRoute = $workOrder->detail;

        if ($plannedRoute?->odp_id) {
            $this->merge(['odp_id' => $plannedRoute->odp_id]);
        }

        if ($plannedRoute?->port_number) {
            $this->merge(['port_number' => $plannedRoute->port_number]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required_unless:type,jaringan', 'nullable', 'integer', 'exists:clients,id'],
            'teknisi_id' => ['nullable', 'integer', 'exists:teknisi,id'],
            'partner_teknisi_id' => ['nullable', 'integer', 'exists:teknisi,id'],
            'type' => ['required', Rule::in(WorkOrder::TYPES)],
            'status' => ['required', Rule::in(['pending', 'in_progress', 'awaiting_approval', 'completed', 'cancelled'])],
            'scheduled_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'planned_cable_m' => ['nullable', 'numeric', 'min:0', 'max:20000'],
            'labor_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'route_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:route_longitude'],
            'route_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:route_latitude'],
            'route_note' => ['nullable', 'string', 'max:2000'],
            'items' => ['nullable', 'array', 'max:30'],
            'items.*.damage_item_id' => ['required', 'integer', Rule::exists('damage_items', 'id')->where('is_active', true)],
            'odp_id' => ['nullable', 'integer', 'exists:odps,id'],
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
                        ->when(
                            $this->input('client_id'),
                            fn ($query, $clientId) => $query->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', '!=', $clientId)),
                        )
                        ->exists();

                    if ($taken) {
                        $fail('Port ini sudah dipakai client lain di ODP tersebut.');
                    }
                },
            ],
            'package_id' => ['nullable', 'integer', Rule::exists('packages', 'id')->where('is_active', true)],
            'router_ip' => ['nullable', 'string', 'max:255'],
            'modem_sn' => ['nullable', 'string', 'max:255'],
            'power_redaman' => ['nullable', 'numeric', 'between:-60,10'],
            'cable_used_m' => ['nullable', 'numeric', 'min:0', 'max:20000'],
            'foto' => ['nullable', 'file', 'image', 'max:5120'],
        ];
    }
}
