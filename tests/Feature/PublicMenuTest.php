<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitor_can_read_the_menu_without_a_table_or_login(): void
    {
        $category = Category::factory()->create(['name' => 'Kopi']);
        Product::factory()->for($category)->create(['name' => 'Kopi Tubruk', 'price' => 12000]);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Kopi', 'Kopi Tubruk', 'Rp 12.000'])
            ->assertSee('Masuk staf')
            ->assertDontSee('Habis')
            ->assertDontSee('wire:click', false)
            ->assertDontSee(route('customer.menu'), false);
    }

    public function test_sold_out_products_stay_visible_and_are_marked(): void
    {
        Product::factory()->unavailable()->create(['name' => 'Croissant']);

        $this->get('/')->assertSeeInOrder(['Croissant', 'Habis']);
    }

    public function test_inactive_and_empty_categories_are_hidden(): void
    {
        $inactive = Category::factory()->inactive()->create(['name' => 'Musiman']);
        Product::factory()->for($inactive)->create(['name' => 'Es Durian']);
        Category::factory()->create(['name' => 'Kategori Kosong']);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Es Durian')
            ->assertDontSee('Kategori Kosong')
            ->assertSee('Menu belum tersedia');
    }

    public function test_guest_at_a_table_gets_a_link_back_to_ordering(): void
    {
        $table = Table::factory()->create(['number' => '08', 'is_active' => true]);

        $this->withSession(['table_id' => $table->id, 'table_number' => $table->number])
            ->get('/')
            ->assertSee('Lanjut pesan dari Meja 08')
            ->assertSee(route('customer.menu'), false);
    }

    public function test_logged_in_staff_see_a_dashboard_link(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertDontSee('Masuk staf');
    }
}
