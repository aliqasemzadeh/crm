<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\FetcherPriceCheck;
use App\Support\HadishPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HadishPriceFetcherTest extends TestCase
{
    public function test_in_stock_product_uses_main_price_and_ignores_similar_products(): void
    {
        Http::fake([
            'www.ehadish.com/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = HadishPriceFetcher::fetchPrice(
            'https://www.ehadish.com/product/category-power-supply/30816-green-gp400a-eco-d/'
        );

        $this->assertSame(12500000, $price);
        $this->assertNotSame(8800000, $price);
    }

    public function test_price_is_accepted_as_toman_without_a_warehouse_receipt(): void
    {
        Http::fake([
            'www.ehadish.com/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $unit = null;
        $price = HadishPriceFetcher::fetchPrice(
            'https://www.ehadish.com/product/category-power-supply/30816-green-gp400a-eco-d/',
            null,
            $unit
        );
        $check = FetcherPriceCheck::evaluate($price, $unit, 'auto', 0);

        $this->assertSame('toman', $unit);
        $this->assertSame('قبول', $check['status']);
        $this->assertSame(12500000, $check['toman']);
    }

    public function test_out_of_stock_product_does_not_use_similar_product_price(): void
    {
        Http::fake([
            'www.ehadish.com/*' => Http::response($this->outOfStockHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        HadishPriceFetcher::fetchPrice(
            'https://www.ehadish.com/product/category-power-supply/30818-green-gp450a-eco-d/'
        );
    }

    public function test_json_ld_rial_price_is_converted_to_toman_when_buy_box_is_missing(): void
    {
        Http::fake([
            'www.ehadish.com/*' => Http::response($this->jsonLdOnlyHtml(), 200),
        ]);

        $price = HadishPriceFetcher::fetchPrice(
            'https://www.ehadish.com/product/category-power-supply/30816-green-gp400a-eco-d/'
        );

        $this->assertSame(12500000, $price);
    }

    private function inStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<script type=application/ld+json>{"@context":"https://schema.org/","@type":"Product","name":"GP400A-ECO D","offers":{"@type":"Offer","priceCurrency":"IRR","price":"125000000","availability":"https://schema.org/instock"}}</script>
</head>
<body>
<span id=FinalPrice style=display:none>12500000</span>
<div id=Price_Div>
<input id=minPrice type=hidden value=12500000>
<div class=bx-price>12,500,000 <span>تومان</span></div>
</div>
<section class=component-slider>
<h3>محصولات مشابه</h3>
<div class=bx-price>8,800,000 تومان</div>
</section>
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
<script type=application/ld+json>{"@context":"https://schema.org/","@type":"Product","name":"GP450A-ECO D","offers":{"@type":"Offer","priceCurrency":"IRR","price":"0","availability":"https://schema.org/OutOfStock"}}</script>
</head>
<body>
<section class=component-slider>
<h3>محصولات مشابه</h3>
<div class=bx-price>12,500,000 تومان</div>
</section>
<input type=hidden value=0 id=TorobMinPrice>
<span id=FinalPrice style=display:none>0</span>
<div id=Price_Div></div>
<button class="btn btn-awareme">اطلاع رسانی از موجود شدن این کالا</button>
</body>
</html>
HTML;
    }

    private function jsonLdOnlyHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<script type="application/ld+json">{"@type":"Product","offers":{"priceCurrency":"IRR","price":125000000,"availability":"https://schema.org/InStock"}}</script>
</head>
<body>
<section>
<h3>محصولات مشابه</h3>
<div class=bx-price>8,800,000 تومان</div>
</section>
</body>
</html>
HTML;
    }
}
