<?php

namespace App\Services;

use App\Models\DiscountSetting;

class DiscountCalculator
{
    public function calculate(float $subtotal, iterable $settings): array
    {
        $eligibleSettings = collect($settings)
            ->filter(fn (DiscountSetting $setting) => $setting->is_active && match ($setting->condition_operator) {
                'gt' => $subtotal > $setting->minimum_purchase,
                'gte' => $subtotal >= $setting->minimum_purchase,
                default => false,
            })
            ->sort(function (DiscountSetting $left, DiscountSetting $right): int {
                return ((float) $right->percentage <=> (float) $left->percentage)
                    ?: ((int) $right->minimum_purchase <=> (int) $left->minimum_purchase)
                    ?: ((int) $left->id <=> (int) $right->id);
            });
        $selected = $eligibleSettings->first();
        $percentage = $selected ? (float) $selected->percentage : 0.0;
        $discount = round($subtotal * $percentage / 100, 2);

        return [
            'eligible' => $selected !== null,
            'setting' => $selected,
            'percentage' => $percentage,
            'discount' => $discount,
            'total' => round($subtotal - $discount, 2),
        ];
    }
}
