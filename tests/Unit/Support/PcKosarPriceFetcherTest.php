<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\PcKosarPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PcKosarPriceFetcherTest extends TestCase
{
    private const URL = 'https://pckosar.com/ram-computer-crucial-u-dimm-32g-ddr5-5600?utm_medium=PPC&utm_source=Torob';

    private const PRICE_BOX = '<strong>۱۳۵٬۰۰۰٬۰۰۰</strong> <span>تومان</span>';

    private const SALE_BOX = '<strong><del>۶۳٬۰۰۰٬۰۰۰</del></strong><br/><strong>۵۸٬۰۰۰٬۰۰۰<!-- --> <span>تومان</span></strong>';

    private const SOLD_OUT_BOX = '<strong>اتمام موجودی</strong>';

    public function test_json_ld_rial_price_is_converted_to_toman(): void
    {
        $this->fakePage(self::PRICE_BOX, $this->jsonLd(1350000000, 'InStock'));

        $this->assertSame(135000000, PcKosarPriceFetcher::fetchPrice(self::URL));
    }

    public function test_box_sale_price_is_used_when_json_ld_is_missing(): void
    {
        $this->fakePage(self::SALE_BOX);

        $this->assertSame(58000000, PcKosarPriceFetcher::fetchPrice(self::URL));
    }

    public function test_out_of_stock_product_throws(): void
    {
        $this->fakePage(self::SOLD_OUT_BOX, $this->jsonLd(0, 'OutOfStock'));

        $this->expectException(FetcherOutOfStockException::class);

        PcKosarPriceFetcher::fetchPrice(self::URL);
    }

    public function test_system_only_product_marked_in_stock_in_json_ld_throws(): void
    {
        $this->fakePage(self::SOLD_OUT_BOX, $this->jsonLd(162000000, 'InStock'));

        $this->expectException(FetcherOutOfStockException::class);

        PcKosarPriceFetcher::fetchPrice(self::URL);
    }

    public function test_related_price_and_stock_are_ignored_when_main_price_is_missing(): void
    {
        $this->fakePage('');

        $this->assertNull(PcKosarPriceFetcher::fetchPrice(self::URL));
    }

    public function test_failed_request_returns_null(): void
    {
        Http::fake(['pckosar.com/*' => Http::response('', 500)]);

        $this->assertNull(PcKosarPriceFetcher::fetchPrice(self::URL));
    }

    private function fakePage(string $priceBox, string $jsonLd = ''): void
    {
        $html = <<<HTML
<!DOCTYPE html>
<html>
<head><script type="application/ld+json">{"@context":"https://schema.org","@type":"ComputerStore"}</script></head>
<body>
{$jsonLd}
<div class="price"><div class="pbox" id="wrb-product-price">{$priceBox}</div></div>
<div class="pro product-card"><div>۵۶٬۵۰۰٬۰۰۰<!-- --> <span>تومان</span></div></div>
<div class="pro product-card"><span>ناموجود</span></div>
</body>
</html>
HTML;

        Http::fake(['pckosar.com/*' => Http::response($html, 200)]);
    }

    private function jsonLd(int $rialPrice, string $availability): string
    {
        return '<script type="application/ld+json">'.json_encode([
            '@type' => 'Product',
            'offers' => [
                '@type' => 'Offer',
                'priceCurrency' => 'IRR',
                'price' => $rialPrice,
                'availability' => 'https://schema.org/'.$availability,
            ],
        ]).'</script>';
    }
}
