<?php

namespace App\Livewire\Staff;

use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    /** Labels for today's order flow, in the order an order moves through. */
    private const FLOW = [
        'pending_payment' => 'Menunggu bayar',
        'confirmed' => 'Dikonfirmasi',
        'preparing' => 'Diproses',
        'ready' => 'Siap diantar',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    public function render(): View
    {
        $user = auth()->user();

        $counts = Order::query()
            ->createdToday()
            ->selectRaw('order_status, count(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status');

        $flow = collect(self::FLOW)->map(fn (string $label, string $status): array => [
            'label' => $label,
            'count' => (int) ($counts[$status] ?? 0),
        ]);

        $recent = Order::query()
            ->with(['table:id,number', 'items:id,order_id,product_name,quantity'])
            ->createdToday()
            ->latest()
            ->limit(6)
            ->get();

        $canSeeRevenue = $user->hasRole(UserRole::Admin, UserRole::Cashier);

        return view('livewire.staff.dashboard', [
            'user' => $user,
            'flow' => $flow,
            'recent' => $recent,
            'revenue' => $canSeeRevenue
                ? (int) Order::where('payment_status', PaymentStatus::Paid)->createdToday()->sum('total_amount')
                : null,
            'statusLabels' => self::FLOW,
            'shortcuts' => $this->shortcuts($user),
        ]);
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function shortcuts($user): array
    {
        return array_values(array_filter([
            ['staff.cashier', 'Kasir', 'Konfirmasi pembayaran QRIS dan cetak struk.', $user->hasRole(UserRole::Admin, UserRole::Cashier)],
            ['staff.bar', 'Bar station', 'Antrean pesanan yang sudah dibayar.', $user->hasRole(UserRole::Admin, UserRole::Bar)],
            ['staff.delivery', 'Antar', 'Pesanan lunas yang perlu diantar ke meja.', true],
            ['staff.stock', 'Stok', 'Tandai menu dan pilihan yang habis.', $user->hasRole(UserRole::Admin, UserRole::Cashier, UserRole::Bar)],
            ['staff.products', 'Menu produk', 'Menu, harga, foto, dan kategori.', $user->isAdmin()],
            ['staff.modifiers', 'Varian modifier', 'Suhu, rasa, add-on, saus, dan sides.', $user->isAdmin()],
            ['staff.tables', 'Meja & QR', 'Nomor meja dan QR untuk ditempel.', $user->isAdmin()],
            ['staff.users', 'Akun staf', 'Akun kasir, barista, dan admin.', $user->isAdmin()],
        ], fn (array $item): bool => $item[3]));
    }
}
