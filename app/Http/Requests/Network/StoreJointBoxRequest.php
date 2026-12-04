<?php

namespace App\Http\Requests\Network;

use App\Models\JointBox;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJointBoxRequest extends FormRequest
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
        $colors = array_keys(JointBox::FIBER_COLORS);

        return [
            'odc_id' => ['required', 'integer', 'exists:odcs,id', 'unique:joint_boxes,odc_id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'core_count' => ['required', 'integer', Rule::in(JointBox::CORE_COUNTS)],
            'cable_color' => ['nullable', 'string', Rule::in($colors)],
            'core_colors' => ['nullable', 'array', 'max:'.count($colors)],
            'core_colors.*' => ['string', 'distinct', Rule::in($colors)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'odc_id.unique' => 'ODC ini sudah punya JB.',
        ];
    }
}
