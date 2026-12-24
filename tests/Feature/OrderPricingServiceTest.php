<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Services\Order\OrderPricingService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderPricingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_calculates_order_pricing_accurately_with_modifiers(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Caramel Macchiato',
            'price' => 30000,
            'is_available' => true,
        ]);

        $group = ModifierGroup::factory()->create(['name' => 'Size', 'is_required' => true]);
        $optLarge = ModifierOption::factory()->create([
            'modifier_group_id' => $group->id,
            'name' => 'Large (+5k)',
            'price_delta' => 5000,
        ]);
        $product->modifierGroups()->attach($group->id);

        $cartItems = [
            'item_1' => [
                'product_id' => $product->id,
                'quantity' => 2,
                'notes' => 'Extra hot',
                'modifiers' => [
                    [
                        'group_id' => $group->id,
                        'option_id' => $optLarge->id,
                    ],
                ],
            ],
        ];

        $pricingService = app(OrderPricingService::class);
        $result = $pricingService->calculate($cartItems);

        // Unit price = 30000 + 5000 = 35000
        // Line total = 35000 * 2 = 70000, tax 10% = 7000
        $this->assertSame(70000, $result['subtotal']);
        $this->assertSame(7000, $result['tax_amount']);
        $this->assertSame(77000, $result['total_amount']);
        $this->assertCount(1, $result['items']);

        $item = $result['items'][0];
        $this->assertSame('Caramel Macchiato', $item['product_name']);
        $this->assertSame(35000, $item['unit_price']);
        $this->assertSame(2, $item['quantity']);
        $this->assertSame(70000, $item['line_total']);
        $this->assertSame('Extra hot', $item['notes']);
        $this->assertCount(1, $item['modifiers']);
        $this->assertSame('Size', $item['modifiers'][0]['group_name']);
        $this->assertSame('Large (+5k)', $item['modifiers'][0]['option_name']);
        $this->assertSame(5000, $item['modifiers'][0]['price_delta']);
    }

    public function test_tax_is_charged_once_on_subtotal_across_items_and_modifiers(): void
    {
        $latte = Product::factory()->create(['price' => 37000, 'is_available' => true]);
        $fries = Product::factory()->create(['price' => 25000, 'is_available' => true]);
        $group = ModifierGroup::factory()->create(['name' => 'Add-on', 'is_required' => false, 'max_select' => 2]);
        $whip = ModifierOption::factory()->create(['modifier_group_id' => $group->id, 'price_delta' => 10000, 'is_available' => true]);
        $gula = ModifierOption::factory()->create(['modifier_group_id' => $group->id, 'price_delta' => 5000, 'is_available' => true]);

        $latte->modifierGroups()->attach($group->id);

        $result = app(OrderPricingService::class)->calculate([
            'a' => ['product_id' => $latte->id, 'quantity' => 3, 'modifiers' => [$whip->id, $gula->id]],
            'b' => ['product_id' => $fries->id, 'quantity' => 1],
        ]);

        // (37000 + 10000 + 5000) * 3 + 25000 = 181000; 10% = 18100
        $this->assertSame(181000, $result['subtotal']);
        $this->assertSame(18100, $result['tax_amount']);
        $this->assertSame(199100, $result['total_amount']);
    }

    public function test_tax_rounds_half_up_to_whole_rupiah(): void
    {
        $service = app(OrderPricingService::class);

        config(['payment.tax_rate' => 10]);
        $this->assertSame(['subtotal' => 12345, 'tax_amount' => 1235, 'total_amount' => 13580], $service->totals(12345));
        $this->assertSame(123, $service->totals(1234)['tax_amount']);

        config(['payment.tax_rate' => 11]);
        $this->assertSame(1358, $service->totals(12345)['tax_amount']); // 1357.95
    }

    public function test_tax_rate_zero_disables_tax(): void
    {
        config(['payment.tax_rate' => 0]);

        $this->assertSame(
            ['subtotal' => 52000, 'tax_amount' => 0, 'total_amount' => 52000],
            app(OrderPricingService::class)->totals(52000)
        );
    }

    public function test_throws_exception_if_product_becomes_unavailable(): void
    {
        $product = Product::factory()->create([
            'name' => 'Pastry Croissant',
            'price' => 20000,
            'is_available' => false, // Out of stock!
        ]);

        $cartItems = [
            'item_1' => [
                'product_id' => $product->id,
                'quantity' => 1,
                'modifiers' => [],
                'notes' => null,
            ],
        ];

        $pricingService = app(OrderPricingService::class);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("Produk 'Pastry Croissant' sedang habis dan tidak dapat dipesan.");

        $pricingService->calculate($cartItems);
    }

    public function test_option_from_another_product_is_rejected(): void
    {
        $product = Product::factory()->create(['price' => 30000, 'is_available' => true]);
        $discount = ModifierOption::factory()->create(['price_delta' => -10000]);

        $this->expectException(DomainException::class);

        app(OrderPricingService::class)->calculate([['product_id' => $product->id, 'modifiers' => [$discount->id]]]);
    }

    public function test_required_group_cannot_be_skipped(): void
    {
        $product = Product::factory()->create(['is_available' => true]);
        $group = ModifierGroup::factory()->required()->create(['name' => 'Ukuran']);
        ModifierOption::factory()->create(['modifier_group_id' => $group->id]);
        $product->modifierGroups()->attach($group->id);

        $this->expectExceptionObject(new DomainException("Pilih Ukuran untuk {$product->name}."));

        app(OrderPricingService::class)->calculate([['product_id' => $product->id]]);
    }

    public function test_more_options_than_allowed_are_rejected(): void
    {
        $product = Product::factory()->create(['is_available' => true]);
        $group = ModifierGroup::factory()->create(['name' => 'Ukuran', 'max_select' => 1]);
        $options = ModifierOption::factory()->count(2)->create(['modifier_group_id' => $group->id]);
        $product->modifierGroups()->attach($group->id);

        $this->expectExceptionObject(new DomainException("Maksimal pilih 1 opsi Ukuran untuk {$product->name}."));

        app(OrderPricingService::class)->calculate([['product_id' => $product->id, 'modifiers' => $options->modelKeys()]]);
    }
}
