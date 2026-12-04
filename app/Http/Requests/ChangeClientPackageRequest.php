<?php

namespace App\Http\Requests;

use App\Models\Client;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ChangeClientPackageRequest extends FormRequest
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
            'package_id' => [
                'required',
                'integer',
                'exists:packages,id',
                function ($attribute, $value, $fail) {
                    $client = $this->route('client');

                    if ($client instanceof Client && (int) $value === $client->package_id) {
                        $fail('Client sudah menggunakan paket ini.');
                    }
                },
            ],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
