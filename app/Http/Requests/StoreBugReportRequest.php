<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBugReportRequest extends FormRequest
{
    /**
     * Every logged-in staff user may report an error.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The user only fills in `screenshot` and `note`; the rest is captured
     * by the browser automatically.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'screenshot' => ['required', 'file', 'image', 'max:10240'],
            'note' => ['required', 'string', 'max:2000'],
            'url' => ['required', 'string', 'max:2000'],
            'page_component' => ['nullable', 'string', 'max:255'],
            'client_context' => ['nullable', 'json', 'max:30000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'screenshot.required' => 'Screenshot wajib dilampirkan.',
            'screenshot.image' => 'Screenshot harus berupa gambar.',
            'screenshot.max' => 'Ukuran screenshot maksimal 10 MB.',
            'note.required' => 'Tulis catatan error-nya.',
        ];
    }
}
