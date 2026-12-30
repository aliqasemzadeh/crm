<?php

namespace Tests\Unit\Support;

use App\Support\FafaitPriceFetcher;
use App\Support\FetcherOutOfStockException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FafaitPriceFetcherTest extends TestCase
{
    public function test_rial_meta_and_json_ld_are_converted_to_toman(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/power/green-gp430a-eud/?sku=15150760353000115'
        );

        $this->assertSame(13470000, $price);
    }

    public function test_related_product_prices_are_ignored(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/power/green-gp430a-eud/?sku=15150760353000115'
        );

        $this->assertSame(13470000, $price);
        $this->assertNotSame(67850000, $price);
    }

    public function test_buy_box_is_used_when_structured_prices_are_missing(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->buyBoxOnlyHtml(), 200),
        ]);

        $price = FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/power/green-gp430a-eud/?sku=15150760353000115'
        );

        $this->assertSame(13470000, $price);
    }

    public function test_out_of_stock_page_throws_instead_of_using_listed_price(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->outOfStockPricedHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);
        $this->expectExceptionMessage(__('app.out_of_stock'));

        FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/internal-hdd/westerndigital-purple-pro-surveillance-wd121purp-12tb?sku=15150081784'
        );
    }

    public function test_zero_price_out_of_stock_page_throws(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->zeroPriceHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/main-board/gigabyte-z890-gaming-x-wifi7?sku=15150112263'
        );
    }

    public function test_prices_above_fifty_million_toman_are_accepted(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->expensiveHtml(), 200),
        ]);

        $price = FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/vga/example?sku=1'
        );

        $this->assertSame(67850000, $price);
    }

    public function test_stale_outofstock_meta_does_not_hide_in_stock_price(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->staleOutOfStockMetaHtml(), 200),
        ]);

        $price = FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/cpu/intel-core-i3-14100/?query=14100&sku=15150041242000112'
        );

        $this->assertSame(31900000, $price);
    }

    public function test_in_stock_sku_is_used_when_another_variant_is_out_of_stock(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->mixedVariantHtml(), 200),
        ]);

        $price = FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/power/green-gp430a-eud/?sku=15150760353000115'
        );

        $this->assertSame(13470000, $price);
    }

    public function test_selected_out_of_stock_sku_throws(): void
    {
        Http::fake([
            'fafait.net/*' => Http::response($this->mixedVariantHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        FafaitPriceFetcher::fetchPrice(
            'https://fafait.net/product/power/green-gp430a-eud/?sku=14140760353000115'
        );
    }

    private function inStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="availability" content="outofstock"/>
<meta name="product_price" content="0"/>
<meta name="product:price:amount" content="134700000"/>
<meta name="product:price:currency" content="IRR"/>
<meta name="product:availability" content="in stock"/>
</head>
<body>
<div id="pageProduct">
<div class="price"><div class="font-bold text-4">۱۳٬۴۷۰٬۰۰۰ ت</div></div>
</div>
<div id="relatedProducts">
<span class="price">۶۷٬۸۵۰٬۰۰۰ ت</span>
<span class="price">۵۶٬۵۰۰٬۰۰۰ ت</span>
</div>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"GP430A-EUD","offers":{"@type":"Offer","priceCurrency":"IRR","price":134700000,"availability":"https://schema.org/InStock"},"hasVariant":[{"@type":"Product","sku":"15150760353000115","offers":{"@type":"Offer","priceCurrency":"IRR","price":134700000,"availability":"https://schema.org/InStock"}},{"@type":"Product","sku":"14140760353000115","offers":{"@type":"Offer","priceCurrency":"IRR","price":0,"availability":"https://schema.org/OutOfStock"}}]}</script>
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
<meta name="product_price" content="0"/>
</head>
<body>
<div id="pageProduct">
<div class="price"><div class="font-bold text-4">۱۳٬۴۷۰٬۰۰۰ ت</div></div>
</div>
<div id="relatedProducts">
<span class="price">۶۷٬۸۵۰٬۰۰۰ ت</span>
</div>
</body>
</html>
HTML;
    }

    private function outOfStockPricedHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="product_price" content="0"/>
<meta name="product:price:amount" content="92140000"/>
<meta name="product:price:currency" content="IRR"/>
<meta name="product:availability" content="out of stock"/>
</head>
<body>
<div id="pageProduct">
<h1>WD121PURP</h1>
</div>
<div id="relatedProducts">
<span class="price">۴۹٬۵۰۰٬۰۰۰ ت</span>
</div>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","offers":{"@type":"Offer","priceCurrency":"IRR","price":92140000,"availability":"https://schema.org/OutOfStock"},"hasVariant":[{"@type":"Product","sku":"15150081750000111","offers":{"@type":"Offer","priceCurrency":"IRR","price":92140000}},{"@type":"Product","sku":"15150081784000149","offers":{"@type":"Offer","priceCurrency":"IRR","price":0}}]}</script>
</body>
</html>
HTML;
    }

    private function zeroPriceHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="product_price" content="0"/>
<meta name="availability" content="outofstock"/>
</head>
<body>
<div id="pageProduct">
<h1>Z890 GAMING X WIFI7</h1>
</div>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","offers":{"@type":"Offer","priceCurrency":"IRR","price":0}}</script>
</body>
</html>
HTML;
    }

    private function expensiveHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="product_price" content="0"/>
<meta name="product:price:amount" content="678500000"/>
<meta name="product:price:currency" content="IRR"/>
</head>
<body>
<div id="pageProduct">
<div class="price">۶۷٬۸۵۰٬۰۰۰ ت</div>
</div>
</body>
</html>
HTML;
    }

    private function staleOutOfStockMetaHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="availability" content="outofstock"/>
<meta name="product_price" content="0"/>
<meta name="product_old_price" content="0"/>
<meta name="product:price:amount" content="319000000"/>
<meta name="product:price:currency" content="IRR"/>
<meta name="product:availability" content="in stock"/>
</head>
<body>
<div id="pageProduct">
<div class="price"><div class="font-bold text-4">۳۱٬۹۰۰٬۰۰۰ ت</div></div>
</div>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Intel Core i3 14100","offers":{"@type":"Offer","priceCurrency":"IRR","price":319000000,"availability":"https://schema.org/InStock"},"hasVariant":[{"@type":"Product","sku":"15150041242000112","offers":{"@type":"Offer","priceCurrency":"IRR","price":319000000,"availability":"https://schema.org/InStock"}}]}</script>
</body>
</html>
HTML;
    }

    private function mixedVariantHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="availability" content="outofstock"/>
<meta name="product_price" content="0"/>
<meta name="product:price:amount" content="134700000"/>
<meta name="product:price:currency" content="IRR"/>
<meta name="product:availability" content="in stock"/>
</head>
<body>
<div id="pageProduct">
<div class="price"><div class="font-bold text-4">۱۳٬۴۷۰٬۰۰۰ ت</div></div>
</div>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"GP430A-EUD","offers":{"@type":"Offer","priceCurrency":"IRR","price":134700000,"availability":"https://schema.org/InStock"},"hasVariant":[{"@type":"Product","sku":"15150760353000115","offers":{"@type":"Offer","priceCurrency":"IRR","price":134700000,"availability":"https://schema.org/InStock"}},{"@type":"Product","sku":"14140760353000115","offers":{"@type":"Offer","priceCurrency":"IRR","price":134700000,"availability":"https://schema.org/OutOfStock"}}]}</script>
</body>
</html>
HTML;
    }
}
