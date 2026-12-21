<?php

namespace App\Livewire\Customer;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Pesanan saya": every order this phone placed today, so a second order does
 * not hide the first one. Only orders whose secret token the phone holds are
 * shown; anything else goes through the rate-limited order-number lookup.
 */
#[Layout('layouts.customer')]
class MyOrders extends Component
{
    private const SESSION_KEY = 'my_orders';

    private const MAX_TOKENS = 20;

    public string $lookup = '';

    #[Locked]
    public ?int $foundId = null;

    /**
     * Add tokens to this phone's server-side list and return the full list.
     *
     * @param  array<int, mixed>  $tokens
     * @return array<int, string>
     */
    public static function remember(array $tokens): array
    {
        $valid = array_filter($tokens, fn ($t): bool => is_string($t) && preg_match('/^[A-Za-z0-9]{16,64}$/', $t) === 1);
        $merged = array_values(array_unique([...session(self::SESSION_KEY, []), ...$valid]));
        $merged = array_slice($merged, -self::MAX_TOKENS);
        session([self::SESSION_KEY => $merged]);

        return $merged;
    }

    /**
     * Today's orders of this phone, newest first.
     *
     * @return Collection<int, Order>
     */
    public static function todaysOrders(): Collection
    {
        $tokens = session(self::SESSION_KEY, []);

        return $tokens === [] ? collect() : Order::query()
            ->whereIn('public_token', $tokens)
            ->createdToday()
            ->with(['table:id,number', 'items:id,order_id,product_name,quantity'])
            ->latest()
            ->get();
    }

    public static function isActive(Order $order): bool
    {
        return ! in_array($order->order_status, [OrderStatus::Completed, OrderStatus::Cancelled], true) || $order->needs_review;
    }

    /**
     * Called once by the page with the tokens saved in the browser.
     *
     * @param  array<int, mixed>  $tokens
     */
    public function sync(array $tokens): void
    {
        self::remember(array_slice($tokens, 0, self::MAX_TOKENS));
    }

    public function findOrder(): void
    {
        $this->resetErrorBag('lookup');
        $number = Str::upper(trim($this->lookup));

        if ($number === '') {
            $this->addError('lookup', 'Isi nomor order dari struk.');

            return;
        }

        // Order numbers are short enough to guess, so lookups are throttled per phone.
        $key = 'order-lookup:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('lookup', 'Terlalu banyak pencarian. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.');

            return;
        }
        RateLimiter::hit($key, 60);

        $order = Order::where('order_number', $number)->where('created_at', '>=', now()->subDays(2))->first();

        if (! $order) {
            $this->foundId = null;
            $this->addError('lookup', 'Nomor order tidak ditemukan. Cek lagi nomor di struk.');

            return;
        }

        $this->foundId = $order->id;
    }

    public function render(): View
    {
        $orders = self::todaysOrders();
        $found = $this->foundId ? Order::with('items:id,order_id,product_name,quantity')->find($this->foundId) : null;

        $watching = $orders->contains(fn (Order $o): bool => self::isActive($o)) || ($found && self::isActive($found));

        return view('livewire.customer.my-orders', [
            'orders' => $orders,
            'found' => $found,
            'watching' => $watching,
            'tokens' => $orders->pluck('public_token')->all(),
        ]);
    }
}
