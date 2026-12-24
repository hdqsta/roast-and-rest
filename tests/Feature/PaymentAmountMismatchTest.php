<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Livewire\Customer\OrderStatus as GuestOrderStatus;
use App\Livewire\Staff\CashierBoard;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentAmountMismatchTest extends TestCase
{
    use RefreshDatabase;

    private const TOTAL = 33000;

    private function pendingPayment(string $gateway = 'midtrans', array $order = []): Payment
    {
        return Payment::factory()->create([
            'order_id' => Order::factory()->create(['total_amount' => self::TOTAL, ...$order])->id,
            'gateway' => $gateway,
            'provider_ref' => 'TX-1',
            'amount' => self::TOTAL,
        ]);
    }

    private function flaggedPayment(int $received = 3000): Payment
    {
        $payment = $this->pendingPayment();
        $payment->update(['received_amount' => $received]);
        $payment->order->update(['needs_review' => true]);

        return $payment;
    }

    private function midtransSettlement(Payment $payment, string $grossAmount): TestResponse
    {
        config(['payment.midtrans.server_key' => 'KEY']);
        $orderNumber = $payment->order->order_number;

        return $this->postJson(route('api.webhooks.payment', ['gateway' => 'midtrans']), [
            'order_id' => $orderNumber,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', $orderNumber.'200'.$grossAmount.'KEY'),
            'transaction_status' => 'settlement',
            'transaction_id' => 'TX-1',
        ]);
    }

    private function assertHeldForReview(Payment $payment, int $received): void
    {
        $payment->refresh();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame($received, $payment->received_amount);

        $order = $payment->order()->first();
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertSame(OrderStatus::PendingPayment, $order->order_status);
        $this->assertTrue($order->needs_review);
    }

    #[DataProvider('wrongAmounts')]
    public function test_midtrans_webhook_with_wrong_amount_holds_the_order(string $grossAmount, int $received): void
    {
        $payment = $this->pendingPayment();

        $this->midtransSettlement($payment, $grossAmount)->assertOk()->assertJson(['status' => 'amount_mismatch']);

        $this->assertHeldForReview($payment, $received);
        $this->assertDatabaseCount('payment_events', 1);
    }

    /** @return array<string, array{string, int}> */
    public static function wrongAmounts(): array
    {
        return [
            'kurang' => ['3000.00', 3000],
            'lebih' => ['43000.00', 43000],
            'kurang satu rupiah' => ['32999.00', 32999],
        ];
    }

    public function test_xendit_webhook_without_amount_is_not_treated_as_paid(): void
    {
        config(['payment.xendit.webhook_token' => 'TOKEN']);
        $payment = $this->pendingPayment('xendit');

        $this->withHeaders(['x-callback-token' => 'TOKEN'])
            ->postJson(route('api.webhooks.payment', ['gateway' => 'xendit']), [
                'event' => 'qr.payment',
                'data' => ['id' => 'qrpy_1', 'status' => 'SUCCEEDED', 'qr_id' => 'TX-1'],
            ])->assertOk()->assertJson(['status' => 'amount_mismatch']);

        $this->assertHeldForReview($payment, 0);
    }

    public function test_wrong_amount_on_a_cancelled_order_is_flagged_but_not_paid(): void
    {
        $payment = $this->pendingPayment(order: [
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Expired,
        ]);

        $this->midtransSettlement($payment, '3000.00')->assertJson(['status' => 'amount_mismatch']);

        $order = $payment->order()->first();
        $this->assertSame(OrderStatus::Cancelled, $order->order_status);
        $this->assertSame(PaymentStatus::Expired, $order->payment_status);
        $this->assertTrue($order->needs_review);
    }

    #[DataProvider('reconciledBodies')]
    public function test_reconcile_applies_the_same_amount_check(array $body, ?int $heldWith): void
    {
        config(['payment.midtrans.server_key' => 'KEY']);
        Http::fake(['*/TX-1/status' => Http::response(['transaction_status' => 'settlement', ...$body])]);
        $payment = $this->pendingPayment();

        $this->artisan('payments:reconcile')->assertSuccessful();

        if ($heldWith !== null) {
            $this->assertHeldForReview($payment, $heldWith);

            return;
        }

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(OrderStatus::Confirmed, $payment->order()->first()->order_status);
    }

    /** @return array<string, array{array<string, string>, ?int}> */
    public static function reconciledBodies(): array
    {
        return [
            'cocok' => [['gross_amount' => '33000.00'], null],
            'beda' => [['gross_amount' => '3000.00'], 3000],
            'tanpa nominal' => [[], 0],
        ];
    }

    public function test_held_order_is_not_cancelled_by_the_clock(): void
    {
        $payment = $this->flaggedPayment();
        $payment->order->update(['expires_at' => now()->subMinute()]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertHeldForReview($payment, 3000);
    }

    public function test_guest_is_told_to_wait_and_no_longer_sees_the_payment_screen(): void
    {
        $order = $this->flaggedPayment()->order;

        Livewire::test(GuestOrderStatus::class, ['publicToken' => $order->public_token])
            ->assertSee('Perlu verifikasi kasir')
            ->assertDontSee('Selesaikan dalam')
            ->assertDontSee('Cek status pembayaran');
    }

    public function test_cashier_sees_both_amounts_and_cannot_confirm_past_the_review(): void
    {
        $payment = $this->flaggedPayment();
        $this->actingAs(User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]));

        Livewire::test(CashierBoard::class)
            ->assertSee('nominal tidak cocok')
            ->assertSee('Rp 3.000')
            ->assertSee('Rp 33.000')
            ->assertDontSee('Konfirmasi lunas')
            // A board that has not refreshed yet can still send the old action.
            ->call('confirmPayment', $payment->order_id);

        $this->assertHeldForReview($payment, 3000);
    }

    public function test_cashier_approves_a_settled_difference(): void
    {
        $payment = $this->flaggedPayment();
        $this->actingAs(User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]));

        Livewire::test(CashierBoard::class)->call('resolveReview', $payment->order_id);

        $order = $payment->order()->first();
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertNotNull($order->paid_at);
        $this->assertFalse($order->needs_review);
    }

    public function test_cancelling_a_held_order_closes_it_for_good(): void
    {
        config(['payment.midtrans.server_key' => 'KEY']);
        Http::fake(['*' => Http::response(['transaction_status' => 'settlement', 'gross_amount' => '3000.00'])]);
        $payment = $this->flaggedPayment();
        $this->actingAs(User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]));

        Livewire::test(CashierBoard::class)->call('cancelOrder', $payment->order_id);
        $this->artisan('payments:reconcile')->assertSuccessful();

        $order = $payment->order()->first();
        $this->assertSame(OrderStatus::Cancelled, $order->order_status);
        $this->assertFalse($order->needs_review);
        $this->assertSame(PaymentStatus::Expired, $payment->refresh()->status);
    }
}
