<?php

namespace Tests\Unit\Support;

use App\Support\TorobPriceCalculator;
use Tests\TestCase;

class TorobPriceCalculatorTest extends TestCase
{
    public function test_step_is_subtracted_from_cheapest_competitor(): void
    {
        $result = TorobPriceCalculator::suggest([
            ['shop_name' => 'ستارگان', 'price' => 1_000_000, 'availability' => true],
            ['shop_name' => 'فروشگاه الف', 'price' => 1_200_000, 'availability' => true],
            ['shop_name' => 'فروشگاه ب', 'price' => 1_150_000, 'availability' => true],
        ], ['ستارگان'], 10_000_000, 100_000);

        $this->assertSame('ready', $result['status']);
        $this->assertSame('فروشگاه ب', $result['selected']['shop_name']);
        $this->assertSame(11_400_000, $result['target_rial']);
    }

    public function test_offers_below_floor_are_skipped(): void
    {
        $result = TorobPriceCalculator::suggest([
            ['shop_name' => 'ارزان', 'price' => 900_000, 'availability' => true],
            ['shop_name' => 'واجد', 'price' => 1_200_000, 'availability' => true],
        ], [], 10_000_000, 50_000);

        $this->assertSame('ready', $result['status']);
        $this->assertSame('واجد', $result['selected']['shop_name']);
        $this->assertCount(1, $result['skipped_below_floor']);
    }

    public function test_all_offers_below_floor_do_not_change_price(): void
    {
        $result = TorobPriceCalculator::suggest([
            ['shop_name' => 'ارزان', 'price' => 800_000, 'availability' => true],
        ], [], 10_000_000, 10_000);

        $this->assertSame('floor_reached', $result['status']);
        $this->assertNull($result['target_rial']);
    }

    public function test_setaregan_url_is_not_treated_as_competitor_source(): void
    {
        $this->assertTrue(TorobPriceCalculator::isOwnStoreUrl('https://setaregan.co/Product/123'));
        $this->assertFalse(TorobPriceCalculator::isOwnStoreUrl('https://fafait.net/product/cpu/intel-pentium-g2030/'));
    }
}
