<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\FeyzComputerPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FeyzComputerPriceFetcherTest extends TestCase
{
    public function test_variation_display_price_is_used_when_meta_price_is_missing(): void
    {
        Http::fake([
            'feyzcomputer.com/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = FeyzComputerPriceFetcher::fetchPrice(
            'https://feyzcomputer.com/product/gigabyte-h610m-h-v2-ddr5/?utm_source=Torob'
        );

        $this->assertSame(13450000, $price);
    }

    public function test_lowest_in_stock_variation_price_is_selected(): void
    {
        Http::fake([
            'feyzcomputer.com/*' => Http::response($this->multiVariationHtml(), 200),
        ]);

        $price = FeyzComputerPriceFetcher::fetchPrice('https://feyzcomputer.com/product/gigabyte-h610m-h-v2-ddr5/');

        $this->assertSame(13450000, $price);
    }

    public function test_out_of_stock_product_throws(): void
    {
        Http::fake([
            'feyzcomputer.com/*' => Http::response($this->outOfStockHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        FeyzComputerPriceFetcher::fetchPrice('https://feyzcomputer.com/product/gigabyte-h610m-h-v2-ddr5/');
    }

    private function inStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta name="twitter:data1" content="موجود" />
<meta property="product:availability" content="instock" />
</head>
<body>
<div class="post-33325 product type-product instock product-type-variable">
<div class="jet-listing-dynamic-field"><span class="woocommerce-Price-amount amount">13,450,000&nbsp;<span>تومان</span></span></div>
<form class="variations_form cart" data-product_variations="[{&quot;display_price&quot;:13450000,&quot;display_regular_price&quot;:13450000,&quot;is_in_stock&quot;:true}]">
</form>
</div>
</body>
</html>
HTML;
    }

    private function multiVariationHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta property="product:availability" content="instock" />
</head>
<body>
<div class="post-33325 product type-product instock product-type-variable">
<form class="variations_form cart" data-product_variations="[{&quot;display_price&quot;:15000000,&quot;is_in_stock&quot;:true},{&quot;display_price&quot;:13450000,&quot;is_in_stock&quot;:true},{&quot;display_price&quot;:12000000,&quot;is_in_stock&quot;:false}]">
</form>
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
<div class="post-33325 product type-product outofstock product-type-variable">
<form class="variations_form cart" data-product_variations="[{&quot;display_price&quot;:13450000,&quot;is_in_stock&quot;:false}]">
</form>
</div>
</body>
</html>
HTML;
    }
}
