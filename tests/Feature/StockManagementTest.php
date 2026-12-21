<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Staff\ModifierManager;
use App\Livewire\Staff\ProductManager;
use App\Livewire\Staff\StockManager;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{UserRole}> */
    public static function floorRoles(): array
    {
        return ['admin' => [UserRole::Admin], 'cashier' => [UserRole::Cashier], 'bar' => [UserRole::Bar]];
    }

    #[DataProvider('floorRoles')]
    public function test_floor_staff_can_open_the_stock_page_and_toggle_products_and_options(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $product = Product::factory()->create(['name' => 'Es Kopi Rest', 'is_available' => true]);
        $option = ModifierOption::factory()->create(['name' => 'Saus Mentai', 'is_available' => true]);

        $this->actingAs($user)->get(route('staff.stock'))->assertOk()->assertSee('Es Kopi Rest')->assertSee('Saus Mentai');

        Livewire::test(StockManager::class)
            ->call('toggleProduct', $product->id)
            ->call('toggleOption', $option->id);

        $this->assertFalse($product->fresh()->is_available);
        $this->assertFalse($option->fresh()->is_available);
    }

    public function test_waiter_cannot_use_the_stock_page(): void
    {
        $waiter = User::factory()->create(['role' => UserRole::Waiter, 'is_active' => true]);

        $this->actingAs($waiter)->get(route('staff.stock'))->assertForbidden();
        Livewire::actingAs($waiter)->test(StockManager::class)->assertForbidden();
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('staff.stock'))->assertRedirect(route('login'));
    }

    #[DataProvider('floorRolesWithoutAdmin')]
    public function test_cashier_and_bar_still_cannot_add_edit_or_delete_menu(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);

        $this->actingAs($user)->get(route('staff.products'))->assertForbidden();
        $this->actingAs($user)->get(route('staff.modifiers'))->assertForbidden();
        Livewire::actingAs($user)->test(ProductManager::class)->assertForbidden();
        Livewire::actingAs($user)->test(ModifierManager::class)->assertForbidden();
    }

    /** @return array<string, array{UserRole}> */
    public static function floorRolesWithoutAdmin(): array
    {
        return ['cashier' => [UserRole::Cashier], 'bar' => [UserRole::Bar]];
    }

    public function test_search_narrows_the_list(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Bar, 'is_active' => true]));
        Product::factory()->create(['name' => 'Matcha Latte']);
        Product::factory()->create(['name' => 'Siomay Ayam']);

        Livewire::test(StockManager::class)
            ->set('search', 'matcha')
            ->assertSee('Matcha Latte')
            ->assertDontSee('Siomay Ayam');
    }

    public function test_stock_page_filters_by_category_or_options(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]));
        $coffee = Product::factory()->create(['name' => 'Es Kopi Rest']);
        $food = Product::factory()->create(['name' => 'Nasi Goreng Rest']);
        ModifierOption::factory()->create(['name' => 'Saus Mentai']);

        Livewire::test(StockManager::class)
            ->set('filter', (string) $coffee->category_id)
            ->assertSee('Es Kopi Rest')
            ->assertDontSee('Nasi Goreng Rest')
            ->assertDontSee('Saus Mentai')
            ->set('filter', 'pilihan')
            ->assertSee('Saus Mentai')
            ->assertDontSee('Es Kopi Rest')
            ->set('filter', '')
            ->assertSee('Es Kopi Rest')
            ->assertSee('Nasi Goreng Rest')
            ->assertSee('Saus Mentai');
    }
}
