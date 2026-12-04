<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SyncCollectorListClientsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. Either every
     * client of a sales, or a hand-picked set of client ids, must be given.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sales_id' => ['required_without:client_ids', 'nullable', 'integer', 'exists:sales,id'],
            'client_ids' => ['required_without:sales_id', 'nullable', 'array', 'min:1'],
            'client_ids.*' => ['integer', 'exists:clients,id'],
        ];
    }
}
