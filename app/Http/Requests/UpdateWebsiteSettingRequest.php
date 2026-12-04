<?php

namespace App\Http\Requests;

use App\Services\WebsiteContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWebsiteSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept a WhatsApp number written as 0812…, +62 812… or 62812… and
     * store it as digits starting with the 62 country code (for wa.me links).
     */
    protected function prepareForValidation(): void
    {
        $digits = preg_replace('/\D/', '', (string) $this->input('whatsapp'));

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        $this->merge(['whatsapp' => $digits]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'whatsapp' => ['required', 'regex:/^62\d{8,13}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'service_area' => ['required', 'string', 'max:150'],
            'hours_days' => ['required', 'string', 'max:100'],
            'hours_time' => ['required', 'string', 'max:100'],
            'hero_title' => ['required', 'string', 'max:120'],
            'hero_subtitle' => ['required', 'string', 'max:400'],
            'about_title' => ['required', 'string', 'max:120'],
            'about_body' => ['required', 'string', 'max:1500'],
        ];

        // SVG is left out on purpose: it is served from our own domain and
        // can carry scripts.
        $rules['app_name'] = ['nullable', 'string', 'max:60'];
        $rules['app_logo'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
        $rules['remove_app_logo'] = ['nullable', 'boolean'];

        foreach (array_keys(WebsiteContent::IMAGE_FIELDS) as $field) {
            $rules[$field] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];
            $rules["remove_{$field}"] = ['nullable', 'boolean'];
        }

        $rules['landing_packages_submitted'] = ['nullable', 'boolean'];
        $rules['landing_package_ids'] = ['nullable', 'array'];
        $rules['landing_package_ids.*'] = ['integer'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890.',
        ];
    }
}
