<?php

namespace App\Services\PaymentGateways;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to the Midtrans Snap REST API directly (no SDK dependency). This
 * is the only class in the app that knows anything Midtrans-specific —
 * everything else depends on the PaymentGateway contract instead.
 */
class MidtransGateway implements PaymentGateway
{
    public function charge(Invoice $invoice): PaymentChargeResult
    {
        throw_if($this->serverKey() === '', RuntimeException::class, 'Midtrans server key belum diatur (MIDTRANS_SERVER_KEY di .env).');

        $orderId = 'INV-'.$invoice->id.'-'.now()->timestamp;

        $response = Http::withBasicAuth($this->serverKey(), '')
            ->acceptJson()
            ->post($this->snapUrl(), [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => (int) $invoice->amount,
                ],
                'customer_details' => [
                    'first_name' => $invoice->client->name,
                    'email' => $invoice->client->email,
                    'phone' => $invoice->client->phone,
                ],
                ...$this->paymentOptions(),
            ])
            ->throw();

        $token = $response->json('token');
        $redirectUrl = $response->json('redirect_url');

        if (! $token || ! $redirectUrl) {
            throw new RuntimeException('Midtrans did not return a snap token/redirect url.');
        }

        $invoice->update([
            'gateway_order_id' => $orderId,
            'gateway_token' => $token,
            'status' => 'pending',
        ]);

        return new PaymentChargeResult($orderId, $token, $redirectUrl);
    }

    public function handleWebhook(Request $request): PaymentWebhookResult
    {
        $orderId = (string) $request->input('order_id');
        $statusCode = (string) $request->input('status_code');
        $grossAmount = (string) $request->input('gross_amount');
        $signatureKey = (string) $request->input('signature_key');

        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$this->serverKey());

        abort_unless(hash_equals($expectedSignature, $signatureKey), 403, 'Invalid Midtrans signature.');

        $transactionStatus = $request->input('transaction_status');

        $status = match ($transactionStatus) {
            'capture', 'settlement' => 'paid',
            'pending' => 'pending',
            default => 'failed',
        };

        return new PaymentWebhookResult(
            orderId: $orderId,
            status: $status,
            paidAt: $status === 'paid' ? Carbon::now() : null,
        );
    }

    /**
     * Limit the Snap page to the configured methods (QRIS + VA by default)
     * and give the link an expiry, so stale VA numbers / QR codes die.
     *
     * @return array{enabled_payments?: list<string>, expiry?: array{start_time: string, unit: string, duration: int}}
     */
    private function paymentOptions(): array
    {
        $options = [];
        $methods = config('services.midtrans.enabled_payments', []);
        $expiryHours = (int) config('services.midtrans.expiry_hours', 0);

        if (is_array($methods) && $methods !== []) {
            $options['enabled_payments'] = array_values($methods);
        }

        if ($expiryHours > 0) {
            $options['expiry'] = [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit' => 'hours',
                'duration' => $expiryHours,
            ];
        }

        return $options;
    }

    private function serverKey(): string
    {
        return (string) config('services.midtrans.server_key');
    }

    private function snapUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    }
}
