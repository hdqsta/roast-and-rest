<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo_password' => 'demo-rahasia-123']);
    }

    public function test_demo_reset_clears_orders_and_restores_demo_accounts_but_keeps_the_menu(): void
    {
        $product = Product::factory()->create(['is_available' => false]);
        $option = ModifierOption::factory()->create(['is_available' => false]);
        $table = Table::factory()->create();
        OrderItem::factory()->create(['order_id' => Order::factory()->paid()->create(['table_id' => $table->id])->id]);
        User::factory()->create(['email' => 'percobaan@test', 'username' => 'percobaan']);
        User::factory()->create(['email' => 'admin@coffeeshop.test', 'username' => 'lain', 'name' => 'Nama Diubah']);

        $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, Order::count());
        $this->assertSame(0, OrderItem::count());
        $this->assertTrue($product->fresh()->is_available);
        $this->assertTrue($option->fresh()->is_available);
        $this->assertNotNull($table->fresh());
        $this->assertSame(1, Category::whereKey($product->category_id)->count());
        $this->assertNull(User::where('email', 'percobaan@test')->first());
        $this->assertSame(['admin', 'barista', 'kasir', 'waiter'], User::orderBy('username')->pluck('username')->all());

        foreach (User::all() as $user) {
            $this->assertTrue(Hash::check('demo-rahasia-123', $user->password), "{$user->username} memakai DEMO_PASSWORD");
            $this->assertFalse(Hash::check('password', $user->password));
        }
    }

    public function test_demo_reset_refuses_without_a_demo_password(): void
    {
        $order = Order::factory()->create();

        foreach ([null, '', '   '] as $empty) {
            config(['app.demo_password' => $empty]);
            $this->artisan('demo:reset', ['--force' => true])->assertFailed();
        }

        $this->assertNotNull($order->fresh());
    }

    public function test_demo_reset_refuses_to_run_in_production(): void
    {
        $order = Order::factory()->create();
        $this->app['env'] = 'production';

        $this->artisan('demo:reset', ['--force' => true])->assertFailed();

        $this->assertNotNull($order->fresh());
    }

    public function test_demo_reset_asks_before_deleting(): void
    {
        $order = Order::factory()->create();

        $this->artisan('demo:reset')
            ->expectsConfirmation('Lanjutkan reset demo?', 'no')
            ->assertSuccessful();

        $this->assertNotNull($order->fresh());
    }
}
