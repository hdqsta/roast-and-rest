<?php

namespace App\Livewire\Customer;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Enums\PaymentStatus as PaymentStatusEnum;
use App\Models\Order;
use App\Services\Order\OrderStateMachine;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.customer')]
class OrderStatus extends Component
{
    public string $publicToken = '';

    public function mount(string $publicToken): void
    {
        $this->publicToken = $publicToken;
        $this->getOrder();

        // Opening a status link adds it to this phone's "Pesanan saya".
        MyOrders::remember([$publicToken]);
    }

    public function getOrder(): Order
    {
        return Order::with(['items.modifiers', 'table', 'latestPayment'])
            ->where('public_token', $this->publicToken)
            ->firstOrFail();
    }

    public function checkPaymentStatus(): void
    {
        // Polling hook to re-render component state in real-time
    }

    /**
     * Guest says they paid the static QRIS. Only flags the order for the cashier:
     * it stays pending (never reaches the bar) until the cashier confirms.
     */
    public function claimPaid(): void
    {
        $order = $this->getOrder();

        // Without a configured static QRIS the guest pays at the cashier, so there is nothing to claim.
        if ($order->latestPayment?->gateway !== 'manual'
            || ! $order->latestPayment->qr_url
            || $order->payment_status !== PaymentStatusEnum::Pending
            || $order->order_status !== OrderStatusEnum::PendingPayment
            || $order->payment_claimed_at !== null) {
            return;
        }

        $order->update(['payment_claimed_at' => now()]);
    }

    /**
     * Demo-only helper that self-confirms a pending order. Disabled outside local
     * and testing environments so a guest can never mark their own order as paid.
     */
    public function simulatePayment(OrderStateMachine $stateMachine): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $order = $this->getOrder();

        if ($order->payment_status === PaymentStatusEnum::Pending) {
            $stateMachine->markAsPaid($order);

            if ($order->latestPayment) {
                $order->latestPayment->update([
                    'status' => PaymentStatusEnum::Paid,
                    'paid_at' => now(),
                ]);
            }

            session()->flash('success', 'Pembayaran berhasil dikonfirmasi!');
        }
    }

    /**
     * Seconds between refreshes: fast while waiting for payment, slower once
     * paid, none when the order is finished (a paid order under cashier
     * review may still be sent to the bar, so it keeps polling).
     */
    public static function pollSeconds(Order $order): ?int
    {
        return match ($order->order_status) {
            OrderStatusEnum::PendingPayment => 3,
            OrderStatusEnum::Completed => null,
            OrderStatusEnum::Cancelled => $order->needs_review ? 10 : null,
            default => 10,
        };
    }

    public function render(): View
    {
        $order = $this->getOrder();

        return view('livewire.customer.order-status', [
            'order' => $order,
            'pollSeconds' => self::pollSeconds($order),
        ]);
    }
}
