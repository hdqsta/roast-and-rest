<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(MenuSeeder::class);
    }

    public function test_seeds_categories_and_products(): void
    {
        $this->assertSame(['Kopi', 'Non-Kopi', 'Makanan', 'Camilan'], Category::ordered()->pluck('name')->all());
        $this->assertSame(24, Product::count());
        $this->assertSame(24000, Product::where('name', 'Kopi Susu Rest')->value('price'));
        $this->assertSame(0, Product::where('is_available', false)->count());
    }

    public function test_every_product_has_its_own_photo_on_the_public_disk(): void
    {
        $images = Product::pluck('image');

        $this->assertCount(24, $images->filter()->unique());
        $images->each(fn (string $path) => Storage::disk('public')->assertExists($path));
    }

    public function test_drinks_and_food_have_the_right_modifiers(): void
    {
        $names = fn (string $product) => Product::where('name', $product)->first()->modifierGroups->pluck('name')->all();

        $this->assertSame(['Suhu', 'Add-on'], $names('Caffe Latte'));
        $this->assertSame(['Level Pedas', 'Tambahan'], $names('Nasi Goreng Asap'));
        $this->assertSame([], $names('Butter Croissant'));

        $addon = ModifierGroup::where('name', 'Add-on')->first();
        $this->assertFalse($addon->is_required);
        $this->assertSame(4, $addon->max_select);
    }

    public function test_is_idempotent(): void
    {
        $this->seed(MenuSeeder::class);

        $this->assertSame(4, Category::count());
        $this->assertSame(24, Product::count());
        $this->assertSame(5, ModifierGroup::count());
    }
}
