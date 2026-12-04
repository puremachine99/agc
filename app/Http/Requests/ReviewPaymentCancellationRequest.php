<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An admin's answer to a cancellation request: a note is optional when
 * approving, required when rejecting (the requester needs to know why).
 */
class ReviewPaymentCancellationRequest extends FormRequest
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
        return [
            'note' => [$this->routeIs('*.reject') ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Tulis alasan penolakan supaya pengaju tahu kenapa pembayarannya tetap tercatat.',
        ];
    }
}
