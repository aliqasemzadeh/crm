<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\MarkaziPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarkaziPriceFetcherTest extends TestCase
{
    public function test_in_stock_api_price_is_returned(): void
    {
        Http::fake([
            'api.markazi.co/api/Shopping/Product/*' => Http::response($this->productPayload([
                'isMojood' => true,
                'mojoodiKey' => 'mojood',
                'finalPrice' => 22700000,
                'price1' => 22700000,
            ]), 200),
        ]);

        $price = MarkaziPriceFetcher::fetchPrice(
            'https://www.markazi.co/product/gigabyte-h610m-h-v3-ddr4?utm_medium=PPC'
        );

        $this->assertSame(22700000, $price);
    }

    public function test_laptop_price_above_old_limit_is_accepted(): void
    {
        Http::fake([
            'api.markazi.co/api/Shopping/Product/*' => Http::response($this->productPayload([
                'isMojood' => true,
                'mojoodiKey' => 'mojood',
                'finalPrice' => 217790000,
                'price1' => 217790000,
            ]), 200),
        ]);

        $price = MarkaziPriceFetcher::fetchPrice(
            'https://www.markazi.co/product/lenovo-v15-g5-irl-i7-13620h-16gb-512gb-ssd-intel'
        );

        $this->assertSame(217790000, $price);
    }

    public function test_active_offer_price_is_preferred(): void
    {
        Http::fake([
            'api.markazi.co/api/Shopping/Product/*' => Http::response($this->productPayload([
                'isMojood' => true,
                'mojoodiKey' => 'mojood',
                'offerActive' => true,
                'offerPrice' => 4300000,
                'finalPrice' => 4500000,
                'price1' => 4500000,
            ]), 200),
        ]);

        $price = MarkaziPriceFetcher::fetchPrice('https://www.markazi.co/product/logitech-mk270');

        $this->assertSame(4300000, $price);
    }

    public function test_out_of_stock_product_throws(): void
    {
        Http::fake([
            'api.markazi.co/api/Shopping/Product/*' => Http::response($this->productPayload([
                'isMojood' => false,
                'mojoodiKey' => 'not-available',
                'mojoodiName' => 'موجود نمی باشد',
                'finalPrice' => 5450000,
                'price1' => 5450000,
            ]), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);
        $this->expectExceptionMessage(__('app.out_of_stock'));

        MarkaziPriceFetcher::fetchPrice('https://www.markazi.co/product/crucial-8gb-ddr5-4800mhz-cl40');
    }

    public function test_html_transfer_state_is_used_when_api_fails(): void
    {
        Http::fake([
            'api.markazi.co/api/Shopping/Product/*' => Http::response(['message' => 'unavailable'], 503),
            'www.markazi.co/product/*' => Http::response($this->transferStateHtml($this->productPayload([
                'isMojood' => true,
                'mojoodiKey' => 'mojood',
                'finalPrice' => 14580000,
                'price1' => 14580000,
            ])), 200),
        ]);

        $price = MarkaziPriceFetcher::fetchPrice(
            'https://www.markazi.co/product/silicon-power-8gb-ddr4-3200mhz-cl22'
        );

        $this->assertSame(14580000, $price);
    }

    public function test_html_transfer_state_detects_out_of_stock(): void
    {
        Http::fake([
            'api.markazi.co/api/Shopping/Product/*' => Http::response(['message' => 'unavailable'], 503),
            'www.markazi.co/product/*' => Http::response($this->transferStateHtml($this->productPayload([
                'isMojood' => false,
                'mojoodiKey' => 'not-available',
                'finalPrice' => 5450000,
            ])), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        MarkaziPriceFetcher::fetchPrice('https://www.markazi.co/product/crucial-8gb-ddr5-4800mhz-cl40');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            '_id' => '6762a3751c7c9cd5fd3f48e7',
            'seoLink' => 'crucial-8gb-ddr5-4800mhz-cl40',
            'isMojood' => true,
            'mojoodiKey' => 'mojood',
            'offerActive' => false,
            'offerPrice' => null,
            'finalPrice' => 5450000,
            'price1' => 5450000,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function transferStateHtml(array $product): string
    {
        $encoded = str_replace(
            ['&', '"'],
            ['&a;', '&q;'],
            json_encode([
                'G.https://api.markazi.co/api/Shopping/Product/crucial-8gb-ddr5-4800mhz-cl40?rnd=0.1' => [
                    'body' => $product,
                    'status' => 200,
                ],
            ], JSON_UNESCAPED_UNICODE)
        );

        return '<html><body><script id="my-app-state" type="application/json">'.$encoded.'</script></body></html>';
    }
}
