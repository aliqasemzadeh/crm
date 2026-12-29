<?php

namespace Tests\Unit\Support;

use App\Support\FetcherPriceCheck;
use Tests\TestCase;

class FetcherPriceCheckTest extends TestCase
{
    public function test_out_of_stock_is_not_treated_as_error_or_gap(): void
    {
        $state = FetcherPriceCheck::issueState(
            __('app.out_of_stock'),
            1000,
            ['status' => __('app.out_of_stock'), 'toman' => 2000],
            10000
        );

        $this->assertTrue($state['out_of_stock']);
        $this->assertFalse($state['error']);
        $this->assertFalse($state['gap']);
        $this->assertSame('out_of_stock', FetcherPriceCheck::listBucket($state));
    }

    public function test_successful_price_without_gap_is_ok(): void
    {
        $state = FetcherPriceCheck::issueState(
            null,
            1000,
            ['status' => 'قبول', 'toman' => 1000],
            10000
        );

        $this->assertFalse($state['out_of_stock']);
        $this->assertFalse($state['error']);
        $this->assertFalse($state['gap']);
        $this->assertSame('ok', FetcherPriceCheck::listBucket($state));
    }

    public function test_error_and_gap_go_to_error_bucket(): void
    {
        $error = FetcherPriceCheck::issueState('Could not fetch price', null, ['status' => 'خطای دریافت'], null);
        $gap = FetcherPriceCheck::issueState(null, 2000, ['status' => 'قبول', 'toman' => 2000], 10000);

        $this->assertSame('error', FetcherPriceCheck::listBucket($error));
        $this->assertTrue($gap['gap']);
        $this->assertSame('error', FetcherPriceCheck::listBucket($gap));
    }
}
