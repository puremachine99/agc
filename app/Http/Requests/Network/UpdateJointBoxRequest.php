<?php

namespace App\Http\Requests\Network;

class UpdateJointBoxRequest extends StoreJointBoxRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['odc_id']);

        return $rules;
    }
}
