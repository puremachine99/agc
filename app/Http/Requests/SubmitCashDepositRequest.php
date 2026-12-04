<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SubmitCashDepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A transfer setoran must come with its proof; cash handed over in
     * person may come without one.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_ids' => ['required', 'array', 'min:1', 'max:500'],
            'payment_ids.*' => ['integer', 'distinct'],
            'method' => ['required', 'in:transfer,cash'],
            'expected_total' => ['required', 'numeric', 'min:0.01'],
            'proof' => ['required_if:method,transfer', 'nullable', 'file', 'image', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment_ids.required' => 'Pilih minimal satu pembayaran yang disetor.',
            'proof.required_if' => 'Unggah foto/screenshot bukti transfer.',
            'proof.image' => 'Bukti transfer harus berupa gambar.',
            'proof.max' => 'Ukuran bukti transfer maksimal 5 MB.',
        ];
    }
}
