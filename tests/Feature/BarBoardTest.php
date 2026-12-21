<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Livewire\Staff\BarBoard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BarBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_barista_and_admin_can_access_bar_board(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        $this->actingAs($barista)
            ->get(route('staff.bar'))
            ->assertOk();

        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);

        $this->actingAs($cashier)
            ->get(route('staff.bar'))
            ->assertForbidden();
    }

    public function test_bar_board_never_displays_unpaid_orders(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '99']);

        // Unpaid Order
        $unpaidOrder = Order::factory()->create([
            'order_number' => 'ORD-UNPAID-999',
            'table_id' => $table->id,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        // Paid Order
        $paidOrder = Order::factory()->create([
            'order_number' => 'ORD-PAID-888',
            'table_id' => $table->id,
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => PaymentStatus::Paid,
        ]);

        OrderItem::create([
            'order_id' => $paidOrder->id,
            'product_name' => 'Caramel Latte',
            'unit_price' => 30000,
            'quantity' => 1,
            'line_total' => 30000,
        ]);

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSee('ORD-PAID-888')
            ->assertSee('Caramel Latte')
            ->assertDontSee('ORD-UNPAID-999');
    }

    public function test_barista_can_advance_order_workflow_statuses(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '03']);

        $order = Order::factory()->create([
            'table_id' => $table->id,
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->actingAs($barista);

        // 1. Confirmed -> Preparing
        Livewire::test(BarBoard::class)
            ->call('startPreparing', $order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Preparing, $order->order_status);

        // 2. Preparing -> Ready
        Livewire::test(BarBoard::class)
            ->call('markReady', $order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Ready, $order->order_status);

        // 3. Ready -> Completed
        Livewire::test(BarBoard::class)
            ->call('markCompleted', $order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->order_status);
    }

    public function test_cashier_cannot_invoke_bar_board_actions_directly(): void
    {
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);

        Livewire::actingAs($cashier)
            ->test(BarBoard::class)
            ->assertForbidden();
    }

    public function test_barista_can_print_a_receipt_from_the_bar_board(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '21']);
        $order = Order::factory()->paid()->create(['table_id' => $table->id]);

        $this->actingAs($barista)
            ->get(route('staff.orders.receipt', $order))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->assertNotNull($order->fresh()->receipt_printed_at);
    }

    public function test_waiter_cannot_print_a_receipt(): void
    {
        $waiter = User::factory()->create(['role' => UserRole::Waiter, 'is_active' => true]);
        $order = Order::factory()->paid()->create();

        $this->actingAs($waiter)
            ->get(route('staff.orders.receipt', $order))
            ->assertForbidden();
    }

    public function test_bar_board_lists_unprinted_paid_orders_for_automatic_printing(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);
        $table = Table::factory()->create(['number' => '31']);

        $pendingPrint = Order::factory()->paid()->create([
            'table_id' => $table->id,
            'receipt_printed_at' => null,
        ]);

        $alreadyPrinted = Order::factory()->paid()->create([
            'table_id' => $table->id,
            'receipt_printed_at' => now(),
        ]);

        $unpaid = Order::factory()->create([
            'table_id' => $table->id,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
        ]);

        $this->actingAs($barista);

        $board = Livewire::test(BarBoard::class)->instance();
        $board->claimAutoPrint('device-aaaa-1111', 'Tablet bar');
        $receipts = $board->pollBarQueue('device-aaaa-1111')['receipts'];

        $this->assertSame([$pendingPrint->id], array_column($receipts, 'id'));
        $this->assertSame(route('staff.orders.receipt', $pendingPrint), $receipts[0]['url']);
        $this->assertSame('31', $receipts[0]['table']);

        $this->assertNotContains($alreadyPrinted->id, array_column($receipts, 'id'));
        $this->assertNotContains($unpaid->id, array_column($receipts, 'id'));
    }

    public function test_bar_board_renders_a_print_trigger_for_each_paid_ticket(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);
        $order = Order::factory()->paid()->create();

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSee(route('staff.orders.receipt', $order))
            ->assertSee('Cetak struk');
    }

    public function test_wait_time_is_whole_minutes_since_payment(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        Order::factory()->paid()->create([
            'paid_at' => now()->subSeconds(1302), // 21,7 menit
        ]);

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSee('21 mnt')
            ->assertDontSee('21.7')
            ->assertDontSee('22 mnt');
    }

    public function test_wait_time_counts_from_payment_not_from_order_creation(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        Order::factory()->paid()->create([
            'created_at' => now()->subMinutes(20),
            'paid_at' => now()->subMinutes(3),
        ]);

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSee('3 mnt')
            ->assertDontSee('20 mnt');
    }

    public function test_wait_time_falls_back_to_creation_when_paid_at_is_empty(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        Order::factory()->create([
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => PaymentStatus::Paid,
            'created_at' => now()->subMinutes(7),
            'paid_at' => null,
        ]);

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)->assertSee('7 mnt');
    }

    public function test_wait_badge_colour_follows_configured_thresholds(): void
    {
        config(['bar.wait_warning_minutes' => 5, 'bar.wait_late_minutes' => 8]);
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        Order::factory()->paid()->create(['paid_at' => now()->subMinutes(6)]);

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSeeHtml('wait is-warn')
            ->assertDontSeeHtml('wait is-late')
            ->assertDontSeeHtml('animate-pulse');
    }

    public function test_bar_board_groups_orders_into_new_in_progress_and_done_columns(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);

        $make = fn (OrderStatus $status, string $number) => Order::factory()->paid()->create([
            'order_number' => $number,
            'order_status' => $status,
        ]);
        $make(OrderStatus::Ready, 'ORD-SIAP');
        $make(OrderStatus::Confirmed, 'ORD-BARU');
        $make(OrderStatus::Preparing, 'ORD-PROSES');
        $make(OrderStatus::Completed, 'ORD-SELESAI-DIANTAR');

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSeeInOrder(['Baru', 'ORD-BARU', 'Mulai buat', 'Diproses', 'ORD-PROSES', 'Tandai siap diantar', 'Siap diantar', 'ORD-SIAP', 'Sudah diantar'])
            ->assertDontSee('ORD-SELESAI-DIANTAR');
    }

    public function test_delivered_order_leaves_the_bar_board(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);
        $order = Order::factory()->paid()->create([
            'order_number' => 'ORD-DIANTAR',
            'order_status' => OrderStatus::Ready,
        ]);

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSee('ORD-DIANTAR')
            ->call('markCompleted', $order->id)
            ->assertDontSeeHtml('aria-label="Pesanan ORD-DIANTAR');

        $this->assertSame(OrderStatus::Completed, $order->fresh()->order_status);
    }

    public function test_bar_cards_do_not_show_prices(): void
    {
        $barista = User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]);
        $order = Order::factory()->paid()->create(['total_amount' => 98765]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_name' => 'Kopi Susu',
            'unit_price' => 43210,
            'quantity' => 1,
            'line_total' => 43210,
        ]);

        $this->actingAs($barista);

        Livewire::test(BarBoard::class)
            ->assertSee('Kopi Susu')
            ->assertDontSee('98.765')
            ->assertDontSee('43.210');
    }

    public function test_auto_print_belongs_to_the_last_device_that_switched_it_on(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]));
        $order = Order::factory()->paid()->create(['receipt_printed_at' => null]);
        $board = Livewire::test(BarBoard::class)->instance();

        $board->claimAutoPrint('tablet-bar-0001', 'Tablet bar');
        $this->assertSame([$order->id], array_column($board->pollBarQueue('tablet-bar-0001')['receipts'], 'id'));

        $state = $board->claimAutoPrint('hp-kasir-0002', 'HP kasir');
        $this->assertSame('hp-kasir-0002', $state['holder']['id']);
        $this->assertSame('HP kasir', $state['holder']['label']);

        // The old device keeps polling but no longer receives receipts, and learns who took over.
        $old = $board->pollBarQueue('tablet-bar-0001', 'Tablet bar');
        $this->assertSame([], $old['receipts']);
        $this->assertSame('hp-kasir-0002', $old['holder']['id']);
        $this->assertSame([$order->id], array_column($board->pollBarQueue('hp-kasir-0002')['receipts'], 'id'));
    }

    public function test_only_the_holder_can_switch_auto_print_off(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]));
        $board = Livewire::test(BarBoard::class)->instance();
        $board->claimAutoPrint('tablet-bar-0001', 'Tablet bar');

        $board->releaseAutoPrint('hp-kasir-0002');
        $this->assertSame('tablet-bar-0001', $board->autoPrintHolder()['id']);

        $board->releaseAutoPrint('tablet-bar-0001');
        $this->assertNull($board->autoPrintHolder());
    }

    public function test_a_device_that_still_wants_auto_print_takes_it_back_when_nobody_holds_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]));
        $board = Livewire::test(BarBoard::class)->instance();

        // Plain polling without the wish does not claim anything.
        $this->assertNull($board->pollBarQueue('hp-kasir-0002')['holder']);

        Cache::forget(BarBoard::AUTOPRINT_KEY); // e.g. cache:clear during a deploy
        $state = $board->pollBarQueue('tablet-bar-0001', 'Tablet bar');
        $this->assertSame('tablet-bar-0001', $state['holder']['id']);

        // But it never steals from an active holder.
        $board->pollBarQueue('hp-kasir-0002', 'HP kasir');
        $this->assertSame('tablet-bar-0001', $board->autoPrintHolder()['id']);
    }

    public function test_device_ids_are_validated(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]));
        Order::factory()->paid()->create(['receipt_printed_at' => null]);
        $board = Livewire::test(BarBoard::class)->instance();

        $this->assertSame([], $board->pollBarQueue('', 'x')['receipts']);
        $this->assertNull($board->autoPrintHolder());

        $this->expectException(HttpException::class);
        $board->claimAutoPrint('<script>', 'x');
    }

    public function test_auto_print_actions_require_the_bar_role(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]));
        $board = Livewire::test(BarBoard::class)->instance();

        $this->actingAs(User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]));

        $this->expectException(HttpException::class);
        $board->claimAutoPrint('hp-kasir-0002', 'HP kasir');
    }
}
