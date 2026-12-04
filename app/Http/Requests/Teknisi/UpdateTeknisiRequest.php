<?php

namespace App\Http\Requests\Teknisi;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeknisiRequest extends FormRequest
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
            'type' => ['required', Rule::in(['maintenance', 'psb'])],
            // Own staff get overtime (lembur) at most; a freelancer is paid per job.
            'employment' => ['sometimes', Rule::in(['employee', 'freelance'])],
        ];
    }
}
