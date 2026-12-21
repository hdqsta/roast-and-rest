<?php

namespace App\Console\Commands;

use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Bring a demo laptop back to a clean state before a presentation.
 * Menu, photos, categories, modifiers and tables are kept.
 */
class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Kosongkan pesanan, set semua menu tersedia, dan kembalikan akun demo (tidak bisa di production)';

    /** E-mail addresses of the accounts created by UserSeeder; every other account is removed. */
    private const DEMO_EMAILS = [
        'admin@coffeeshop.test',
        'kasir@coffeeshop.test',
        'barista@coffeeshop.test',
        'waiter@coffeeshop.test',
    ];

    public function handle(): int
    {
        // Hard stop: this deletes every order, which must never happen on the shop's real server.
        if (app()->isProduction()) {
            $this->error('demo:reset ditolak: APP_ENV=production. Perintah ini menghapus semua pesanan.');

            return self::FAILURE;
        }

        $password = (string) config('app.demo_password');
        if (trim($password) === '') {
            $this->error('demo:reset ditolak: DEMO_PASSWORD di .env kosong. Isi dulu kata sandi untuk akun demo.');

            return self::FAILURE;
        }

        $orders = Order::count();
        $extraUsers = User::whereNotIn('email', self::DEMO_EMAILS)->count();

        $this->line("Akan dihapus: {$orders} pesanan (beserta item dan pembayarannya), {$extraUsers} akun selain akun demo.");
        $this->line('Semua menu dan pilihan akan diset Tersedia. Menu, foto, kategori, dan meja tidak diubah.');

        if (! $this->option('force') && ! $this->confirm('Lanjutkan reset demo?')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($password): void {
            PaymentEvent::query()->delete();
            Order::query()->delete(); // cascades to items, item modifiers and payments
            Product::query()->update(['is_available' => true]);
            ModifierOption::query()->update(['is_available' => true]);
            User::whereNotIn('email', self::DEMO_EMAILS)->delete();
            (new UserSeeder)->run();
            // The seeder sets the development password; demo accounts get the one from .env.
            User::whereIn('email', self::DEMO_EMAILS)->update(['password' => Hash::make($password), 'remember_token' => null]);
        });

        $this->info('Demo siap. Akun: admin, kasir, barista, waiter (kata sandi: nilai DEMO_PASSWORD di .env).');

        return self::SUCCESS;
    }
}
