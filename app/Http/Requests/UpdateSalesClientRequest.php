<?php

namespace App\Http\Requests;

use App\Rules\PackageAvailableToSales;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSalesClientRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Simplified client intake for sales/field staff — no IP, status,
     * billing, or ODP assignment; those stay admin/teknisi concerns.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'package_id' => ['required', 'integer', 'exists:packages,id', new PackageAvailableToSales($this->user()?->sales, $this->route('client'))],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'village' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'joined_at' => ['required', 'date'],
            'fotos' => ['nullable', 'array', 'max:10'],
            'fotos.*' => ['file', 'image', 'max:5120'],
        ];
    }
}
