<?php

namespace Tests\Unit;

use App\Models\DiscountSetting;
use App\Services\DiscountCalculator;
use PHPUnit\Framework\TestCase;

class DiscountCalculatorTest extends TestCase
{
    public function test_equal_percentages_prefer_the_higher_threshold_then_the_lower_id(): void
    {
        $calculator = new DiscountCalculator();
        $rules = collect([
            $this->rule(8, 300000, 5),
            $this->rule(12, 400000, 5),
            $this->rule(3, 400000, 5),
        ]);

        $result = $calculator->calculate(500000, $rules);

        $this->assertSame(3, $result['setting']->id);
        $this->assertSame(5.0, $result['percentage']);
        $this->assertSame(25000.0, $result['discount']);
    }

    private function rule(int $id, int $minimum, float $percentage): DiscountSetting
    {
        $setting = new DiscountSetting([
            'is_active' => true,
            'minimum_purchase' => $minimum,
            'percentage' => $percentage,
            'condition_operator' => 'gte',
        ]);
        $setting->setAttribute('id', $id);

        return $setting;
    }
}
