<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\TechnosunPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TechnosunPriceFetcherTest extends TestCase
{
    private const URL = 'https://technosun.ir/p/1484393/cpu-intel-core-i5-14600k?utm_medium=PPC&utm_source=Torob';

    public function test_json_ld_rial_price_is_converted_to_toman(): void
    {
        Http::fake([
            'technosun.ir/*' => Http::response($this->html(563479000, 'InStock'), 200),
        ]);

        $this->assertSame(56347900, TechnosunPriceFetcher::fetchPrice(self::URL));
    }

    public function test_out_of_stock_product_throws(): void
    {
        Http::fake([
            'technosun.ir/*' => Http::response($this->html(0, 'OutOfStock'), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        TechnosunPriceFetcher::fetchPrice(self::URL);
    }

    public function test_related_product_price_is_not_used_when_main_price_is_missing(): void
    {
        Http::fake([
            'technosun.ir/*' => Http::response($this->relatedCard(), 200),
        ]);

        $this->assertNull(TechnosunPriceFetcher::fetchPrice(self::URL));
    }

    public function test_failed_request_returns_null(): void
    {
        Http::fake([
            'technosun.ir/*' => Http::response('', 500),
        ]);

        $this->assertNull(TechnosunPriceFetcher::fetchPrice(self::URL));
    }

    private function html(int $rialPrice, string $availability): string
    {
        $tomanPrice = intdiv($rialPrice, 10);

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta name="product_price" content="{$tomanPrice}"/>
<meta name="product_old_price" content="0"/>
</head>
<body>
<script type="application/ld+json">{
  "@context": "https://schema.org",
  "@graph": [
    {"@type": "BreadcrumbList", "itemListElement": []},
    {
      "@type": "Product",
      "name": "Core i5 14600K",
      "offers": {
        "@type": "Offer",
        "availability": "https://schema.org/{$availability}",
        "price": {$rialPrice},
        "priceCurrency": "IRR"
      }
    }
  ]
}</script>
{$this->relatedCard()}
</body>
</html>
HTML;
    }

    private function relatedCard(): string
    {
        return '<h4>محصولات مرتبط</h4><div class="swiper-slide"><span class="font-bold text-base">۳۳٬۳۹۵٬۷۰۰ تومان</span></div>';
    }
}
