<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Table;
use App\Models\User;
use App\Services\Payment\MidtransGateway;
use App\Services\Payment\XenditGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableQrTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    public function test_print_page_shows_a_locally_rendered_card_for_every_active_table(): void
    {
        Table::factory()->create(['number' => '01', 'is_active' => true]);
        Table::factory()->create(['number' => '02', 'is_active' => true]);
        Table::factory()->create(['number' => '09', 'is_active' => false]);

        $this->actingAs($this->admin())
            ->get(route('staff.tables.qr'))
            ->assertOk()
            ->assertSee('Meja 01')
            ->assertSee('Meja 02')
            ->assertDontSee('Meja 09')
            ->assertSee('<svg', false)
            ->assertSee('Cetak / simpan PDF')
            ->assertDontSee('qrserver');
    }

    public function test_print_page_can_show_a_single_table(): void
    {
        $table = Table::factory()->create(['number' => '07']);
        Table::factory()->create(['number' => '08']);

        $this->actingAs($this->admin())
            ->get(route('staff.tables.qr', ['table' => $table->id]))
            ->assertOk()
            ->assertSee('Meja 07')
            ->assertDontSee('Meja 08');
    }

    public function test_table_qr_can_be_downloaded_as_svg(): void
    {
        $table = Table::factory()->create(['number' => 'VIP-1']);

        $response = $this->actingAs($this->admin())->get(route('staff.tables.qr.svg', $table));

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Disposition', 'attachment; filename="QR_Meja_VIP-1.svg"');
        $this->assertStringContainsString('<svg', $response->getContent());
    }

    public function test_only_admin_can_print_table_qr(): void
    {
        $table = Table::factory()->create();
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);

        $this->actingAs($cashier)->get(route('staff.tables.qr'))->assertForbidden();
        $this->actingAs($cashier)->get(route('staff.tables.qr.svg', $table))->assertForbidden();
    }

    public function test_table_manager_no_longer_uses_an_external_qr_service(): void
    {
        Table::factory()->create(['number' => '03']);

        $this->actingAs($this->admin())
            ->get(route('staff.tables'))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertDontSee('qrserver');
    }

    public function test_dynamic_gateways_do_not_build_third_party_qr_urls(): void
    {
        config(['payment.midtrans.server_key' => '', 'payment.xendit.secret_key' => '']);
        $order = Order::factory()->create();

        foreach ([new MidtransGateway, new XenditGateway] as $gateway) {
            $intent = $gateway->createPayment($order);
            $this->assertNull($intent->qrUrl);
            $this->assertNotEmpty($intent->qrString);
        }
    }

    public function test_payment_page_renders_dynamic_qris_locally(): void
    {
        $order = Order::factory()->create([
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'expires_at' => now()->addMinutes(10),
        ]);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'amount' => $order->total_amount,
            'status' => PaymentStatus::Pending,
            'qr_string' => '00020101021226670016COM.NOBUBANK.WWW',
        ]);

        $this->get(route('customer.order.status', $order->public_token))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertDontSee('qrserver');
    }

    public function test_printed_and_downloaded_table_qr_carry_the_logo(): void
    {
        $table = Table::factory()->create(['number' => '01', 'is_active' => true]);
        $admin = $this->admin();

        $print = $this->actingAs($admin)->get(route('staff.tables.qr'))->assertOk()->getContent();
        $download = $this->actingAs($admin)->get(route('staff.tables.qr.svg', $table))->assertOk()->getContent();

        $this->assertSame(1, substr_count($print, 'class="qr-logo"'));
        $this->assertSame(1, substr_count($download, 'class="qr-logo"'));
        $this->assertNotFalse(simplexml_load_string($download), 'Downloaded QR must be valid XML.');
    }
}
