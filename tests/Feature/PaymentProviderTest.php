<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Customer\Checkout;
use App\Livewire\Customer\OrderStatus as GuestOrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Table;
use App\Services\Cart\CartService;
use App\Services\Order\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Requests and responses follow the examples in the providers' documentation.
 */
class PaymentProviderTest extends TestCase
{
    use RefreshDatabase;

    private function useGateway(string $name): void
    {
        config(['payment.default' => $name, 'payment.midtrans.server_key' => 'KEY', 'payment.xendit.secret_key' => 'KEY']);
    }

    private function tableWithFilledCart(): Table
    {
        app(CartService::class)->add(Product::factory()->create(['price' => 30000, 'is_available' => true]));

        return Table::factory()->create(['is_active' => true]);
    }

    public function test_xendit_qr_is_requested_with_the_documented_api_version(): void
    {
        $this->useGateway('xendit');
        Http::fake(['https://api.xendit.co/qr_codes' => Http::response(['id' => 'qr_1', 'status' => 'ACTIVE', 'qr_string' => 'QRIS-DATA'])]);

        $order = app(OrderService::class)->createOrderFromCart($this->tableWithFilledCart()->id);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('api-version', '2022-07-31')
            && $request['reference_id'] === $order->order_number
            && $request['amount'] === 33000
            && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $request['expires_at']) === 1
            && now()->diffInMinutes($request['expires_at']) > 13);
        $this->assertSame('qr_1', $order->latestPayment->provider_ref);
        $this->assertSame('QRIS-DATA', $order->latestPayment->qr_string);
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('xenditPayments')]
    public function test_reconcile_reads_xendit_payments_not_the_qr_status(array $body, PaymentStatus $expected): void
    {
        $this->useGateway('xendit');
        Http::fake(['https://api.xendit.co/qr_codes/qr_1/payments' => Http::response($body)]);
        $payment = Payment::factory()->create([
            'order_id' => Order::factory()->create(['total_amount' => 33000])->id,
            'gateway' => 'xendit',
            'provider_ref' => 'qr_1',
            'amount' => 33000,
        ]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame($expected, $payment->refresh()->status);
        $this->assertSame($expected, $payment->order->payment_status);
    }

    /** @return array<string, array{array<string, mixed>, PaymentStatus}> */
    public static function xenditPayments(): array
    {
        return [
            'sudah dibayar' => [['has_more' => false, 'data' => [['id' => 'qrpy_1', 'amount' => 33000, 'status' => 'SUCCEEDED', 'qr_id' => 'qr_1']]], PaymentStatus::Paid],
            'belum dibayar' => [['has_more' => false, 'data' => []], PaymentStatus::Pending],
        ];
    }

    /** @return array<string, array{string, ?array<string, string>, int}> */
    public static function brokenProviders(): array
    {
        return [
            'midtrans putus' => ['midtrans', null, 0],
            'midtrans kunci salah' => ['midtrans', ['status_code' => '401'], 401],
            'midtrans gagal dengan HTTP 200' => ['midtrans', ['status_code' => '402'], 200],
            'xendit putus' => ['xendit', null, 0],
            'xendit kunci salah' => ['xendit', ['error_code' => 'INVALID_API_KEY'], 401],
        ];
    }

    /** @param array<string, string>|null $body */
    #[DataProvider('brokenProviders')]
    public function test_guest_can_still_order_when_the_provider_fails(string $gateway, ?array $body, int $status): void
    {
        $this->useGateway($gateway);
        Http::fake(['*' => $body === null ? Http::failedConnection() : Http::response($body, $status)]);
        Log::spy();
        session(['table_id' => $this->tableWithFilledCart()->id]);

        Livewire::test(Checkout::class)->set('customerName', 'Rina')->call('placeOrder')->assertHasNoErrors();

        $order = Order::sole();
        $this->assertSame(OrderStatus::PendingPayment, $order->order_status);
        $this->assertSame($gateway, $order->latestPayment->gateway);
        Log::shouldHaveReceived('error')->once();
        Livewire::test(GuestOrderStatus::class, ['publicToken' => $order->public_token])
            ->assertSee('QRIS tidak tersedia. Silakan bayar di kasir.');
    }
}
