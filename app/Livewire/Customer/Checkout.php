<?php

namespace App\Livewire\Customer;

use App\Services\Cart\CartService;
use App\Services\Order\OrderPricingService;
use App\Services\Order\OrderService;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.customer')]
class Checkout extends Component
{
    public string $customerName = '';

    public string $orderNotes = '';

    public function mount(CartService $cartService): void
    {
        if ($cartService->count() === 0) {
            $this->redirect(route('customer.menu'), navigate: true);
        }

        // Prefill for a second order from the same phone.
        $this->customerName = (string) session('customer_name', '');
    }

    public function placeOrder(OrderService $orderService, CartService $cartService): void
    {
        if ($cartService->count() === 0) {
            $this->addError('cart', 'Keranjang Anda kosong.');

            return;
        }

        $this->customerName = trim(preg_replace('/\s+/', ' ', $this->customerName));
        $this->validate(
            ['customerName' => ['required', 'string', 'max:60']],
            ['customerName.required' => 'Isi nama pemesan supaya pesanan bisa dipanggil.'],
            ['customerName' => 'nama pemesan'],
        );

        $tableId = session('table_id');
        if (! $tableId) {
            $this->redirect(route('customer.menu'));

            return;
        }

        try {
            $order = $orderService->createOrderFromCart(
                (int) $tableId,
                $this->orderNotes,
                $this->customerName,
            );
            session(['customer_name' => $this->customerName]);
            MyOrders::remember([$order->public_token]);

            $this->redirect(route('customer.order.status', ['publicToken' => $order->public_token]), navigate: true);
        } catch (DomainException $e) {
            $this->addError('order', $e->getMessage());
        }
    }

    public function render(CartService $cartService, OrderPricingService $pricing): View
    {
        return view('livewire.customer.checkout', [
            'cartItems' => $cartService->get(),
            'totalQuantity' => $cartService->count(),
            'totals' => $pricing->totals($cartService->total()),
            'tableNumber' => session('table_number', '-'),
        ]);
    }
}
