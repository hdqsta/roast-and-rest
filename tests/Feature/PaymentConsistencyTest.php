<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Livewire\Staff\CashierBoard;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Order\OrderStateMachine;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The scheduler, gateway webhooks and the cashier all change the same order.
 * No combination of them may lose money or hide it.
 */
class PaymentConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private const TOTAL = 33000;

    private function gatewayOrder(array $order = [], string $ref = 'TX-1'): Order
    {
        $order = Order::factory()->create(['total_amount' => self::TOTAL, ...$order]);
        Payment::factory()->create([
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'provider_ref' => $ref,
            'amount' => self::TOTAL,
        ]);

        return $order;
    }

    private function midtrans(string $orderNumber, string $status, string $code = '200', string $ref = 'TX-1'): TestResponse
    {
        config(['payment.midtrans.server_key' => 'KEY']);

        return $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), [
            'order_id' => $orderNumber,
            'status_code' => $code,
            'gross_amount' => '33000.00',
            'signature_key' => hash('sha512', $orderNumber.$code.'33000.00KEY'),
            'transaction_status' => $status,
            'transaction_id' => $ref,
        ]);
    }

    private function cashierBoard(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]))
            ->test(CashierBoard::class);
    }

    private function assertOrder(Order $order, OrderStatus $status, PaymentStatus $payment, bool $review): void
    {
        $order = $order->fresh();
        $this->assertSame($status, $order->order_status);
        $this->assertSame($payment, $order->payment_status);
        $this->assertSame($review, $order->needs_review);
    }

    private function gatewayPaymentStatus(Order $order): PaymentStatus
    {
        return $order->payments()->where('gateway', 'midtrans')->sole()->status;
    }

    // Scheduler against webhook

    public function test_order_paid_while_the_expiry_run_is_busy_stays_paid(): void
    {
        $first = $this->gatewayOrder(['expires_at' => now()->subMinute()], 'TX-A');
        $second = $this->gatewayOrder(['expires_at' => now()->subMinute()], 'TX-B');

        // The run has loaded both orders; the second one gets paid while the first is cancelled.
        $paid = false;
        Order::updated(function (Order $order) use (&$paid, $first, $second): void {
            if (! $paid && $order->is($first)) {
                $paid = true;
                $this->midtrans($second->order_number, 'settlement', ref: 'TX-B')->assertOk();
            }
        });

        $this->artisan('orders:expire-unpaid')
            ->expectsOutputToContain('Berhasil membatalkan 1 pesanan kedaluwarsa.')
            ->assertSuccessful();

        $this->assertOrder($first, OrderStatus::Cancelled, PaymentStatus::Expired, false);
        $this->assertOrder($second, OrderStatus::Confirmed, PaymentStatus::Paid, false);
    }

    public function test_a_stale_copy_cannot_cancel_a_paid_order(): void
    {
        $order = $this->gatewayOrder();
        $stale = Order::findOrFail($order->id);
        $this->midtrans($order->order_number, 'settlement');

        try {
            app(OrderStateMachine::class)->cancelOrder($stale);
            $this->fail('A paid order was cancelled.');
        } catch (DomainException) {
            $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, false);
        }
    }

    public function test_payment_with_a_lost_webhook_is_found_after_the_order_expired(): void
    {
        config(['payment.midtrans.server_key' => 'KEY']);
        Http::fake(['*/TX-1/status' => Http::response(['transaction_status' => 'settlement', 'gross_amount' => '33000.00'])]);
        $order = $this->gatewayOrder(['expires_at' => now()->subMinute()]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->assertOrder($order, OrderStatus::Cancelled, PaymentStatus::Expired, false);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertOrder($order, OrderStatus::Cancelled, PaymentStatus::Paid, true);
        $this->assertSame(PaymentStatus::Paid, $this->gatewayPaymentStatus($order));
    }

    public function test_webhook_that_arrived_before_the_payment_can_be_retried(): void
    {
        $this->midtrans('ORD-TELAT', 'settlement')->assertNotFound();
        $this->assertDatabaseCount('payment_events', 0);

        $order = $this->gatewayOrder(['order_number' => 'ORD-TELAT']);
        $this->midtrans('ORD-TELAT', 'settlement')->assertOk()->assertJson(['status' => 'success']);

        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, false);
    }

    // Cashier against webhook

    public function test_paying_the_qr_after_paying_the_cashier_is_flagged(): void
    {
        $order = $this->gatewayOrder();
        $this->cashierBoard()->call('confirmPayment', $order->id);
        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, false);

        $this->midtrans($order->order_number, 'settlement')->assertOk();

        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, true);
        $this->cashierBoard()->assertSee('cek mutasi pembayaran')->assertSee('Sudah dicek');
    }

    public function test_the_same_payment_reported_twice_is_not_flagged(): void
    {
        config(['payment.midtrans.server_key' => 'KEY']);
        Http::fake(['*' => Http::response(['transaction_status' => 'settlement', 'gross_amount' => '33000.00'])]);
        $order = $this->gatewayOrder();

        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->midtrans($order->order_number, 'settlement')->assertOk();

        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, false);
    }

    public function test_expired_qr_does_not_touch_an_order_paid_at_the_cashier(): void
    {
        $order = $this->gatewayOrder();
        $this->cashierBoard()->call('confirmPayment', $order->id);

        $this->midtrans($order->order_number, 'expire', '202')->assertOk();

        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, false);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->latestPayment->status);
    }

    public function test_paid_payment_never_goes_back_to_expired(): void
    {
        $order = $this->gatewayOrder();
        $this->midtrans($order->order_number, 'settlement');
        $this->midtrans($order->order_number, 'expire', '202')->assertOk();

        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, false);
        $this->assertSame(PaymentStatus::Paid, $this->gatewayPaymentStatus($order));
    }

    // Review button

    public function test_review_action_is_ignored_when_the_order_is_not_under_review(): void
    {
        $completed = Order::factory()->paid()->create(['order_status' => OrderStatus::Completed]);
        $unpaid = Order::factory()->create();

        $this->cashierBoard()->call('resolveReview', $completed->id)->call('resolveReview', $unpaid->id);

        $this->assertOrder($completed, OrderStatus::Completed, PaymentStatus::Paid, false);
        $this->assertOrder($unpaid, OrderStatus::PendingPayment, PaymentStatus::Pending, false);
    }

    public function test_closing_a_review_keeps_the_kitchen_step(): void
    {
        $order = Order::factory()->paid()->create(['order_status' => OrderStatus::Ready, 'needs_review' => true]);

        $this->cashierBoard()->call('resolveReview', $order->id);

        $this->assertOrder($order, OrderStatus::Ready, PaymentStatus::Paid, false);
    }

    // Refunds

    public function test_full_refund_takes_the_order_out_of_revenue(): void
    {
        $order = $this->gatewayOrder();
        $this->midtrans($order->order_number, 'settlement');
        $this->midtrans($order->order_number, 'refund')->assertOk();

        $this->assertOrder($order, OrderStatus::Cancelled, PaymentStatus::Refunded, false);
        $this->assertSame(PaymentStatus::Refunded, $this->gatewayPaymentStatus($order));
    }

    public function test_partial_refund_only_asks_the_cashier_to_check(): void
    {
        $order = $this->gatewayOrder();
        $this->midtrans($order->order_number, 'settlement');
        $this->midtrans($order->order_number, 'partial_refund')->assertOk();

        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, true);
        $this->assertSame(PaymentStatus::Paid, $this->gatewayPaymentStatus($order));
    }

    public function test_refunding_a_double_payment_keeps_the_order_paid(): void
    {
        $order = $this->gatewayOrder();
        $board = $this->cashierBoard()->call('confirmPayment', $order->id);
        $this->midtrans($order->order_number, 'settlement');
        $board->call('resolveReview', $order->id);

        $this->midtrans($order->order_number, 'refund')->assertOk();

        $this->assertOrder($order, OrderStatus::Confirmed, PaymentStatus::Paid, false);
        $this->assertSame(PaymentStatus::Refunded, $this->gatewayPaymentStatus($order));
    }
}
