<?php

namespace App\Livewire\Staff;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Sold-out switches for the floor staff (mockup: Kedai.jsx, "Kelola menu").
 * Adding, editing and deleting products stays in the admin-only managers.
 */
#[Layout('layouts.app')]
class StockManager extends Component
{
    public string $search = '';

    /** '' = semua, 'pilihan' = hanya pilihan/add-on, angka = id kategori. */
    #[Url(as: 'tampil', except: '')]
    public string $filter = '';

    public function mount(): void
    {
        $this->authorizeStaff();
    }

    public function toggleProduct(int $productId): void
    {
        $this->authorizeStaff();

        $product = Product::findOrFail($productId);
        $product->update(['is_available' => ! $product->is_available]);
    }

    public function toggleOption(int $optionId): void
    {
        $this->authorizeStaff();

        $option = ModifierOption::findOrFail($optionId);
        $option->update(['is_available' => ! $option->is_available]);
    }

    private function authorizeStaff(): void
    {
        // Livewire actions bypass the route middleware, so authorise every call.
        abort_unless(auth()->user()?->hasRole(UserRole::Admin, UserRole::Cashier, UserRole::Bar), 403, 'Hanya kasir, barista, dan admin yang dapat mengubah stok.');
    }

    public function render(): View
    {
        $term = trim($this->search);

        $showProducts = $this->filter !== 'pilihan';
        $showOptions = $this->filter === '' || $this->filter === 'pilihan';
        $categoryId = ctype_digit($this->filter) ? (int) $this->filter : null;

        $categories = ! $showProducts ? collect() : Category::ordered()
            ->when($categoryId, fn ($q) => $q->whereKey($categoryId))
            ->with(['products' => fn ($q) => $q
                ->when($term !== '', fn ($q) => $q->whereLike('name', "%{$term}%"))
                ->orderBy('sort_order')->orderBy('name')])
            ->get()
            ->filter(fn (Category $category): bool => $category->products->isNotEmpty());

        $groups = ! $showOptions ? collect() : ModifierGroup::query()
            ->with(['options' => fn ($q) => $q
                ->when($term !== '', fn ($q) => $q->whereLike('name', "%{$term}%"))
                ->orderBy('sort_order')->orderBy('name')])
            ->orderBy('id')
            ->get()
            ->filter(fn (ModifierGroup $group): bool => $group->options->isNotEmpty());

        return view('livewire.staff.stock-manager', [
            'categories' => $categories,
            'groups' => $groups,
            'allCategories' => Category::ordered()->get(['id', 'name']),
            'single' => $categories->isEmpty() || $groups->isEmpty(),
        ]);
    }
}
