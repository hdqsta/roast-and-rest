<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Customer\OrderStatus as OrderStatusPage;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderStatusPollingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{OrderStatus, PaymentStatus, bool, ?string}> */
    public static function cases(): array
    {
        return [
            'waiting for payment' => [OrderStatus::PendingPayment, PaymentStatus::Pending, false, 'wire:poll.3s'],
            'paid, waiting for bar' => [OrderStatus::Confirmed, PaymentStatus::Paid, false, 'wire:poll.10s'],
            'preparing' => [OrderStatus::Preparing, PaymentStatus::Paid, false, 'wire:poll.10s'],
            'ready' => [OrderStatus::Ready, PaymentStatus::Paid, false, 'wire:poll.10s'],
            'paid late, under review' => [OrderStatus::Cancelled, PaymentStatus::Paid, true, 'wire:poll.10s'],
            'completed' => [OrderStatus::Completed, PaymentStatus::Paid, false, null],
            'cancelled' => [OrderStatus::Cancelled, PaymentStatus::Expired, false, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_polling_interval_follows_the_order_state(OrderStatus $status, PaymentStatus $payment, bool $review, ?string $expected): void
    {
        $order = Order::factory()->create([
            'order_status' => $status,
            'payment_status' => $payment,
            'needs_review' => $review,
            'expires_at' => now()->addMinutes(10),
        ]);

        $page = Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token]);

        if ($expected === null) {
            $page->assertDontSeeHtml('wire:poll');
        } else {
            $page->assertSeeHtml($expected);
        }
    }

    public function test_polling_stops_once_the_order_is_completed(): void
    {
        $order = Order::factory()->paid()->create(['order_status' => OrderStatus::Ready]);
        $page = Livewire::test(OrderStatusPage::class, ['publicToken' => $order->public_token])
            ->assertSeeHtml('wire:poll.10s');

        $order->update(['order_status' => OrderStatus::Completed]);

        $page->call('checkPaymentStatus')->assertDontSeeHtml('wire:poll');
    }
}
