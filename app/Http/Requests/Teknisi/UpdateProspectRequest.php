<?php

namespace App\Http\Requests\Teknisi;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProspectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::prospectRules();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function prospectRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'package_id' => ['nullable', 'integer', 'exists:packages,id'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'house_photo' => ['nullable', 'file', 'image', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function prospectMessages(): array
    {
        return [
            'house_photo.image' => 'Foto rumah harus berupa gambar.',
            'house_photo.max' => 'Ukuran foto rumah maksimal 5 MB.',
            'latitude.required_with' => 'Isi latitude dan longitude bersamaan.',
            'longitude.required_with' => 'Isi latitude dan longitude bersamaan.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::prospectMessages();
    }
}
