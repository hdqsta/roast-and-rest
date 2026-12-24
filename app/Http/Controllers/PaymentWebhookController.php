<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Order\OrderStateMachine;
use App\Services\Payment\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PaymentWebhookController extends Controller
{
    /**
     * Gateways that genuinely push signed callbacks. Manual QRIS is deliberately
     * excluded: it settles through cashier confirmation, never through a webhook.
     *
     * @var list<string>
     */
    private const WEBHOOK_GATEWAYS = ['midtrans', 'xendit'];

    /**
     * Handle incoming payment gateway webhooks with signature check and idempotency deduplication.
     */
    public function handle(
        Request $request,
        string $gateway,
        PaymentManager $paymentManager,
        OrderStateMachine $stateMachine
    ): JsonResponse {
        if (! in_array($gateway, self::WEBHOOK_GATEWAYS, true)) {
            Log::warning("Rejected webhook for gateway without callback support [{$gateway}]", [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Unsupported gateway'], 404);
        }

        try {
            $driver = $paymentManager->gateway($gateway);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => 'Unsupported gateway'], 400);
        }

        $notification = $driver->parseWebhook($request);

        // Verify webhook authenticity
        if (! $notification->signatureValid) {
            Log::warning("Payment webhook signature invalid for [{$gateway}]", [
                'ip' => $request->ip(),
                'ref' => Str::limit($notification->providerRef, 50),
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        // Find payment by provider_ref or related order number
        $payment = Payment::where('provider_ref', $notification->providerRef)
            ->orWhereHas('order', function ($q) use ($notification): void {
                $q->where('order_number', $notification->providerRef);
            })
            ->latest()
            ->first();

        // Not recorded as an event, so the gateway's retry is processed once the payment exists.
        if (! $payment) {
            Log::warning("Payment not found for provider ref: {$notification->providerRef}");

            return response()->json(['status' => 'payment_not_found'], 404);
        }

        return DB::transaction(function () use ($payment, $notification, $stateMachine): JsonResponse {
            // Two deliveries of the same event queue here, so the second one sees the first.
            Order::query()->lockForUpdate()->findOrFail($payment->order_id);

            // Idempotency check: has this event already been processed?
            if (PaymentEvent::where('dedupe_key', $notification->dedupeKey)->exists()) {
                return response()->json([
                    'status' => 'already_processed',
                    'dedupe_key' => $notification->dedupeKey,
                ], 200);
            }

            PaymentEvent::create([
                'payment_id' => $payment->id,
                'gateway' => $notification->gateway,
                'dedupe_key' => $notification->dedupeKey,
                'payload' => $notification->payload,
                'signature_valid' => true,
                'processed_at' => now(),
            ]);

            if ($notification->status === PaymentStatus::Paid) {
                // 200, not an error: the event is recorded and a retry would carry the same amount.
                if (! $stateMachine->settleFromGateway($payment, $notification->amount)) {
                    return response()->json(['status' => 'amount_mismatch'], 200);
                }
            } elseif (in_array($notification->status, [PaymentStatus::Expired, PaymentStatus::Failed], true)) {
                $stateMachine->closeFromGateway($payment, $notification->status);
            } elseif ($notification->status === PaymentStatus::Refunded) {
                $stateMachine->refundFromGateway($payment, $notification->partialRefund);
            }

            return response()->json(['status' => 'success'], 200);
        });
    }
}
