<?php

namespace App\Services\Order;

use App\Models\ModifierOption;
use App\Models\Product;
use DomainException;

class OrderPricingService
{
    /**
     * Calculate order item totals and validate availability strictly from server data.
     *
     * @param  array<int, array<string, mixed>>  $cartItems
     * @return array{
     *     subtotal: int,
     *     tax_amount: int,
     *     total_amount: int,
     *     items: array<int, array{
     *         product_id: int,
     *         product_name: string,
     *         unit_price: int,
     *         quantity: int,
     *         line_total: int,
     *         notes: ?string,
     *         modifiers: array<int, array{
     *             group_name: string,
     *             option_name: string,
     *             price_delta: int
     *         }>
     *     }>
     * }
     */
    public function calculate(array $cartItems): array
    {
        if (empty($cartItems)) {
            throw new DomainException('Keranjang belanja masih kosong.');
        }

        $totalAmount = 0;
        $processedItems = [];

        foreach ($cartItems as $cartItem) {
            $productId = (int) ($cartItem['product_id'] ?? 0);
            $quantity = max(1, (int) ($cartItem['quantity'] ?? 1));
            $notes = isset($cartItem['notes']) ? trim((string) $cartItem['notes']) : null;

            /** @var Product|null $product */
            $product = Product::with('modifierGroups')->find($productId);

            if (! $product) {
                throw new DomainException('Produk yang dipilih tidak ditemukan.');
            }

            if (! $product->is_available) {
                throw new DomainException("Produk '{$product->name}' sedang habis dan tidak dapat dipesan.");
            }

            // Extract modifier option ids
            $selectedOptionIds = [];
            if (! empty($cartItem['modifiers']) && is_array($cartItem['modifiers'])) {
                foreach ($cartItem['modifiers'] as $mod) {
                    if (is_array($mod) && isset($mod['option_id'])) {
                        $selectedOptionIds[] = (int) $mod['option_id'];
                    } elseif (is_numeric($mod)) {
                        $selectedOptionIds[] = (int) $mod;
                    }
                }
            }

            $options = ModifierOption::with('group')
                ->whereIn('id', $selectedOptionIds)
                ->get()
                // Keep the cart's order so receipts and the bar list modifiers as the menu does.
                ->sortBy(fn (ModifierOption $option) => array_search($option->id, $selectedOptionIds, true));

            // The cart holds whatever ids the browser sent, so repeat the menu's rules here.
            $foreign = $options->first(fn (ModifierOption $option) => ! $product->modifierGroups->contains('id', $option->modifier_group_id));
            if ($foreign) {
                throw new DomainException("Varian '{$foreign->name}' tidak tersedia untuk {$product->name}.");
            }

            foreach ($product->modifierGroups as $group) {
                $chosen = $options->where('modifier_group_id', $group->id)->count();

                if ($group->is_required && $chosen === 0) {
                    throw new DomainException("Pilih {$group->name} untuk {$product->name}.");
                }

                if ($chosen > $group->max_select) {
                    throw new DomainException("Maksimal pilih {$group->max_select} opsi {$group->name} untuk {$product->name}.");
                }
            }

            $modifierSnapshots = [];
            $modifiersTotalDelta = 0;

            foreach ($options as $option) {
                if (! $option->is_available) {
                    throw new DomainException("Varian '{$option->name}' pada {$product->name} sedang tidak tersedia.");
                }

                $modifierSnapshots[] = [
                    'group_name' => $option->group->name,
                    'option_name' => $option->name,
                    'price_delta' => (int) $option->price_delta,
                ];

                $modifiersTotalDelta += (int) $option->price_delta;
            }

            $unitPrice = (int) $product->price + $modifiersTotalDelta;
            $lineTotal = $unitPrice * $quantity;
            $totalAmount += $lineTotal;

            $processedItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'line_total' => $lineTotal,
                'notes' => $notes ?: null,
                'modifiers' => $modifierSnapshots,
            ];
        }

        return [
            ...$this->totals($totalAmount),
            'items' => $processedItems,
        ];
    }

    /**
     * Apply tax once on the order subtotal, rounded half up to whole rupiah.
     *
     * @return array{subtotal: int, tax_amount: int, total_amount: int}
     */
    public function totals(int $subtotal): array
    {
        $tax = (int) round($subtotal * (float) config('payment.tax_rate', 0) / 100);

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'total_amount' => $subtotal + $tax,
        ];
    }
}
