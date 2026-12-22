<?php

namespace App\Services\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Log;

class OrderStateMachine
{
    /**
     * Mark an order as paid. If order was already cancelled or expired, set needs_review.
     */
    public function markAsPaid(Order $order, ?User $confirmedBy = null): void
    {
        // If order is already cancelled, don't resurrect it. Flag for review!
        if ($order->order_status === OrderStatus::Cancelled) {
            $order->update([
                'payment_status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'needs_review' => true,
            ]);

            return;
        }

        if ($order->payment_status === PaymentStatus::Paid) {
            return; // Idempotent
        }

        $order->update([
            'payment_status' => PaymentStatus::Paid,
            'order_status' => OrderStatus::Confirmed,
            'paid_at' => now(),
        ]);
    }

    /**
     * Apply a settlement reported by a gateway. Money that does not match the order
     * total never pays the order: it is held for the cashier, who can see both amounts.
     *
     * @return bool false when the amount did not match
     */
    public function settleFromGateway(Payment $payment, int $receivedAmount): bool
    {
        $order = $payment->order;

        if (! $order->isPaid() && $receivedAmount !== $order->total_amount) {
            $payment->update(['received_amount' => $receivedAmount]);
            $order->update(['needs_review' => true]);

            Log::warning("Payment amount mismatch for {$order->order_number}", [
                'expected' => $order->total_amount,
                'received' => $receivedAmount,
            ]);

            return false;
        }

        if ($payment->status !== PaymentStatus::Paid) {
            $payment->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
        }

        // If the order was already cancelled (late payment), this flags needs_review.
        $this->markAsPaid($order);

        return true;
    }

    /**
     * Transition the order workflow status.
     */
    public function transitionOrderStatus(Order $order, OrderStatus $targetStatus): void
    {
        $current = $order->order_status;

        $allowedTransitions = [
            OrderStatus::PendingPayment->value => [OrderStatus::Confirmed->value, OrderStatus::Cancelled->value],
            OrderStatus::Confirmed->value => [OrderStatus::Preparing->value, OrderStatus::Cancelled->value],
            OrderStatus::Preparing->value => [OrderStatus::Ready->value],
            OrderStatus::Ready->value => [OrderStatus::Completed->value],
            OrderStatus::Completed->value => [],
            OrderStatus::Cancelled->value => [],
        ];

        $allowed = $allowedTransitions[$current->value] ?? [];

        if (! in_array($targetStatus->value, $allowed, true)) {
            throw new DomainException("Transisi status dari '{$current->label()}' ke '{$targetStatus->label()}' tidak diizinkan.");
        }

        $order->update([
            'order_status' => $targetStatus,
        ]);
    }

    /** Paid orders still waiting to reach the table. */
    public const UNDELIVERED = [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready];

    /**
     * The waiter brought the order to the table. Works from any kitchen step,
     * so the barista never has to touch the bar board.
     */
    public function markDelivered(Order $order): void
    {
        if (! $order->isPaid() || $order->needs_review) {
            throw new DomainException('Pesanan belum lunas atau masih diverifikasi kasir.');
        }

        if (! in_array($order->order_status, self::UNDELIVERED, true)) {
            throw new DomainException("Pesanan berstatus '{$order->order_status->label()}' tidak bisa ditandai diantar.");
        }

        $order->update(['order_status' => OrderStatus::Completed]);
    }

    /**
     * Undo a mistaken "Sudah diantar" tap: back to ready-to-deliver.
     */
    public function undoDelivered(Order $order): void
    {
        if ($order->order_status !== OrderStatus::Completed || ! $order->isPaid()) {
            throw new DomainException('Hanya pesanan yang sudah diantar yang bisa dikembalikan.');
        }

        $order->update(['order_status' => OrderStatus::Ready]);
    }

    /**
     * Close every paid order nobody marked as delivered. Used by the nightly
     * safety net (orders from before today) and by the manual "tutup semua".
     *
     * @return int number of orders closed
     */
    public function closeUndelivered(?\DateTimeInterface $createdBefore = null): int
    {
        return Order::query()
            ->where('payment_status', PaymentStatus::Paid)
            ->where('needs_review', false)
            ->whereIn('order_status', self::UNDELIVERED)
            ->when($createdBefore, fn ($q) => $q->where('created_at', '<', $createdBefore))
            ->update(['order_status' => OrderStatus::Completed, 'updated_at' => now()]);
    }

    /**
     * Cancel an unpaid order.
     */
    public function cancelOrder(Order $order, string $reason = ''): void
    {
        if ($order->payment_status === PaymentStatus::Paid) {
            throw new DomainException('Pesanan yang sudah dibayar tidak dapat dibatalkan otomatis.');
        }

        $order->update([
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Expired,
        ]);
    }

    /**
     * Mark order as refunded.
     */
    public function markAsRefunded(Order $order): void
    {
        if ($order->payment_status !== PaymentStatus::Paid) {
            throw new DomainException('Hanya pesanan yang sudah lunas yang dapat dikembalikan dananya (refund).');
        }

        $order->update([
            'payment_status' => PaymentStatus::Refunded,
            'order_status' => OrderStatus::Cancelled,
        ]);
    }
}
