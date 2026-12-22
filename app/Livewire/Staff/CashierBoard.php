<?php

namespace App\Livewire\Staff;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Services\Order\OrderStateMachine;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class CashierBoard extends Component
{
    use WithPagination;

    public string $tab = 'active';

    public string $search = '';

    public function mount(): void
    {
        // Livewire actions bypass the route middleware, so authorise here too.
        abort_unless(auth()->user()?->hasRole(UserRole::Admin, UserRole::Cashier), 403, 'Hanya kasir dan admin yang dapat membuka papan kasir.');
    }

    /**
     * Polling hook to refresh orders view in real-time.
     */
    public function pollOrders(): void
    {
        // Polling hook
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function confirmPayment(int $orderId, OrderStateMachine $stateMachine): void
    {
        $order = Order::findOrFail($orderId);

        // The board may not have refreshed since the mismatch arrived.
        if ($order->hasAmountMismatch()) {
            session()->flash('error', "Nominal pembayaran {$order->order_number} tidak cocok. Selesaikan lewat review.");

            return;
        }

        if ($order->payment_status !== PaymentStatus::Paid) {
            $stateMachine->markAsPaid($order, auth()->user());

            if ($order->latestPayment) {
                $order->latestPayment->update([
                    'status' => PaymentStatus::Paid,
                    'paid_at' => now(),
                ]);
            }

            session()->flash('success', "Pembayaran untuk {$order->order_number} berhasil dikonfirmasi LUNAS.");
        }
    }

    public function cancelOrder(int $orderId, OrderStateMachine $stateMachine): void
    {
        $order = Order::findOrFail($orderId);

        if ($order->isPaid()) {
            session()->flash('error', 'Pesanan yang sudah lunas tidak dapat dibatalkan langsung.');

            return;
        }

        // Close the held payment too, or the next reconcile would flag the order again.
        if ($order->hasAmountMismatch()) {
            $order->update(['needs_review' => false]);
            $order->latestPayment?->update(['status' => PaymentStatus::Expired]);
        }

        $stateMachine->cancelOrder($order, 'Dibatalkan oleh kasir');
        session()->flash('success', "Pesanan {$order->order_number} telah dibatalkan.");
    }

    public function resolveReview(int $orderId): void
    {
        $order = Order::findOrFail($orderId);

        // Approving a mismatch means the cashier settled the difference with the guest.
        if ($order->hasAmountMismatch()) {
            $order->update(['payment_status' => PaymentStatus::Paid, 'paid_at' => now()]);
            $order->latestPayment?->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
        }

        $order->update([
            'needs_review' => false,
            'order_status' => OrderStatus::Confirmed,
        ]);

        session()->flash('success', "Review pesanan {$order->order_number} selesai. Pesanan diteruskan ke Bar.");
    }

    public function markCompleted(int $orderId, OrderStateMachine $stateMachine): void
    {
        $order = Order::findOrFail($orderId);

        if ($order->order_status === OrderStatus::Ready) {
            $stateMachine->transitionOrderStatus($order, OrderStatus::Completed);
            session()->flash('success', "Pesanan {$order->order_number} ditandai selesai.");
        }
    }

    public function render(): View
    {
        // Guest said "sudah bayar" first, then needs review, then other orders
        // waiting for payment confirmation, then the rest.
        $query = Order::with(['table', 'items.modifiers', 'latestPayment'])
            ->orderByRaw(
                'CASE WHEN payment_claimed_at IS NOT NULL AND payment_status = ? AND order_status = ? THEN 0
                    WHEN needs_review THEN 1
                    WHEN payment_status = ? AND order_status != ? THEN 2
                    ELSE 3 END',
                [PaymentStatus::Pending->value, OrderStatus::PendingPayment->value, PaymentStatus::Pending->value, OrderStatus::Cancelled->value],
            )
            // Longest-waiting open claim first; every other order gets NULL here.
            ->orderByRaw(
                'CASE WHEN payment_status = ? AND order_status = ? THEN payment_claimed_at END',
                [PaymentStatus::Pending->value, OrderStatus::PendingPayment->value],
            )
            ->latest()
            ->orderByDesc('id');

        // Search filter
        // "Meja 8", "meja 08" and "8" all mean table 08. A short number is a table
        // only: order numbers contain the date, so "%8%" would match most of them.
        $term = trim((string) preg_replace('/^meja\s*/i', '', trim($this->search)));
        if ($term !== '' && ctype_digit($term) && strlen($term) <= 3) {
            $n = ltrim($term, '0') ?: '0';
            $query->whereHas('table', fn ($t) => $t->whereIn('number', array_unique([$term, $n, str_pad($n, 2, '0', STR_PAD_LEFT)])));
        } elseif ($term !== '') {
            $query->where(function ($q) use ($term): void {
                $q->whereLike('order_number', "%{$term}%")
                    ->orWhereLike('customer_name', "%{$term}%")
                    ->orWhereHas('table', fn ($t) => $t->whereLike('number', "%{$term}%"));
            });
        }

        // Tab filter
        match ($this->tab) {
            'needs_review' => $query->where('needs_review', true),
            'pending' => $query->where('payment_status', PaymentStatus::Pending)
                ->where('order_status', '!=', OrderStatus::Cancelled),
            'paid' => $query->where('payment_status', PaymentStatus::Paid)
                ->whereIn('order_status', [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready]),
            'history' => $query->whereIn('order_status', [OrderStatus::Completed, OrderStatus::Cancelled]),
            default => $query->where(fn ($q) => $q
                ->whereNotIn('order_status', [OrderStatus::Completed, OrderStatus::Cancelled])
                ->orWhere('needs_review', true)),
        };

        $orders = $query->paginate(15);

        // Daily stats
        $stats = [
            'pending_count' => Order::where('payment_status', PaymentStatus::Pending)
                ->where('order_status', '!=', OrderStatus::Cancelled)
                ->createdToday()
                ->count(),
            'review_count' => Order::where('needs_review', true)->count(),
            'paid_today_count' => Order::where('payment_status', PaymentStatus::Paid)
                ->createdToday()
                ->count(),
            'revenue_today' => Order::where('payment_status', PaymentStatus::Paid)
                ->createdToday()
                ->sum('total_amount'),
        ];

        return view('livewire.staff.cashier-board', [
            'orders' => $orders,
            'stats' => $stats,
        ]);
    }
}
