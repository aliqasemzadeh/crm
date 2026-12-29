<?php

namespace Tests\Unit\Support;

use App\Support\FetcherSourceAvailability;
use Tests\TestCase;

class FetcherSourceAvailabilityTest extends TestCase
{
    public function test_schema_out_of_stock_is_detected(): void
    {
        $html = '<script type="application/ld+json">{"offers":{"availability":"https://schema.org/OutOfStock"}}</script>';

        $this->assertTrue(FetcherSourceAvailability::htmlIsOutOfStock($html));
    }

    public function test_in_stock_html_is_not_detected_as_out_of_stock(): void
    {
        $html = '<meta property="product:availability" content="in stock"/>';

        $this->assertFalse(FetcherSourceAvailability::htmlIsOutOfStock($html));
    }
}
