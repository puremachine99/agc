<?php

namespace App\Http\Requests;

use App\Models\PaymentAccount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PayInvoiceCashRequest extends FormRequest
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
            // Transfer = the client paid into the collector's own account.
            'method' => ['nullable', 'in:cash,transfer'],
            'reference' => ['nullable', 'string', 'max:255'],
            // A saved account to pick, or a new one saved along with the payment.
            'payment_account_id' => [
                Rule::requiredIf(fn (): bool => $this->input('method') === 'transfer' && ! $this->filled('new_account.bank')),
                'nullable',
                'integer',
                Rule::exists('payment_accounts', 'id')->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->where(fn ($query) => $query
                        ->where('owner_type', PaymentAccount::OWNER_ADMIN)
                        ->orWhere(fn ($query) => $query
                            ->where('owner_type', PaymentAccount::OWNER_COLLECTOR)
                            ->where('user_id', $this->user()->id)))),
            ],
            'new_account' => ['nullable', 'array'],
            'new_account.owner_type' => ['nullable', 'in:admin,collector'],
            'new_account.bank' => ['required_with:new_account', 'string', 'max:100'],
            'new_account.account_number' => ['required_with:new_account', 'string', 'max:50'],
            'new_account.account_name' => ['required_with:new_account', 'string', 'max:150'],
            'proof' => ['required_if:method,transfer', 'nullable', 'file', 'image', 'max:5120'],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'items.*.period_month' => ['required_without:items.*.invoice_id', 'integer', 'between:1,12'],
            'items.*.period_year' => ['required_without:items.*.invoice_id', 'integer', 'min:2000'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment_account_id.required' => 'Pilih rekening tujuan transfer.',
            'payment_account_id.exists' => 'Rekening tujuan tidak tersedia.',
            'new_account.bank.required_with' => 'Isi nama bank tujuan transfer.',
            'new_account.account_number.required_with' => 'Isi nomor rekening tujuan transfer.',
            'new_account.account_name.required_with' => 'Isi nama pemilik rekening tujuan.',
            'proof.required_if' => 'Unggah foto/screenshot bukti transfer.',
            'proof.image' => 'Bukti transfer harus berupa gambar.',
            'proof.max' => 'Ukuran bukti transfer maksimal 5 MB.',
        ];
    }

    /**
     * Only whoever manages payments may add an account of the office.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('new_account.owner_type') === 'admin' && ! $this->user()->can('payments.update')) {
                    $validator->errors()->add('new_account.owner_type', 'Anda tidak boleh menambah rekening admin.');
                }
            },
        ];
    }
}
