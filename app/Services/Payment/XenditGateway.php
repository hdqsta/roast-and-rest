<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class XenditGateway implements PaymentGateway
{
    protected string $secretKey;

    protected string $webhookToken;

    public function __construct()
    {
        $this->secretKey = (string) config('payment.xendit.secret_key', '');
        $this->webhookToken = (string) config('payment.xendit.webhook_token', '');
    }

    private function api(): PendingRequest
    {
        return Http::withBasicAuth($this->secretKey, '')
            ->withHeaders(['api-version' => '2022-07-31'])
            ->timeout(10);
    }

    public function createPayment(Order $order): PaymentIntent
    {
        $providerRef = $order->order_number;
        $expiresAt = $order->expires_at ?? now()->addMinutes(config('payment.expiry_minutes', 15));

        if (empty($this->secretKey)) {
            $qrData = url("/order/{$order->public_token}");

            return new PaymentIntent(
                gateway: 'xendit',
                amount: $order->total_amount,
                status: PaymentStatus::Pending,
                providerRef: $providerRef,
                qrString: $qrData,
                qrUrl: null,
                expiresAt: $expiresAt,
                rawResponse: ['mode' => 'sandbox_mock', 'reference_id' => $providerRef]
            );
        }

        $response = $this->api()->post('https://api.xendit.co/qr_codes', [
            'reference_id' => $providerRef,
            'type' => 'DYNAMIC',
            'currency' => 'IDR',
            'amount' => $order->total_amount,
            'expires_at' => $expiresAt->toIso8601ZuluString(),
        ]);

        $body = $response->json() ?? [];
        $qrString = $body['qr_string'] ?? '';
        if ($qrString === '') {
            throw new RequestException($response);
        }

        // The QR image is rendered locally from qr_string (App\Support\QrCode).
        $qrUrl = null;

        return new PaymentIntent(
            gateway: 'xendit',
            amount: $order->total_amount,
            status: PaymentStatus::Pending,
            providerRef: $body['id'] ?? $providerRef,
            qrString: $qrString,
            qrUrl: $qrUrl,
            expiresAt: $expiresAt,
            rawResponse: $body
        );
    }

    public function parseWebhook(Request $request): PaymentNotification
    {
        $token = (string) $request->header('x-callback-token', '');

        // Fail closed: without a configured callback token there is no way to
        // tell a genuine Xendit callback from a forged one, so reject them all.
        $signatureValid = $this->webhookToken !== ''
            && hash_equals($this->webhookToken, $token);

        $input = $request->input('data');
        $data = array_filter(is_array($input) ? $input : [], is_scalar(...));
        $qrId = (string) ($data['qr_id'] ?? '');
        $statusStr = (string) ($data['status'] ?? '');

        // Only a successful payment changes an order. After a failed attempt the QR can still be paid.
        $status = $request->input('event') === 'qr.payment' && $statusStr === 'SUCCEEDED'
            ? PaymentStatus::Paid
            : PaymentStatus::Pending;

        $dedupeKey = 'xendit_'.($data['id'] ?? '')."_{$statusStr}";

        return new PaymentNotification(
            gateway: 'xendit',
            providerRef: $qrId ?: (string) ($data['reference_id'] ?? ''),
            amount: (int) ($data['amount'] ?? 0),
            status: $status,
            dedupeKey: $dedupeKey,
            payload: $request->all(),
            signatureValid: $signatureValid
        );
    }

    public function fetchStatus(Payment $payment): PaymentNotification
    {
        $ref = $payment->provider_ref;

        if (empty($this->secretKey)) {
            return new PaymentNotification(
                gateway: 'xendit',
                providerRef: $ref,
                amount: $payment->amount,
                status: $payment->status,
                dedupeKey: "xendit_fetch_{$ref}_{$payment->status->value}",
                payload: ['status' => $payment->status->value],
                signatureValid: true
            );
        }

        // The QR code itself is only ever ACTIVE or INACTIVE; its payments say whether money came in.
        $body = $this->api()->get("https://api.xendit.co/qr_codes/{$ref}/payments")->json() ?? [];
        $paid = collect($body['data'] ?? [])->firstWhere('status', 'SUCCEEDED');
        $status = $paid ? PaymentStatus::Paid : $payment->status;

        return new PaymentNotification(
            gateway: 'xendit',
            providerRef: $ref,
            amount: (int) ($paid['amount'] ?? 0),
            status: $status,
            dedupeKey: "xendit_fetch_{$ref}_{$status->value}",
            payload: $body,
            signatureValid: true
        );
    }
}
