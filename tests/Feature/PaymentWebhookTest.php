<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_midtrans_webhook_processes_paid_settlement_and_confirms_order(): void
    {
        config(['payment.midtrans.server_key' => 'SB-Mid-server-TESTKEY123']);

        $table = Table::factory()->create();
        $order = Order::factory()->create([
            'order_number' => 'ORD-MIDTRANS-001',
            'table_id' => $table->id,
            'total_amount' => 45000,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'provider_ref' => 'MID-TX-998877',
            'amount' => 45000,
            'status' => PaymentStatus::Pending,
        ]);

        $serverKey = 'SB-Mid-server-TESTKEY123';
        $orderId = 'ORD-MIDTRANS-001';
        $statusCode = '200';
        $grossAmount = '45000.00';
        $signature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        $payload = [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
            'transaction_id' => 'MID-TX-998877',
        ];

        $response = $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), $payload);
        $response->assertOk()
            ->assertJson(['status' => 'success']);

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertNotNull($payment->paid_at);

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);

        // Check PaymentEvent idempotency record
        $this->assertDatabaseHas('payment_events', [
            'payment_id' => $payment->id,
            'gateway' => 'midtrans',
            'signature_valid' => true,
        ]);
    }

    public function test_midtrans_webhook_rejects_invalid_signature(): void
    {
        config(['payment.midtrans.server_key' => 'SB-Mid-server-TESTKEY123']);

        $payload = [
            'order_id' => 'ORD-FAKE-001',
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'signature_key' => 'invalid-signature-hash',
            'transaction_status' => 'settlement',
        ];

        $response = $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), $payload);
        $response->assertStatus(401)
            ->assertJson(['error' => 'Invalid signature']);
    }

    public function test_midtrans_webhook_is_idempotent_on_duplicate_delivery(): void
    {
        config(['payment.midtrans.server_key' => 'SB-Mid-server-TESTKEY123']);

        $table = Table::factory()->create();
        $order = Order::factory()->create(['order_number' => 'ORD-DUP-001', 'table_id' => $table->id, 'total_amount' => 20000]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'provider_ref' => 'TX-DUP-1',
            'amount' => 20000,
            'status' => PaymentStatus::Pending,
        ]);

        $serverKey = 'SB-Mid-server-TESTKEY123';
        $orderId = 'ORD-DUP-001';
        $statusCode = '200';
        $grossAmount = '20000.00';
        $signature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        $payload = [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
            'transaction_id' => 'TX-DUP-1',
        ];

        // First delivery: success
        $res1 = $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), $payload);
        $res1->assertOk()->assertJson(['status' => 'success']);

        // Duplicate delivery: returns already_processed without re-processing
        $res2 = $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), $payload);
        $res2->assertOk()->assertJson(['status' => 'already_processed']);

        // Only 1 event record in DB
        $this->assertSame(1, PaymentEvent::count());
    }

    public function test_webhook_sets_needs_review_when_cancelled_order_receives_payment(): void
    {
        config(['payment.midtrans.server_key' => 'KEY123']);

        $table = Table::factory()->create();
        // Order was already cancelled due to timeout
        $order = Order::factory()->create([
            'order_number' => 'ORD-LATE-001',
            'table_id' => $table->id,
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Expired,
            'needs_review' => false,
            'total_amount' => 50000,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'provider_ref' => 'TX-LATE-1',
            'amount' => 50000,
            'status' => PaymentStatus::Pending,
        ]);

        $signature = hash('sha512', 'ORD-LATE-001'.'200'.'50000.00'.'KEY123');

        $payload = [
            'order_id' => 'ORD-LATE-001',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
            'transaction_id' => 'TX-LATE-1',
        ];

        $response = $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), $payload);
        $response->assertOk();

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Cancelled, $order->order_status); // Not resurrected
        $this->assertTrue($order->needs_review); // Flagged for cashier review!
    }

    public function test_midtrans_webhook_is_rejected_when_server_key_is_not_configured(): void
    {
        config(['payment.midtrans.server_key' => '']);

        $table = Table::factory()->create();
        $order = Order::factory()->create([
            'order_number' => 'ORD-NOKEY-001',
            'table_id' => $table->id,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'provider_ref' => 'TX-NOKEY-1',
            'amount' => 20000,
            'status' => PaymentStatus::Pending,
        ]);

        // A forger can only guess an empty server key, so this must not pass.
        $forgedSignature = hash('sha512', 'ORD-NOKEY-001'.'200'.'20000.00'.'');

        $response = $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), [
            'order_id' => 'ORD-NOKEY-001',
            'status_code' => '200',
            'gross_amount' => '20000.00',
            'signature_key' => $forgedSignature,
            'transaction_status' => 'settlement',
            'transaction_id' => 'TX-NOKEY-1',
        ]);

        $response->assertStatus(401)->assertJson(['error' => 'Invalid signature']);

        $payment->refresh();
        $this->assertSame(PaymentStatus::Pending, $payment->status);

        $order->refresh();
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertDatabaseCount('payment_events', 0);
    }

    public function test_xendit_webhook_is_rejected_when_callback_token_is_not_configured(): void
    {
        config(['payment.xendit.webhook_token' => '']);

        $table = Table::factory()->create();
        $order = Order::factory()->create([
            'order_number' => 'ORD-XNOKEY-001',
            'table_id' => $table->id,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'xendit',
            'provider_ref' => 'qr_xendit_nokey',
            'amount' => 30000,
            'status' => PaymentStatus::Pending,
        ]);

        $response = $this->postJson(route('api.webhooks.payment', ['gateway' => 'xendit']), [
            'event' => 'qr.payment',
            'api_version' => '2022-07-31',
            'data' => [
                'id' => 'qrpy_qr_xendit_nokey',
                'amount' => 30000,
                'status' => 'SUCCEEDED',
                'qr_id' => 'qr_xendit_nokey',
                'reference_id' => 'ORD-XNOKEY-001',
            ],
        ]);

        $response->assertStatus(401)->assertJson(['error' => 'Invalid signature']);

        $order->refresh();
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertDatabaseCount('payment_events', 0);
    }

    public function test_xendit_webhook_processes_paid_status(): void
    {
        config(['payment.xendit.webhook_token' => 'xendit-test-token-456']);

        $table = Table::factory()->create();
        $order = Order::factory()->create([
            'order_number' => 'ORD-XENDIT-001',
            'total_amount' => 35000,
            'table_id' => $table->id,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'xendit',
            'provider_ref' => 'qr_xendit_12345',
            'amount' => 35000,
            'status' => PaymentStatus::Pending,
        ]);

        $payload = [
            'event' => 'qr.payment',
            'api_version' => '2022-07-31',
            'data' => [
                'id' => 'qrpy_qr_xendit_12345',
                'amount' => 35000,
                'status' => 'SUCCEEDED',
                'qr_id' => 'qr_xendit_12345',
                'reference_id' => 'ORD-XENDIT-001',
            ],
        ];

        $response = $this->withHeaders([
            'x-callback-token' => 'xendit-test-token-456',
        ])->postJson(route('api.webhooks.payment', ['gateway' => 'xendit']), $payload);

        $response->assertOk()->assertJson(['status' => 'success']);

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
    }

    public function test_every_xendit_payment_is_its_own_event(): void
    {
        config(['payment.xendit.webhook_token' => 'TOKEN']);

        foreach (['qr_A', 'qr_B'] as $qrId) {
            $payment = Payment::factory()->create([
                'order_id' => Order::factory()->create(['total_amount' => 35000])->id,
                'gateway' => 'xendit',
                'provider_ref' => $qrId,
                'amount' => 35000,
            ]);

            $this->withHeaders(['x-callback-token' => 'TOKEN'])
                ->postJson(route('api.webhooks.payment', ['gateway' => 'xendit']), [
                    'event' => 'qr.payment',
                    'data' => ['id' => "qrpy_{$qrId}", 'amount' => 35000, 'status' => 'SUCCEEDED', 'qr_id' => $qrId],
                ])->assertOk()->assertJson(['status' => 'success']);

            $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        }
    }

    public function test_malformed_webhook_fields_are_rejected_instead_of_crashing(): void
    {
        config(['payment.midtrans.server_key' => 'KEY', 'payment.xendit.webhook_token' => 'TOKEN']);

        $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), ['order_id' => ['x']])->assertUnauthorized();
        $this->postJson(route('api.webhooks.payment', ['gateway' => 'xendit']), ['data' => ['qr_id' => ['x']]])->assertUnauthorized();
        $this->postJson(route('api.webhooks.payment', ['gateway' => 'xendit']), ['data' => 'x'])->assertUnauthorized();
    }

    public function test_rejected_webhook_does_not_write_its_body_to_the_log(): void
    {
        config(['payment.midtrans.server_key' => 'KEY']);
        Log::spy();

        $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), [
            'order_id' => str_repeat('A', 5000),
            'junk' => str_repeat('B', 5000),
        ])->assertUnauthorized();

        Log::shouldHaveReceived('warning')->once()
            ->withArgs(fn (string $message, array $context): bool => strlen($message.json_encode($context)) < 300);
    }

    public function test_webhook_endpoint_is_rate_limited(): void
    {
        $url = route('api.webhooks.payment', ['gateway' => 'midtrans']);

        for ($i = 0; $i < 120; $i++) {
            $this->postJson($url)->assertUnauthorized();
        }

        $this->postJson($url)->assertTooManyRequests();
    }
}
