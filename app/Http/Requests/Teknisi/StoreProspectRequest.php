<?php

namespace App\Http\Requests\Teknisi;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProspectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A prospective PSB client: name, package, house photo and location.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sales_id' => ['required', 'integer', 'exists:sales,id'],
            ...UpdateProspectRequest::prospectRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return UpdateProspectRequest::prospectMessages();
    }
}
