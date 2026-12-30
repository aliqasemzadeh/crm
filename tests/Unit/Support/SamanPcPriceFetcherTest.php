<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\SamanPcPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SamanPcPriceFetcherTest extends TestCase
{
    public function test_price_specification_rial_is_converted_to_toman(): void
    {
        Http::fake([
            'samanpc.com/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = SamanPcPriceFetcher::fetchPrice(
            'https://samanpc.com/product/gigabyte-b760m-h-rev-1-0/?utm_source=Torob'
        );

        $this->assertSame(28500000, $price);
    }

    public function test_buy_box_is_used_when_json_ld_is_missing(): void
    {
        Http::fake([
            'samanpc.com/*' => Http::response($this->buyBoxOnlyHtml(), 200),
        ]);

        $price = SamanPcPriceFetcher::fetchPrice('https://samanpc.com/product/gigabyte-b760m-h-rev-1-0/');

        $this->assertSame(28500000, $price);
        $this->assertNotSame(26500000, $price);
    }

    public function test_out_of_stock_product_throws(): void
    {
        Http::fake([
            'samanpc.com/*' => Http::response($this->outOfStockHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        SamanPcPriceFetcher::fetchPrice('https://samanpc.com/product/gigabyte-b760m-h-rev-1-0/');
    }

    private function inStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="twitter:data1" content="1 دقیقه" />
<script type="application/ld+json">{"@type":"WebPage","name":"B760M H"}</script>
</head>
<body>
<div id="product-184237" class="product type-product post-184237 instock product-type-simple">
<div class="wd-single-price"><p class="price"><span class="woocommerce-Price-amount amount"><bdi>۲۸,۵۰۰,۰۰۰&nbsp;<span>تومان</span></bdi></span></p></div>
</div>
<div class="wd-product product type-product instock product-grid-item">
<span class="price">۲۶,۵۰۰,۰۰۰ تومان</span>
</div>
<script type="application/ld+json">{"@graph":[{"@type":"Product","offers":[{"@type":"Offer","priceSpecification":[{"@type":"UnitPriceSpecification","price":285000000,"priceCurrency":"IRR"}],"availability":"https://schema.org/InStock"}]}]}</script>
</body>
</html>
HTML;
    }

    private function buyBoxOnlyHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="twitter:data1" content="1 دقیقه" />
</head>
<body>
<div id="product-184237" class="product type-product post-184237 instock product-type-simple">
<div class="wd-single-price"><p class="price"><span class="woocommerce-Price-amount amount"><bdi>۲۸,۵۰۰,۰۰۰&nbsp;<span>تومان</span></bdi></span></p></div>
</div>
<div class="wd-product product type-product instock product-grid-item">
<span class="price">۲۶,۵۰۰,۰۰۰ تومان</span>
</div>
</body>
</html>
HTML;
    }

    private function outOfStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<body>
<div id="product-184237" class="product type-product post-184237 outofstock product-type-simple">
<div class="wd-single-price"><p class="price">۲۸,۵۰۰,۰۰۰ تومان</p></div>
</div>
</body>
</html>
HTML;
    }
}
