<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\SelePriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SelePriceFetcherTest extends TestCase
{
    public function test_json_ld_rial_price_is_converted_to_toman(): void
    {
        Http::fake([
            'sele.shop/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = SelePriceFetcher::fetchPrice(
            'https://sele.shop/product/intel-i9-12900kf/?utm_source=Torob'
        );

        $this->assertSame(127000000, $price);
    }

    public function test_related_product_prices_are_ignored(): void
    {
        Http::fake([
            'sele.shop/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = SelePriceFetcher::fetchPrice('https://sele.shop/product/intel-i9-12900kf/');

        $this->assertSame(127000000, $price);
        $this->assertNotSame(34000000, $price);
    }

    public function test_out_of_stock_product_throws(): void
    {
        Http::fake([
            'sele.shop/*' => Http::response($this->outOfStockHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        SelePriceFetcher::fetchPrice('https://sele.shop/product/intel-i9-12900kf/');
    }

    private function inStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta property="product:availability" content="instock" />
<meta name="twitter:data1" content="۱۲۷,۰۰۰,۰۰۰&nbsp;تومان" />
<script type="application/ld+json">{"@graph":[{"@type":"Product","offers":{"@type":"Offer","price":"1270000000","priceCurrency":"IRR","availability":"http://schema.org/InStock"}}]}</script>
</head>
<body>
<div id="product-44443" class="product type-product post-44443 instock product-type-variable">
<p class="price"><span class="woocommerce-Price-amount amount"><bdi>۱۲۷,۰۰۰,۰۰۰&nbsp;<span class="woocommerce-Price-currencySymbol">تومان</span></bdi></span></p>
</div>
<div class="wd-product product type-product instock product-grid-item">
<span class="price">۳۴,۰۰۰,۰۰۰ تومان</span>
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
<head>
<meta property="product:availability" content="outofstock" />
<script type="application/ld+json">{"@graph":[{"@type":"Product","offers":{"@type":"Offer","price":"1270000000","priceCurrency":"IRR","availability":"http://schema.org/OutOfStock"}}]}</script>
</head>
<body>
<div id="product-44443" class="product type-product post-44443 outofstock product-type-variable">
<p class="price">۱۲۷,۰۰۰,۰۰۰ تومان</p>
</div>
<div class="wd-product product type-product instock product-grid-item">
<span class="price">۳۴,۰۰۰,۰۰۰ تومان</span>
</div>
</body>
</html>
HTML;
    }
}
