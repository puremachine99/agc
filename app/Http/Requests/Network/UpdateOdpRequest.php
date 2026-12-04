<?php

namespace App\Http\Requests\Network;

use App\Rules\FeedOutputAvailable;
use App\Rules\ValidSplitterChain;
use App\Services\SplitterChain;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOdpRequest extends FormRequest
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
            'odc_id' => ['required', 'integer', 'exists:odcs,id'],
            'parent_odp_id' => ['nullable', 'integer', 'exists:odps,id', 'not_in:'.$this->route('odp')?->id],
            'code' => ['required', 'string', 'max:50', Rule::unique('odps', 'code')->ignore($this->route('odp'))],
            'name' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'capacity_ports' => ['required', 'integer', 'min:1'],
            'splitter_ratio' => ['nullable', 'string', Rule::in(config('pon.splitter_ratio_options'))],
            'splitter_plc' => ['nullable', 'string', Rule::in(config('pon.splitter_plc_options'))],
            'splitters' => ['sometimes', 'nullable', 'array', 'max:20', new ValidSplitterChain],
            'splitters.*.key' => ['required', 'string'],
            'splitters.*.ratio' => ['required', 'string'],
            'splitters.*.from' => ['nullable', 'string'],
            'feed_output' => ['nullable', 'string', 'regex:'.SplitterChain::OUTPUT_PATTERN, new FeedOutputAvailable(
                feederOdcId: $this->integer('odc_id') ?: null,
                feederOdpId: $this->integer('parent_odp_id') ?: null,
                ignoreOdp: $this->route('odp'),
            )],
            'feeder_cable_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'connector_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20'],
            'splice_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }
}
