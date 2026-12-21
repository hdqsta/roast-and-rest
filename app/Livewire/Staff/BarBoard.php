<?php

namespace App\Livewire\Staff;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Services\Order\OrderStateMachine;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class BarBoard extends Component
{
    /**
     * Statuses whose tickets still belong on the bar, and therefore still need a
     * printed receipt.
     *
     * @var list<OrderStatus>
     */
    private const PRINTABLE_STATUSES = [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready];

    /** Cache key holding the one device allowed to auto-print receipts. */
    public const AUTOPRINT_KEY = 'bar.autoprint.device';

    public function mount(): void
    {
        $this->authorizeBar();
    }

    private function authorizeBar(): void
    {
        // Livewire actions bypass the route middleware, so authorise every call.
        abort_unless(auth()->user()?->hasRole(UserRole::Admin, UserRole::Bar), 403, 'Hanya barista dan admin yang dapat membuka papan bar.');
    }

    /**
     * Called by the browser every few seconds. Refreshes the queue and returns
     * who holds auto-print; unprinted receipts go only to that device.
     *
     * When nobody holds it (e.g. after a cache clear) a device that still has
     * auto-print switched on ($reclaimLabel given) takes it back.
     *
     * @return array{holder: array{id: string, label: string, since: string}|null, receipts: list<array{id: int, url: string, table: string}>}
     */
    public function pollBarQueue(string $deviceId = '', ?string $reclaimLabel = null): array
    {
        $this->authorizeBar();

        $deviceId = $this->cleanDeviceId($deviceId);

        if ($deviceId !== '' && $reclaimLabel !== null && Cache::get(self::AUTOPRINT_KEY) === null) {
            $this->storeHolder($deviceId, $reclaimLabel);
        }

        return $this->autoPrintState($deviceId);
    }

    /**
     * This device becomes the only auto-printer; any other device loses it.
     *
     * @return array{holder: array{id: string, label: string, since: string}|null, receipts: list<array{id: int, url: string, table: string}>}
     */
    public function claimAutoPrint(string $deviceId, string $label): array
    {
        $this->authorizeBar();

        $deviceId = $this->cleanDeviceId($deviceId);
        abort_if($deviceId === '', 422);

        $this->storeHolder($deviceId, $label);

        return $this->autoPrintState($deviceId);
    }

    /**
     * Switch auto-print off. Only the current holder can release it.
     */
    public function releaseAutoPrint(string $deviceId): void
    {
        $this->authorizeBar();

        if (($this->autoPrintHolder()['id'] ?? null) === $this->cleanDeviceId($deviceId)) {
            Cache::forget(self::AUTOPRINT_KEY);
        }
    }

    /**
     * @return array{id: string, label: string, since: string}|null
     */
    public function autoPrintHolder(): ?array
    {
        $holder = Cache::get(self::AUTOPRINT_KEY);

        return is_array($holder) ? $holder : null;
    }

    /**
     * @return array{holder: array{id: string, label: string, since: string}|null, receipts: list<array{id: int, url: string, table: string}>}
     */
    private function autoPrintState(string $deviceId): array
    {
        $holder = $this->autoPrintHolder();

        return [
            'holder' => $holder,
            'receipts' => $deviceId !== '' && ($holder['id'] ?? null) === $deviceId ? $this->pendingReceipts() : [],
        ];
    }

    private function storeHolder(string $deviceId, string $label): void
    {
        Cache::forever(self::AUTOPRINT_KEY, [
            'id' => $deviceId,
            'label' => Str::limit(trim(strip_tags($label)) ?: 'Perangkat', 40, ''),
            'since' => now()->format('H:i'),
        ]);
    }

    private function cleanDeviceId(string $deviceId): string
    {
        // Random id generated in the browser's localStorage; keep it boring.
        return preg_match('/^[A-Za-z0-9-]{8,64}$/', $deviceId) ? $deviceId : '';
    }

    /**
     * Paid tickets that have not been printed yet, ready for the auto-print hook.
     *
     * @return list<array{id: int, url: string, table: string}>
     */
    public function pendingReceipts(): array
    {
        return Order::with('table')
            ->where('payment_status', PaymentStatus::Paid)
            ->whereNull('receipt_printed_at')
            ->whereIn('order_status', self::PRINTABLE_STATUSES)
            ->oldest()
            ->get()
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'url' => route('staff.orders.receipt', $order),
                'table' => (string) ($order->table->number ?? '-'),
            ])
            ->values()
            ->all();
    }

    public function startPreparing(int $orderId, OrderStateMachine $stateMachine): void
    {
        $order = Order::findOrFail($orderId);

        // Security check: only paid orders can be prepared by bar
        if (! $order->isPaid()) {
            session()->flash('error', 'Pesanan belum lunas!');

            return;
        }

        if ($order->order_status === OrderStatus::Confirmed) {
            $stateMachine->transitionOrderStatus($order, OrderStatus::Preparing);
            session()->flash('success', "Pesanan {$order->order_number} mulai diracik.");
        }
    }

    public function markReady(int $orderId, OrderStateMachine $stateMachine): void
    {
        $order = Order::findOrFail($orderId);

        if (! $order->isPaid()) {
            session()->flash('error', 'Pesanan belum lunas!');

            return;
        }

        if ($order->order_status === OrderStatus::Preparing) {
            $stateMachine->transitionOrderStatus($order, OrderStatus::Ready);
            session()->flash('success', "Pesanan {$order->order_number} siap disajikan ke Meja {$order->table->number}.");
        }
    }

    public function markCompleted(int $orderId, OrderStateMachine $stateMachine): void
    {
        $order = Order::findOrFail($orderId);

        if ($order->order_status === OrderStatus::Ready) {
            $stateMachine->transitionOrderStatus($order, OrderStatus::Completed);
            session()->flash('success', "Pesanan {$order->order_number} sudah diantar.");
        }
    }

    public function render(): View
    {
        // Strictly ONLY PAID orders, first paid first served.
        $orders = Order::with(['table', 'items.modifiers'])
            ->where('payment_status', PaymentStatus::Paid)
            ->whereIn('order_status', self::PRINTABLE_STATUSES)
            ->orderByRaw('COALESCE(paid_at, created_at)')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Order $order): string => $order->order_status->value);

        return view('livewire.staff.bar-board', [
            'orders' => $orders,
        ]);
    }
}
