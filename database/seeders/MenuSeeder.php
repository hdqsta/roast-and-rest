<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Menu contoh Roast & Rest (kafe fiktif).
 * Foto produk dibuat dengan AI, ada di database/seeders/images/menu dan disalin ke disk "public" (products/).
 */
class MenuSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $shared = collect($this->modifierGroups())
            ->map(fn (array $def) => $this->upsertGroup(ModifierGroup::firstOrNew(['name' => $def['name']]), $def));

        $catSort = 0;
        foreach ($this->menu() as $categoryName => $products) {
            $category = Category::updateOrCreate(['name' => $categoryName], ['sort_order' => ++$catSort, 'is_active' => true]);

            foreach ($products as $i => [$name, $description, $price, $image, $mods]) {
                $product = Product::updateOrCreate(['category_id' => $category->id, 'name' => $name], [
                    'description' => $description ?: null,
                    'price' => $price,
                    'image' => $this->copyImage($image),
                    'is_available' => true,
                    'sort_order' => $i + 1,
                ]);

                $sync = [];
                foreach ($mods as $j => $mod) {
                    $sync[$shared[$mod]->id] = ['sort_order' => $j + 1];
                }
                $product->modifierGroups()->sync($sync);
            }
        }
    }

    /**
     * @param  array{name: string, required: bool, options: list<array{0: string, 1: int}>}  $def
     */
    private function upsertGroup(ModifierGroup $group, array $def): ModifierGroup
    {
        $group->fill([
            'is_required' => $def['required'],
            'min_select' => $def['required'] ? 1 : 0,
            'max_select' => $def['required'] ? 1 : count($def['options']),
        ])->save();

        foreach ($def['options'] as $i => [$name, $price]) {
            ModifierOption::updateOrCreate(
                ['modifier_group_id' => $group->id, 'name' => $name],
                ['price_delta' => $price, 'sort_order' => $i + 1, 'is_available' => true]
            );
        }

        return $group;
    }

    private function copyImage(?string $file): ?string
    {
        $source = database_path('seeders/images/menu/'.$file);

        if (! $file || ! is_file($source)) {
            return null;
        }

        $path = 'products/'.$file;
        Storage::disk('public')->put($path, file_get_contents($source));

        return $path;
    }

    /**
     * Wajib = pilih tepat satu. Opsional = boleh pilih semua opsi.
     *
     * @return array<string, array{name: string, required: bool, options: list<array{0: string, 1: int}>}>
     */
    private function modifierGroups(): array
    {
        return [
            'suhu' => ['name' => 'Suhu', 'required' => true, 'options' => [['Dingin', 0], ['Panas', 0]]],
            'gula' => ['name' => 'Gula', 'required' => true, 'options' => [['Normal', 0], ['Sedikit', 0], ['Tanpa Gula', 0]]],
            'pedas' => ['name' => 'Level Pedas', 'required' => true, 'options' => [['Sedang', 0], ['Tidak Pedas', 0], ['Pedas', 0]]],
            'addon' => ['name' => 'Add-on', 'required' => false, 'options' => [
                ['Extra Shot', 6000], ['Oat Milk', 8000], ['Sirup Karamel', 5000], ['Krim', 6000],
            ]],
            'tambahan' => ['name' => 'Tambahan', 'required' => false, 'options' => [
                ['Telur Mata Sapi', 5000], ['Nasi Putih', 6000], ['Sambal Matah', 5000],
            ]],
        ];
    }

    /**
     * Baris: [nama, deskripsi, harga, file foto, modifier].
     *
     * @return array<string, list<array{0: string, 1: string, 2: int, 3: string|null, 4: list<string>}>>
     */
    private function menu(): array
    {
        return [
            'Kopi' => [
                ['Kopi Susu Rest', 'Espresso, susu segar, dan gula aren. Andalan rumah ini.', 24000, 'kopi-susu-rest.webp', ['gula', 'addon']],
                ['Americano', 'Espresso dan air, bersih dan ringan.', 20000, 'americano.webp', ['suhu', 'addon']],
                ['Cappuccino', 'Espresso, susu, dan foam tebal dengan taburan cokelat.', 26000, 'cappuccino.webp', ['addon']],
                ['Caffe Latte', 'Espresso dengan susu hangat yang lembut.', 26000, 'caffe-latte.webp', ['suhu', 'addon']],
                ['Salted Caramel Latte', 'Latte dingin, saus karamel, krim, dan sedikit garam laut.', 30000, 'salted-caramel-latte.webp', ['gula', 'addon']],
                ['Cold Brew Jeruk', 'Cold brew di atas perasan jeruk segar.', 28000, 'cold-brew-jeruk.webp', []],
                ['V60 Single Origin', 'Seduh manual, biji berganti tiap minggu.', 30000, 'v60-single-origin.webp', []],
            ],
            'Non-Kopi' => [
                ['Matcha Latte', 'Matcha dan susu dingin.', 28000, 'matcha-latte.webp', ['gula', 'addon']],
                ['Cokelat Panas', 'Cokelat pekat, susu, dan serutan cokelat.', 26000, 'cokelat-panas.webp', ['gula']],
                ['Teh Melati Leci', 'Teh melati dingin dengan buah leci.', 22000, 'teh-melati-leci.webp', ['gula']],
                ['Lemon Serai Soda', 'Lemon, serai, dan soda dingin.', 24000, 'lemon-serai-soda.webp', ['gula']],
                ['Susu Kurma', 'Susu dingin diblender dengan kurma, tanpa gula tambahan.', 25000, 'susu-kurma.webp', []],
            ],
            'Makanan' => [
                ['Nasi Ayam Sambal Matah', 'Ayam goreng renyah, sambal matah, nasi, dan mentimun.', 35000, 'nasi-ayam-sambal-matah.webp', ['pedas', 'tambahan']],
                ['Nasi Goreng Asap', 'Nasi goreng beraroma asap, ayam suwir, dan telur mata sapi.', 32000, 'nasi-goreng-asap.webp', ['pedas', 'tambahan']],
                ['Rice Bowl Sapi Lada', 'Irisan sapi saus lada hitam di atas nasi hangat.', 38000, 'rice-bowl-sapi-lada.webp', ['tambahan']],
                ['Spaghetti Aglio Olio', 'Bawang putih, cabai kering, peterseli, dan minyak zaitun.', 34000, 'spaghetti-aglio-olio.webp', ['pedas']],
                ['Chicken Sandwich', 'Ayam krispi, selada, tomat, dan saus krim di roti brioche.', 33000, 'chicken-sandwich.webp', []],
                ['Mie Goreng Jawa', 'Mie kecap manis, kol, telur, dan ayam suwir.', 30000, 'mie-goreng-jawa.webp', ['pedas', 'tambahan']],
            ],
            'Camilan' => [
                ['Butter Croissant', 'Berlapis, renyah di luar, lembut di dalam.', 22000, 'butter-croissant.webp', []],
                ['Banana Bread', 'Dua potong, lembap, pisang matang.', 20000, 'banana-bread.webp', []],
                ['Cheesecake', 'Cheesecake panggang dengan dasar biskuit.', 32000, 'cheesecake.webp', []],
                ['Roti Bakar Srikaya', 'Roti bakar isi srikaya pandan.', 18000, 'roti-bakar-srikaya.webp', []],
                ['Kentang Goreng Truffle', 'Kentang goreng, minyak truffle, parmesan, dan peterseli.', 28000, 'kentang-goreng-truffle.webp', []],
                ['Cookies Cokelat', 'Tiga keping, tebal, dengan potongan cokelat.', 15000, 'cookies-cokelat.webp', []],
            ],
        ];
    }
}
