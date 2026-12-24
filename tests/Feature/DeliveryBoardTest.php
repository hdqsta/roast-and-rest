<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Livewire\Staff\DeliveryBoard;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DeliveryBoardTest extends TestCase
{
    use RefreshDatabase;

    private function waiter(): User
    {
        return User::factory()->create(['role' => UserRole::Waiter, 'is_active' => true]);
    }

    public function test_waiter_sees_paid_orders_and_marks_them_delivered_from_any_kitchen_step(): void
    {
        $this->actingAs($this->waiter());
        $new = Order::factory()->paid()->create(['customer_name' => 'Rina']);
        $ready = Order::factory()->paid()->create(['customer_name' => 'Budi', 'order_status' => OrderStatus::Ready]);
        Order::factory()->create(['customer_name' => 'Belum Bayar']);

        $this->get(route('staff.delivery'))->assertOk()->assertSee('Rina')->assertSee('Budi')->assertDontSee('Belum Bayar');

        Livewire::test(DeliveryBoard::class)
            ->call('markDelivered', $new->id)
            ->call('markDelivered', $ready->id);

        $this->assertSame(OrderStatus::Completed, $new->fresh()->order_status);
        $this->assertSame(OrderStatus::Completed, $ready->fresh()->order_status);
    }

    public function test_unpaid_or_held_orders_cannot_be_marked_delivered(): void
    {
        $this->actingAs($this->waiter());
        $unpaid = Order::factory()->create();
        $wrongAmount = Order::factory()->needsReview()->create();
        $paidLate = Order::factory()->paid()->needsReview()->create(['order_status' => OrderStatus::Cancelled]);

        Livewire::test(DeliveryBoard::class)
            ->call('markDelivered', $unpaid->id)
            ->call('markDelivered', $wrongAmount->id)
            ->call('markDelivered', $paidLate->id);

        $this->assertSame(OrderStatus::PendingPayment, $unpaid->fresh()->order_status);
        $this->assertSame(OrderStatus::PendingPayment, $wrongAmount->fresh()->order_status);
        $this->assertSame(OrderStatus::Cancelled, $paidLate->fresh()->order_status);
    }

    public function test_a_payment_check_does_not_hold_back_a_paid_order(): void
    {
        $this->actingAs($this->waiter());
        $order = Order::factory()->paid()->needsReview()->create(['customer_name' => 'Rina']);

        Livewire::test(DeliveryBoard::class)->assertSee('Rina')->call('markDelivered', $order->id);

        $this->assertSame(OrderStatus::Completed, $order->fresh()->order_status);
        $this->assertTrue($order->fresh()->needs_review);
    }

    public function test_a_mistaken_tap_can_be_undone(): void
    {
        $this->actingAs($this->waiter());
        $order = Order::factory()->paid()->create(['customer_name' => 'Rina']);

        Livewire::test(DeliveryBoard::class)
            ->call('markDelivered', $order->id)
            ->assertSee('Baru diantar')
            ->call('undoDelivered', $order->id);

        $this->assertSame(OrderStatus::Ready, $order->fresh()->order_status);
    }

    public function test_only_admin_and_cashier_can_close_everything_manually(): void
    {
        $order = Order::factory()->paid()->create();

        Livewire::actingAs($this->waiter())->test(DeliveryBoard::class)->call('closeAll')->assertForbidden();
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->order_status);

        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        Livewire::actingAs($cashier)->test(DeliveryBoard::class)->call('closeAll');
        $this->assertSame(OrderStatus::Completed, $order->fresh()->order_status);
    }

    public function test_guests_cannot_open_the_delivery_board(): void
    {
        $this->get(route('staff.delivery'))->assertRedirect(route('login'));
    }

    public function test_nightly_safety_net_closes_only_earlier_days(): void
    {
        $yesterday = Order::factory()->paid()->create(['created_at' => now()->subDay()]);
        $today = Order::factory()->paid()->create();
        $unpaidYesterday = Order::factory()->create(['created_at' => now()->subDay()]);

        $this->artisan('orders:close-undelivered')->assertSuccessful();

        $this->assertSame(OrderStatus::Completed, $yesterday->fresh()->order_status);
        $this->assertSame(OrderStatus::Confirmed, $today->fresh()->order_status);
        $this->assertSame(OrderStatus::PendingPayment, $unpaidYesterday->fresh()->order_status);
    }
}
