<?php

namespace App\Services\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderStateMachine
{
    /**
     * Run a change on a fresh copy of the order while its row is locked. The scheduler,
     * gateway webhooks and the cashier can all change one order at the same moment;
     * deciding on an old copy could cancel an order that was just paid.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function locked(Order $order, Closure $change): mixed
    {
        return DB::transaction(function () use ($order, $change): mixed {
            $current = Order::query()->lockForUpdate()->findOrFail($order->id);
            $order->setRawAttributes($current->getAttributes(), true);

            return $change();
        });
    }

    /**
     * Mark an order as paid. If order was already cancelled or expired, set needs_review.
     */
    public function markAsPaid(Order $order, ?User $confirmedBy = null): void
    {
        $this->locked($order, function () use ($order): void {
            if ($order->isPaid()) {
                return; // Idempotent
            }

            // If order is already cancelled, don't resurrect it. Flag for review!
            $order->update([
                'payment_status' => PaymentStatus::Paid,
                'paid_at' => now(),
                ...($order->order_status === OrderStatus::Cancelled
                    ? ['needs_review' => true]
                    : ['order_status' => OrderStatus::Confirmed]),
            ]);
        });
    }

    /**
     * The cashier received the money. An open gateway payment keeps its own status:
     * this money did not come through it, and paying that QR as well must be noticed.
     *
     * @return bool false when the order was already paid
     */
    public function confirmByCashier(Order $order): bool
    {
        return $this->locked($order, function () use ($order): bool {
            // The board may not have refreshed since the mismatch arrived.
            if ($order->hasAmountMismatch()) {
                throw new DomainException("Nominal pembayaran {$order->order_number} tidak cocok. Selesaikan lewat review.");
            }

            if ($order->isPaid()) {
                return false;
            }

            $order->payments()->updateOrCreate(
                ['gateway' => 'manual'],
                ['amount' => $order->total_amount, 'status' => PaymentStatus::Paid, 'paid_at' => now()],
            );
            $this->markAsPaid($order);

            return true;
        });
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

        return $this->locked($order, function () use ($order, $payment, $receivedAmount): bool {
            // Webhook and reconcile can both report the same settlement.
            if (in_array($payment->refresh()->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
                return true;
            }

            if (! $order->isPaid() && $receivedAmount !== $order->total_amount) {
                $payment->update(['received_amount' => $receivedAmount]);
                $order->update(['needs_review' => true]);

                Log::warning("Payment amount mismatch for {$order->order_number}", [
                    'expected' => $order->total_amount,
                    'received' => $receivedAmount,
                ]);

                return false;
            }

            $payment->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);

            if ($order->isPaid()) {
                $order->update(['needs_review' => true]);
                Log::warning("Second payment for {$order->order_number}", ['received' => $receivedAmount]);

                return true;
            }

            // If the order was already cancelled (late payment), this flags needs_review.
            $this->markAsPaid($order);

            return true;
        });
    }

    /**
     * The gateway closed a payment without receiving money (expired, denied, cancelled).
     */
    public function closeFromGateway(Payment $payment, PaymentStatus $status): void
    {
        $order = $payment->order;

        $this->locked($order, function () use ($order, $payment, $status): void {
            // Notifications can arrive late or out of order: received money stays received.
            if (in_array($payment->refresh()->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
                return;
            }

            $payment->update(['status' => $status]);
            $this->cancelIfUnpaid($order);
        });
    }

    /**
     * The gateway sent money back to the guest.
     */
    public function refundFromGateway(Payment $payment, bool $partial): void
    {
        $order = $payment->order;

        $this->locked($order, function () use ($order, $payment, $partial): void {
            if ($partial) {
                if ($order->isPaid()) {
                    $order->update(['needs_review' => true]);
                }

                return;
            }

            $payment->update(['status' => PaymentStatus::Refunded]);

            // After a double payment the other payment still pays the order.
            if ($order->isPaid() && ! $order->payments()->where('status', PaymentStatus::Paid)->exists()) {
                $this->markAsRefunded($order);
            }
        });
    }

    /**
     * The cashier checked an order under review.
     *
     * @return bool true when this sent the order to the bar
     */
    public function resolveReview(Order $order): bool
    {
        return $this->locked($order, function () use ($order): bool {
            if (! $order->needs_review) {
                throw new DomainException("Pesanan {$order->order_number} sudah tidak perlu review.");
            }

            $sendToBar = in_array($order->order_status, [OrderStatus::PendingPayment, OrderStatus::Cancelled], true);

            // Approving a mismatch means the cashier settled the difference with the guest.
            if ($order->hasAmountMismatch()) {
                $order->payments()->latest('id')->first()?->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
                $order->fill(['payment_status' => PaymentStatus::Paid, 'paid_at' => now()]);
            }

            $order->fill(['needs_review' => false]);
            if ($sendToBar) {
                $order->fill(['order_status' => OrderStatus::Confirmed]);
            }
            $order->save();

            return $sendToBar;
        });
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
        // A paid order may still be under review for a second payment; the food goes out anyway.
        if (! $order->isPaid()) {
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
            ->whereIn('order_status', self::UNDELIVERED)
            ->when($createdBefore, fn ($q) => $q->where('created_at', '<', $createdBefore))
            ->update(['order_status' => OrderStatus::Completed, 'updated_at' => now()]);
    }

    /**
     * Cancel an unpaid order and close its open payments.
     */
    public function cancelOrder(Order $order, string $reason = ''): void
    {
        $this->locked($order, function () use ($order): void {
            if ($order->isPaid()) {
                throw new DomainException('Pesanan yang sudah dibayar tidak dapat dibatalkan otomatis.');
            }

            $order->update([
                'order_status' => OrderStatus::Cancelled,
                'payment_status' => PaymentStatus::Expired,
                'needs_review' => false,
            ]);
            $order->payments()->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Expired]);
        });
    }

    /**
     * Cancel an order nobody paid in time. Orders the cashier has to decide on are left alone.
     */
    public function cancelIfUnpaid(Order $order): bool
    {
        return $this->locked($order, function () use ($order): bool {
            if ($order->payment_status !== PaymentStatus::Pending
                || $order->order_status !== OrderStatus::PendingPayment
                || $order->payment_claimed_at !== null
                || $order->needs_review) {
                return false;
            }

            $this->cancelOrder($order);

            return true;
        });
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
            'needs_review' => false,
        ]);
    }
}
