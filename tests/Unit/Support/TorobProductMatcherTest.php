<?php

namespace Tests\Unit\Support;

use App\Support\TorobProductMatcher;
use Tests\TestCase;

class TorobProductMatcherTest extends TestCase
{
    public function test_exact_cpu_model_matches(): void
    {
        $this->assertTrue(TorobProductMatcher::matches(
            'G2030 TRAY INTEL CPU',
            'پردازنده اینتل Pentium G2030 Tray',
        ));
    }

    public function test_similar_cpu_model_is_rejected(): void
    {
        $this->assertFalse(TorobProductMatcher::matches(
            'G2030 TRAY INTEL CPU',
            'پردازنده اینتل Celeron G1820',
        ));
    }

    public function test_compatible_cartridge_is_rejected_for_original_item(): void
    {
        $this->assertFalse(TorobProductMatcher::matches(
            '49A HP CARTRIDGE',
            'کارتریج تونر مشکی CTECH مدل HP 49A',
        ));
    }

    public function test_original_cartridge_labeled_as_original_design_is_accepted(): void
    {
        $this->assertTrue(TorobProductMatcher::matches(
            '49A HP CARTRIDGE',
            'کارتریج تونر مشکی طرح اصلی HP مدل 49A',
            'کارتریج تونر لیزری اچ پی مدل HP 49A',
        ));
    }

    public function test_notebook_and_desktop_ram_are_not_mixed(): void
    {
        $this->assertFalse(TorobProductMatcher::matches(
            '4G 2666 DDR4 APACER NOTEBOOK RAM',
            'رم دسکتاپ اپیسر 4GB DDR4 2666',
            'حافظه رم لپ تاپ اپیسر مدل Apacer 4GB DDR4 2666Mhz',
        ));
    }

    public function test_used_listing_is_rejected_for_new_item(): void
    {
        $this->assertFalse(TorobProductMatcher::matches(
            'G2030 TRAY INTEL CPU',
            'پردازنده استوک Intel Pentium G2030 کارکرده',
        ));
    }

    public function test_best_match_skips_ads_used_items_and_prefers_more_shops(): void
    {
        $match = TorobProductMatcher::bestMatch('G2030 TRAY INTEL CPU', [
            [
                'name1' => 'پردازنده کامپیوتر اینتل مدل Core i9-14900K',
                'is_adv' => true,
                'shop_text' => 'در ۷۰ فروشگاه',
            ],
            [
                'name1' => 'پردازنده استوک Intel Pentium G2030',
                'is_adv' => false,
                'stock_status' => 'کارکرده',
                'shop_text' => 'در ۸ فروشگاه',
            ],
            [
                'name1' => 'پردازنده CPU Intel Pentium G2030 3.00 GHz',
                'is_adv' => false,
                'shop_text' => 'در مالینو',
            ],
            [
                'name1' => 'پردازنده مرکزی اینتل مدل Pentium G2030 Tray',
                'is_adv' => false,
                'shop_text' => 'در ۱۲ فروشگاه',
            ],
        ]);

        $this->assertSame('پردازنده مرکزی اینتل مدل Pentium G2030 Tray', $match['name1'] ?? null);
    }
}
