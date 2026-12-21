<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Livewire\Staff\CashierBoard;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CashierBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_and_admin_can_access_cashier_board(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);

        $this->actingAs($cashier)
            ->get(route('staff.cashier'))
            ->assertOk();

        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        $this->actingAs($barista)
            ->get(route('staff.cashier'))
            ->assertForbidden();
    }

    public function test_barista_cannot_invoke_cashier_board_actions_directly(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        Livewire::actingAs($barista)
            ->test(CashierBoard::class)
            ->assertForbidden();
    }

    public function test_cashier_can_manually_confirm_pending_payment(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '05']);

        $order = Order::factory()->create([
            'table_id' => $table->id,
            'subtotal' => 50000,
            'tax_amount' => 5000,
            'total_amount' => 55000,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'manual',
            'amount' => 55000,
            'status' => PaymentStatus::Pending,
        ]);

        $this->actingAs($cashier);

        Livewire::test(CashierBoard::class)
            ->assertSee($order->order_number)
            ->assertSee('Meja 05')
            ->assertSeeInOrder(['Subtotal', 'Rp 50.000', 'Pajak', 'Rp 5.000', 'Rp 55.000'])
            ->call('confirmPayment', $order->id)
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertNotNull($order->paid_at);

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
    }

    public function test_orders_awaiting_payment_confirmation_are_listed_first(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);

        $pending = Order::factory()->create([
            'order_number' => 'ORD-TUNGGU-BAYAR',
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'created_at' => now()->subMinutes(10),
        ]);
        $paid = Order::factory()->paid()->create([
            'order_number' => 'ORD-SUDAH-LUNAS',
            'created_at' => now(),
        ]);

        $this->actingAs($cashier);

        Livewire::test(CashierBoard::class)
            ->assertSeeInOrder(['Menunggu konfirmasi bayar', $pending->order_number, $paid->order_number])
            ->assertSee('Konfirmasi lunas');
    }

    public function test_orders_needing_review_show_on_the_active_tab_above_everything_else(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);

        Order::factory()->create([
            'order_number' => 'ORD-TUNGGU-BAYAR',
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);
        Order::factory()->create([
            'order_number' => 'ORD-PERLU-REVIEW',
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Paid,
            'needs_review' => true,
            'created_at' => now()->subHour(),
        ]);
        Order::factory()->create([
            'order_number' => 'ORD-BATAL-BIASA',
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Expired,
        ]);

        $this->actingAs($cashier);

        Livewire::test(CashierBoard::class)
            ->assertSeeInOrder(['ORD-PERLU-REVIEW', 'ORD-TUNGGU-BAYAR'])
            ->assertDontSee('ORD-BATAL-BIASA');
    }

    public function test_cashier_can_cancel_unpaid_order(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '02']);

        $order = Order::factory()->create([
            'table_id' => $table->id,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        $this->actingAs($cashier);

        Livewire::test(CashierBoard::class)
            ->call('cancelOrder', $order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->order_status);
    }

    public function test_cashier_can_resolve_review_order(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $table = Table::factory()->create();

        $order = Order::factory()->create([
            'table_id' => $table->id,
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Paid,
            'needs_review' => true,
        ]);

        $this->actingAs($cashier);

        Livewire::test(CashierBoard::class)
            ->call('resolveReview', $order->id);

        $order->refresh();
        $this->assertFalse($order->needs_review);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
    }

    public function test_cashier_can_view_thermal_receipt_and_updates_printed_timestamp(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '07']);

        $order = Order::factory()->create([
            'table_id' => $table->id,
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => PaymentStatus::Paid,
            'receipt_printed_at' => null,
            'subtotal' => 37000,
            'tax_amount' => 3700,
            'total_amount' => 40700,
        ]);

        $this->actingAs($cashier)
            ->get(route('staff.orders.receipt', $order))
            ->assertOk()
            ->assertSee('ROAST & REST')
            ->assertSee($order->order_number)
            ->assertSeeText('Meja: 07')
            ->assertSeeInOrder(['SUBTOTAL:', 'Rp 37.000', 'PAJAK:', 'Rp 3.700', 'TOTAL BAYAR:', 'Rp 40.700']);

        $order->refresh();
        $this->assertNotNull($order->receipt_printed_at);
    }

    public function test_cancel_button_asks_for_confirmation_before_cancelling(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '04']);
        $order = Order::factory()->create([
            'order_number' => 'ORD-AKAN-BATAL',
            'table_id' => $table->id,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        $this->actingAs($cashier);

        Livewire::test(CashierBoard::class)
            ->assertSeeHtml('wire:click="cancelOrder('.$order->id.')" wire:confirm="Batalkan pesanan ORD-AKAN-BATAL (Meja 04)?');
    }

    public function test_paid_orders_have_no_cancel_button(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $order = Order::factory()->paid()->create();

        $this->actingAs($cashier);

        Livewire::test(CashierBoard::class)
            ->assertSee($order->order_number)
            ->assertDontSeeHtml('cancelOrder('.$order->id.')');
    }

    public function test_history_search_by_table_number(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $t8 = Table::factory()->create(['number' => '08']);
        $t18 = Table::factory()->create(['number' => '18']);
        Order::factory()->create(['table_id' => $t8->id, 'order_number' => 'ORD-261126-AAAAA', 'order_status' => OrderStatus::Completed]);
        Order::factory()->create(['table_id' => $t18->id, 'order_number' => 'ORD-261128-BBBBB', 'order_status' => OrderStatus::Completed]);

        $board = Livewire::actingAs($cashier)->test(CashierBoard::class)->call('setTab', 'history');

        foreach (['8', '08', 'Meja 8', 'meja 08'] as $term) {
            $board->set('search', $term)->assertSee('ORD-261126-AAAAA')->assertDontSee('ORD-261128-BBBBB');
        }

        $board->set('search', '261128')->assertSee('ORD-261128-BBBBB')->assertDontSee('ORD-261126-AAAAA');
    }

    public function test_history_search_by_name_ignores_case(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        Order::factory()->create(['customer_name' => 'Rani', 'order_number' => 'ORD-261126-AAAAA', 'order_status' => OrderStatus::Completed]);

        Livewire::actingAs($cashier)->test(CashierBoard::class)
            ->call('setTab', 'history')
            ->set('search', 'rani')
            ->assertSee('ORD-261126-AAAAA');
    }
}
