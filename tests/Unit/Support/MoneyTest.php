<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_toman_and_rial_conversion(): void
    {
        $this->assertSame(1000.0, Money::tomanToRial(100));
        $this->assertSame(100.0, Money::rialToToman(1000));
        $this->assertSame(164000000.0, Money::fetcherStoredTomanToRial(16400000));
        $this->assertNull(Money::fetcherStoredTomanToRial(null));
    }
}
