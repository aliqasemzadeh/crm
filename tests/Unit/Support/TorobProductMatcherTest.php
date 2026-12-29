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

    public function test_notebook_and_desktop_ram_are_not_mixed(): void
    {
        $this->assertFalse(TorobProductMatcher::matches(
            '4G 2666 DDR4 APACER NOTEBOOK RAM',
            'رم دسکتاپ اپیسر 4GB DDR4 2666',
            'حافظه رم لپ تاپ اپیسر مدل Apacer 4GB DDR4 2666Mhz',
        ));
    }
}
