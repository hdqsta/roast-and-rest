<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Livewire\Customer\Checkout;
use App\Livewire\Customer\OrderStatus as OrderStatusPage;
use App\Livewire\Staff\BarBoard;
use App\Livewire\Staff\CashierBoard;
use App\Models\Order;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use App\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * PAYMENT_GATEWAY=manual end to end: scan table, order, pay the static QRIS,
 * tap "Saya sudah bayar", cashier confirms, bar makes and delivers it.
 */
class ManualPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_qris_order_goes_from_table_scan_to_delivered(): void
    {
        config(['payment.default' => 'manual', 'payment.manual.qris_image' => '/images/qris-contoh.png', 'payment.tax_rate' => 10]);
        $table = Table::factory()->create(['number' => '06', 'is_active' => true]);
        $product = Product::factory()->create(['name' => 'Kopi Susu Rest', 'price' => 22000, 'is_available' => true]);
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        // 1. Guest scans the table QR and orders.
        $this->get(route('table.entry', $table->token))->assertRedirect(route('customer.menu'));
        app(CartService::class)->add($product, [], 2, 'Es dipisah');
        Livewire::test(Checkout::class)->set('customerName', 'Budi')->call('placeOrder')->assertHasNoErrors();

        $order = Order::where('table_id', $table->id)->sole();
        $this->assertSame('manual', $order->latestPayment->gateway);
        $this->assertSame(48400, $order->total_amount);

        // 2. Payment page: static QRIS, exact amount, "Saya sudah bayar".
        $page = Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])
            ->assertSee('/images/qris-contoh.png')
            ->assertSee('Rp 48.400')
            ->assertSeeHtml('wire:poll.3s')
            ->call('claimPaid')
            ->assertSee('Terima kasih, pembayaran sedang dicek');

        // 3. Claimed but not confirmed: not on the bar yet, top of the cashier board.
        Livewire::actingAs($barista)->test(BarBoard::class)->assertDontSee($order->order_number);
        Livewire::actingAs($cashier)->test(CashierBoard::class)
            ->assertSeeInOrder(['Pelanggan bilang sudah bayar', $order->order_number, 'Konfirmasi lunas'])
            ->call('confirmPayment', $order->id);

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);

        // 4. Bar makes it.
        $bar = Livewire::actingAs($barista)->test(BarBoard::class)
            ->assertSee($order->order_number)
            ->assertSee('Kopi Susu Rest')
            ->assertSee('Catatan: Es dipisah')
            ->call('startPreparing', $order->id)
            ->call('markReady', $order->id)
            ->call('markCompleted', $order->id);

        $bar->assertDontSeeHtml('aria-label="Pesanan '.$order->order_number);
        $this->assertSame(OrderStatus::Completed, $order->fresh()->order_status);

        // 5. Guest page stops polling once delivered.
        $page->call('checkPaymentStatus')->assertDontSeeHtml('wire:poll');
    }
}
