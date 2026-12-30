<?php

namespace Tests\Unit\Support;

use App\Support\EtechShopPriceFetcher;
use App\Support\FetcherOutOfStockException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EtechShopPriceFetcherTest extends TestCase
{
    public function test_irr_labeled_amount_is_kept_as_toman(): void
    {
        Http::fake([
            'etechshop.ir/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = EtechShopPriceFetcher::fetchPrice(
            'https://etechshop.ir/product/8958/asus-prime-h610m-a-ddr5'
        );

        $this->assertSame(16499000, $price);
        $this->assertNotSame(1649900, $price);
    }

    public function test_discounted_selling_price_is_used_instead_of_old_price(): void
    {
        Http::fake([
            'etechshop.ir/*' => Http::response($this->buyBoxOnlyHtml(), 200),
        ]);

        $price = EtechShopPriceFetcher::fetchPrice('https://etechshop.ir/product/8958');

        $this->assertSame(16499000, $price);
        $this->assertNotSame(19800000, $price);
    }

    public function test_related_out_of_stock_labels_do_not_hide_main_price(): void
    {
        Http::fake([
            'etechshop.ir/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = EtechShopPriceFetcher::fetchPrice('https://etechshop.ir/product/8958');

        $this->assertSame(16499000, $price);
    }

    public function test_out_of_stock_product_throws(): void
    {
        Http::fake([
            'etechshop.ir/*' => Http::response($this->outOfStockHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        EtechShopPriceFetcher::fetchPrice('https://etechshop.ir/product/8958');
    }

    private function inStockHtml(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<meta property="og:price:amount" content="16499000" />
<meta property="og:price:currency" content="IRR" />
<meta name="product_price" content="16499000" />
<meta name="product_old_price" content="19800000" />
<meta name="availability" content="instock" />
<meta name="product_available" content="1" />
<script type="application/ld+json">{"@graph":[{"@type":"Product","offers":{"@type":"Offer","priceCurrency":"IRR","price":"16499000","availability":"https://schema.org/InStock"}}]}</script>
</head>
<body>
<div class="product-detail-price">
<del>19,800,000<span>تومان</span></del>
<ins>16,499,000<span>تومان</span></ins>
</div>
<div class="product-card"><div class="out-of-stock">ناموجود</div></div>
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
<meta name="availability" content="instock" />
<meta name="product_available" content="1" />
</head>
<body>
<div class="product-detail-price">
<del>19,800,000<span>تومان</span></del>
<ins>16,499,000<span>تومان</span></ins>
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
<meta name="product_price" content="16499000" />
<meta name="availability" content="outofstock" />
<meta name="product_available" content="0" />
<script type="application/ld+json">{"@graph":[{"@type":"Product","offers":{"@type":"Offer","priceCurrency":"IRR","price":"16499000","availability":"https://schema.org/OutOfStock"}}]}</script>
</head>
<body>
<div class="product-detail-price">16,499,000 تومان</div>
</body>
</html>
HTML;
    }
}
