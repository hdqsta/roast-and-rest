<?php

namespace Tests\Feature;

use App\Livewire\Customer\Menu;
use App\Models\Product;
use App\Models\Table;
use App\Services\Cart\CartService;
use App\Services\Order\OrderPricingService;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MenuSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(MenuSeeder::class);
        $table = Table::factory()->create(['is_active' => true]);
        $this->withSession(['table_id' => $table->id, 'table_number' => $table->number]);
    }

    public function test_latte_sheet_shows_add_on_group_and_prices(): void
    {
        $latte = Product::where('name', 'Caffe Latte')->first();

        $component = Livewire::test(Menu::class)
            ->call('openProductModal', $latte->id)
            ->assertSeeInOrder(['Suhu', 'Dingin', 'Panas', 'Add-on', 'Extra Shot', '+Rp 6.000'])
            ->assertSeeText('Tambah ke keranjang · Rp 26.000');

        $shot = $latte->modifierGroups->firstWhere('name', 'Add-on')->options->firstWhere('name', 'Extra Shot');

        $component
            ->set('selectedModifiers.'.$shot->modifier_group_id, [$shot->id])
            ->assertSeeText('Tambah ke keranjang · Rp 32.000')
            ->call('addToCart')
            ->assertSet('showModal', false);

        $this->assertSame(32000, app(CartService::class)->total());
    }

    public function test_required_groups_default_to_the_first_option_and_keep_their_order(): void
    {
        $rice = Product::where('name', 'Nasi Goreng Asap')->first();
        $egg = $rice->modifierGroups->firstWhere('name', 'Tambahan')->options->firstWhere('name', 'Telur Mata Sapi');

        Livewire::test(Menu::class)
            ->call('openProductModal', $rice->id)
            ->set('selectedModifiers.'.$egg->modifier_group_id, [$egg->id])
            ->call('addToCart')
            ->assertHasNoErrors();

        $item = collect(app(CartService::class)->get())->first();
        $this->assertSame(['Sedang', 'Telur Mata Sapi'], array_column($item['modifiers'], 'option_name'));

        // Snapshot pesanan (struk, papan bar) memakai urutan yang sama.
        $priced = app(OrderPricingService::class)->calculate(app(CartService::class)->get());
        $this->assertSame(['Sedang', 'Telur Mata Sapi'], array_column($priced['items'][0]['modifiers'], 'option_name'));
    }
}
