<?php

namespace Tests\Feature;

use App\Livewire\Customer\Checkout;
use App\Livewire\Customer\Menu;
use App\Livewire\Customer\MyOrders;
use App\Models\Order;
use App\Models\Product;
use App\Models\Table;
use App\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class MyOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function placeOrder(Table $table, string $name): Order
    {
        $this->withSession(['table_id' => $table->id, 'table_number' => $table->number, 'table_token' => $table->token]);
        app(CartService::class)->add(Product::factory()->create(['is_available' => true]));

        Livewire::test(Checkout::class)->set('customerName', $name)->call('placeOrder')->assertHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_a_second_order_does_not_hide_the_first(): void
    {
        $table = Table::factory()->create();
        $first = $this->placeOrder($table, 'Rina');
        $second = $this->placeOrder($table, 'Rina');
        $stranger = Order::factory()->create(['customer_name' => 'Orang Lain']);

        Livewire::test(MyOrders::class)
            ->assertSee($first->items->first()->product_name)
            ->assertSee($second->items->first()->product_name)
            ->assertDontSee('Orang Lain');

        $this->assertSame([$first->public_token, $second->public_token], session('my_orders'));
        $this->assertNotSame($stranger->public_token, session('my_orders')[0]);
    }

    public function test_tokens_from_the_browser_are_validated_and_only_today_is_listed(): void
    {
        $today = Order::factory()->create(['customer_name' => 'Pesanan Hari Ini']);
        $yesterday = Order::factory()->create(['customer_name' => 'Pesanan Kemarin', 'created_at' => now()->subDay()]);

        Livewire::test(MyOrders::class)
            ->call('sync', [$today->public_token, $yesterday->public_token, '../etc', ['x'], 123])
            ->assertSee('Pesanan Hari Ini')
            ->assertDontSee('Pesanan Kemarin');

        $this->assertSame([$today->public_token, $yesterday->public_token], session('my_orders'));
    }

    public function test_order_number_lookup_shows_status_without_the_customer_name(): void
    {
        $order = Order::factory()->paid()->create(['order_number' => 'ORD-261126-AB12X', 'customer_name' => 'Rahasia']);

        Livewire::test(MyOrders::class)
            ->set('lookup', ' ord-261126-ab12x ')
            ->call('findOrder')
            ->assertHasNoErrors()
            ->assertSet('foundId', $order->id)
            ->assertSee('ORD-261126-AB12X')
            ->assertSee('Pesanan Diterima')
            ->assertDontSee('Rahasia')
            ->set('lookup', 'ORD-TIDAK-ADA')
            ->call('findOrder')
            ->assertHasErrors('lookup')
            ->assertSet('foundId', null);
    }

    public function test_order_number_lookup_is_rate_limited(): void
    {
        RateLimiter::clear('order-lookup:127.0.0.1');
        $component = Livewire::test(MyOrders::class)->set('lookup', 'ORD-TEBAK');

        for ($i = 0; $i < 10; $i++) {
            $component->call('findOrder');
        }

        $component->call('findOrder')->assertSee('Terlalu banyak pencarian');
    }

    public function test_menu_shows_the_order_strip_after_ordering(): void
    {
        $table = Table::factory()->create();
        $this->placeOrder($table, 'Rina');

        Livewire::test(Menu::class)
            ->assertSee('1 pesanan hari ini')
            ->assertSee('Menunggu Pembayaran');
    }

    public function test_orders_page_is_public(): void
    {
        $this->get(route('customer.orders'))->assertOk()->assertSee('Pesanan saya');
    }
}
