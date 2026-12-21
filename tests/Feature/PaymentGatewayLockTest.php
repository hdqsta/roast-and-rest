<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Customer\Checkout;
use App\Livewire\Staff\CashierBoard;
use App\Models\Order;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use App\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentGatewayLockTest extends TestCase
{
    use RefreshDatabase;

    private function placeOrder(): Order
    {
        $table = Table::factory()->create(['is_active' => true]);
        $this->withSession(['table_id' => $table->id, 'table_number' => $table->number, 'table_token' => $table->token]);
        app(CartService::class)->add(Product::factory()->create(['price' => 20000, 'is_available' => true]), [], 1);

        Livewire::test(Checkout::class)->set('customerName', 'Budi')->call('placeOrder')->assertHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_guest_cannot_choose_the_payment_gateway(): void
    {
        $this->assertFalse(property_exists(Checkout::class, 'gateway'));
    }

    public function test_checkout_uses_the_configured_gateway(): void
    {
        config(['payment.default' => 'midtrans', 'payment.midtrans.server_key' => '']);

        $this->assertSame('midtrans', $this->placeOrder()->latestPayment->gateway);
    }

    public function test_unknown_configured_gateway_falls_back_to_manual_and_logs_an_error(): void
    {
        config(['payment.default' => 'midtrnas']);
        Log::spy();

        $order = $this->placeOrder();

        $this->assertSame('manual', $order->latestPayment->gateway);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_contains($message, 'midtrnas'));
    }

    public function test_unknown_gateway_is_shown_on_cashier_board_and_dashboard(): void
    {
        config(['payment.default' => 'midtrnas']);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $warning = "Gateway 'midtrnas' tidak dikenal, sementara memakai QRIS manual";

        $this->actingAs($admin)->get(route('dashboard'))->assertSee($warning, false);
        Livewire::test(CashierBoard::class)->assertSee($warning, false);
    }

    public function test_no_warning_when_gateway_is_known(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        $this->actingAs($admin)->get(route('dashboard'))->assertDontSee('tidak dikenal');
    }

    public function test_webhook_for_unknown_gateway_is_not_found(): void
    {
        $this->postJson('/api/webhooks/payment/midtrnas', ['order_id' => 'X'])->assertNotFound();
    }
}
