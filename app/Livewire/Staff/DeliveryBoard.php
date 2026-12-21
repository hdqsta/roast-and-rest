<?php

namespace App\Livewire\Staff;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Services\Order\OrderStateMachine;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Waiter screen: paid orders waiting to reach the table, one tap to mark them
 * delivered. The barista works from the printed ticket and never has to touch
 * a screen; this tap is what finishes the order for the guest.
 */
#[Layout('layouts.app')]
class DeliveryBoard extends Component
{
    public function mount(): void
    {
        $this->authorizeStaff();
    }

    public function markDelivered(int $orderId, OrderStateMachine $stateMachine): void
    {
        $this->authorizeStaff();
        $order = Order::with('table')->findOrFail($orderId);

        try {
            $stateMachine->markDelivered($order);
            session()->flash('success', "Meja {$order->table?->number}: pesanan {$order->order_number} sudah diantar.");
        } catch (DomainException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function undoDelivered(int $orderId, OrderStateMachine $stateMachine): void
    {
        $this->authorizeStaff();
        $order = Order::findOrFail($orderId);

        try {
            $stateMachine->undoDelivered($order);
            session()->flash('success', "Pesanan {$order->order_number} dikembalikan ke daftar antar.");
        } catch (DomainException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    /**
     * Manual version of the nightly safety net, e.g. at closing time.
     */
    public function closeAll(OrderStateMachine $stateMachine): void
    {
        abort_unless(auth()->user()?->hasRole(UserRole::Admin, UserRole::Cashier), 403, 'Hanya admin dan kasir yang dapat menandai semua pesanan selesai.');

        $count = $stateMachine->closeUndelivered();
        session()->flash('success', $count === 0 ? 'Tidak ada pesanan di daftar antar.' : "{$count} pesanan ditandai sudah diantar.");
    }

    private function authorizeStaff(): void
    {
        // Livewire actions bypass the route middleware, so authorise every call.
        abort_unless(auth()->user()?->hasRole(UserRole::Admin, UserRole::Cashier, UserRole::Bar, UserRole::Waiter), 403, 'Hanya staf yang dapat membuka daftar antar.');
    }

    public function render(): View
    {
        $waiting = Order::query()
            ->with(['table:id,number', 'items.modifiers'])
            ->where('payment_status', PaymentStatus::Paid)
            ->where('needs_review', false)
            ->whereIn('order_status', OrderStateMachine::UNDELIVERED)
            ->orderBy('paid_at')
            ->get();

        $recent = Order::query()
            ->with('table:id,number')
            ->where('payment_status', PaymentStatus::Paid)
            ->where('order_status', OrderStatus::Completed)
            ->where('updated_at', '>=', now()->subMinutes(30))
            ->latest('updated_at')
            ->limit(5)
            ->get();

        return view('livewire.staff.delivery-board', [
            'waiting' => $waiting,
            'recent' => $recent,
            'canCloseAll' => auth()->user()->hasRole(UserRole::Admin, UserRole::Cashier),
        ]);
    }
}
