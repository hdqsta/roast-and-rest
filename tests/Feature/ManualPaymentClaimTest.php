<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Livewire\Customer\OrderStatus as OrderStatusPage;
use App\Livewire\Staff\BarBoard;
use App\Livewire\Staff\CashierBoard;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ManualPaymentClaimTest extends TestCase
{
    use RefreshDatabase;

    private function pendingOrder(string $gateway = 'manual', array $attributes = [], ?string $qrisImage = '/images/qris-contoh.png'): Order
    {
        $order = Order::factory()->create($attributes + [
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'expires_at' => now()->addMinutes(15),
        ]);
        Payment::create(['order_id' => $order->id, 'gateway' => $gateway, 'amount' => $order->total_amount, 'status' => PaymentStatus::Pending, 'qr_url' => $qrisImage]);

        return $order;
    }

    private function staff(UserRole $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    public function test_guest_can_mark_a_manual_order_as_paid_without_sending_it_to_the_bar(): void
    {
        $order = $this->pendingOrder();

        Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])
            ->assertSee('Saya sudah bayar')
            ->call('claimPaid')
            ->assertSee('Terima kasih, pembayaran sedang dicek')
            ->assertDontSee('Saya sudah bayar');

        $order->refresh();
        $this->assertNotNull($order->payment_claimed_at);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertSame(OrderStatus::PendingPayment, $order->order_status);
        $this->assertNull($order->paid_at);

        Livewire::actingAs($this->staff(UserRole::Bar))
            ->test(BarBoard::class)
            ->assertDontSee($order->order_number);
    }

    public function test_claim_is_ignored_for_non_manual_paid_or_cancelled_orders(): void
    {
        $dynamic = $this->pendingOrder('midtrans');
        $paid = $this->pendingOrder('manual', ['payment_status' => PaymentStatus::Paid, 'order_status' => OrderStatus::Confirmed]);
        $cancelled = $this->pendingOrder('manual', ['order_status' => OrderStatus::Cancelled]);

        foreach ([$dynamic, $paid, $cancelled] as $order) {
            Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])->call('claimPaid');
            $this->assertNull($order->fresh()->payment_claimed_at);
        }
    }

    public function test_claimed_orders_are_never_cancelled_automatically(): void
    {
        $claimed = $this->pendingOrder('manual', ['expires_at' => now()->subMinutes(30), 'payment_claimed_at' => now()->subMinutes(28)]);
        $unclaimed = $this->pendingOrder('manual', ['expires_at' => now()->subMinutes(30)]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertSame(OrderStatus::PendingPayment, $claimed->fresh()->order_status);
        $this->assertSame(OrderStatus::Cancelled, $unclaimed->fresh()->order_status);
    }

    public function test_expired_countdown_is_not_shown_once_the_guest_has_claimed(): void
    {
        $order = $this->pendingOrder('manual', ['expires_at' => now()->subMinute(), 'payment_claimed_at' => now()->subMinutes(2)]);

        Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])
            ->assertSee('Terima kasih, pembayaran sedang dicek')
            ->assertDontSee('Waktu pembayaran habis');
    }

    public function test_claimed_orders_go_to_the_top_of_the_cashier_board(): void
    {
        $this->pendingOrder('manual', ['order_number' => 'ORD-TUNGGU']);
        Order::factory()->create([
            'order_number' => 'ORD-REVIEW',
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Paid,
            'needs_review' => true,
        ]);
        $this->pendingOrder('manual', [
            'order_number' => 'ORD-SUDAH-BAYAR',
            'created_at' => now()->subHour(),
            'payment_claimed_at' => now()->setTime(10, 42),
        ]);

        Livewire::actingAs($this->staff(UserRole::Cashier))
            ->test(CashierBoard::class)
            ->assertSeeInOrder(['Pelanggan bilang sudah bayar, 10:42', 'ORD-SUDAH-BAYAR', 'ORD-REVIEW', 'ORD-TUNGGU']);
    }

    public function test_cashier_board_flags_claims_left_unconfirmed_too_long(): void
    {
        config(['payment.manual.claim_overdue_minutes' => 20]);
        $this->pendingOrder('manual', ['order_number' => 'ORD-LAMA', 'payment_claimed_at' => now()->subMinutes(25)->subSeconds(30)]);
        $this->pendingOrder('manual', ['order_number' => 'ORD-BARU', 'payment_claimed_at' => now()->subMinutes(5)]);

        Livewire::actingAs($this->staff(UserRole::Cashier))
            ->test(CashierBoard::class)
            ->assertSee('Sudah 25 menit, cek mutasi atau batalkan.')
            ->assertDontSee('Sudah 5 menit');
    }

    public function test_only_the_cashier_confirmation_sends_a_claimed_order_to_the_bar(): void
    {
        $order = $this->pendingOrder('manual', ['payment_claimed_at' => now()]);

        Livewire::actingAs($this->staff(UserRole::Cashier))
            ->test(CashierBoard::class)
            ->call('confirmPayment', $order->id);

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->order_status);

        Livewire::actingAs($this->staff(UserRole::Bar))
            ->test(BarBoard::class)
            ->assertSee($order->order_number);
    }

    public function test_longest_waiting_claim_is_listed_first(): void
    {
        $this->pendingOrder('manual', ['order_number' => 'ORD-KLAIM-BARU', 'created_at' => now()->subMinutes(30), 'payment_claimed_at' => now()->subMinutes(2)]);
        $this->pendingOrder('manual', ['order_number' => 'ORD-KLAIM-LAMA', 'created_at' => now()->subMinutes(5), 'payment_claimed_at' => now()->subMinutes(22)]);

        Livewire::actingAs($this->staff(UserRole::Cashier))
            ->test(CashierBoard::class)
            ->assertSeeInOrder(['ORD-KLAIM-LAMA', 'ORD-KLAIM-BARU']);
    }

    public function test_claim_button_is_hidden_and_ignored_without_a_static_qris_image(): void
    {
        $order = $this->pendingOrder('manual', [], qrisImage: '');

        Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])
            ->assertSee('QRIS statis merchant belum dikonfigurasi')
            ->assertDontSee('Saya sudah bayar')
            ->call('claimPaid');

        $this->assertNull($order->fresh()->payment_claimed_at);
    }

    public function test_simulate_payment_button_is_only_rendered_locally(): void
    {
        $order = $this->pendingOrder();

        Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])
            ->assertSee('Simulasikan pembayaran berhasil');

        $this->app['env'] = 'production';

        Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])
            ->assertDontSee('Simulasikan pembayaran berhasil')
            ->assertDontSeeHtml('simulatePayment')
            ->assertSee('Saya sudah bayar');
    }
}
