<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\MytisfoonPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MytisfoonPriceFetcherTest extends TestCase
{
    public function test_rial_meta_price_is_converted_to_toman(): void
    {
        Http::fake([
            'mytisfoon.com/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = MytisfoonPriceFetcher::fetchPrice(
            'https://mytisfoon.com/product/b760-ds3h-ax-ddr4/?utm_source=Torob'
        );

        $this->assertSame(54000000, $price);
    }

    public function test_related_sale_prices_are_ignored(): void
    {
        Http::fake([
            'mytisfoon.com/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = MytisfoonPriceFetcher::fetchPrice('https://mytisfoon.com/product/b760-ds3h-ax-ddr4/');

        $this->assertSame(54000000, $price);
        $this->assertNotSame(21500000, $price);
    }

    public function test_out_of_stock_product_throws(): void
    {
        Http::fake([
            'mytisfoon.com/*' => Http::response($this->outOfStockHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        MytisfoonPriceFetcher::fetchPrice('https://mytisfoon.com/product/b760-ds3h-ax-ddr4/');
    }

    private function inStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta property="product:price:amount" content="540000000" />
<meta property="product:price:currency" content="IRR" />
<meta property="product:availability" content="instock" />
<meta name="twitter:data1" content="54,000,000&nbsp;تومان" />
<script type="application/ld+json">{"@graph":[{"@type":"Product","offers":{"@type":"Offer","price":"540000000","priceCurrency":"IRR","availability":"http://schema.org/InStock"}}]}</script>
</head>
<body>
<div id="product-19156" class="product type-product post-19156 instock product-type-simple">
<div class="column-cart"><div class="price"><span class="woocommerce-Price-amount amount"><bdi>54,000,000&nbsp;<span>تومان</span></bdi></span></div></div>
</div>
<div class="slider-item product type-product instock sale">
<div class="price"><del>23,500,000 تومان</del> <ins>21,500,000 تومان</ins></div>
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
</head>
<body>
<div id="product-19156" class="product type-product post-19156 outofstock product-type-simple">
<div class="column-cart"><div class="price">54,000,000 تومان</div></div>
</div>
</body>
</html>
HTML;
    }
}
