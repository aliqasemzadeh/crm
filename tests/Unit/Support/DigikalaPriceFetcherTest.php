<?php

namespace Tests\Unit\Support;

use App\Support\DigikalaPriceFetcher;
use App\Support\FetcherOutOfStockException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigikalaPriceFetcherTest extends TestCase
{
    public function test_in_stock_api_price_is_returned_in_toman(): void
    {
        Http::fake([
            'api.digikala.com/v1/product/*' => Http::response([
                'data' => [
                    'product' => [
                        'status' => 'marketable',
                        'default_variant' => [
                            'status' => 'marketable',
                            'price' => ['selling_price' => 134700000],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $unit = null;
        $price = DigikalaPriceFetcher::fetchPrice('https://www.digikala.com/product/dkp-123456/', null, $unit);

        $this->assertSame(13470000, $price);
        $this->assertSame('toman', $unit);
    }

    public function test_out_of_stock_api_product_throws(): void
    {
        Http::fake([
            'api.digikala.com/v1/product/*' => Http::response([
                'data' => [
                    'product' => [
                        'status' => 'out_of_stock',
                        'default_variant' => [
                            'price' => ['selling_price' => 134700000],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);
        $this->expectExceptionMessage(__('app.out_of_stock'));

        DigikalaPriceFetcher::fetchPrice('https://www.digikala.com/product/dkp-123456/');
    }
}
