<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\PskMarketPriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PskMarketPriceFetcherTest extends TestCase
{
    private const URL = 'https://pskmarket.com/product/ram-kingmax-16gb-single-3200mhz/?utm_medium=PPC&utm_source=Torob';

    public function test_rial_price_is_converted_to_toman(): void
    {
        $this->fakePage($this->jsonLd(365000000, 'InStock'));

        $this->assertSame(36500000, PskMarketPriceFetcher::fetchPrice(self::URL));
    }

    public function test_sold_out_related_variations_do_not_mark_main_product_out_of_stock(): void
    {
        $this->fakePage($this->jsonLd(365000000, 'InStock').$this->variationForm(44436, 19000000, false));

        $this->assertSame(36500000, PskMarketPriceFetcher::fetchPrice(self::URL));
    }

    public function test_related_variation_price_is_not_used_when_main_price_is_missing(): void
    {
        $this->fakePage($this->variationForm(44436, 19000000, true));

        $this->assertNull(PskMarketPriceFetcher::fetchPrice(self::URL));
    }

    public function test_main_product_variations_are_used_after_a_related_form(): void
    {
        $this->fakePage($this->variationForm(44436, 19000000, false).$this->variationForm(59892, 36500000, true));

        $this->assertSame(36500000, PskMarketPriceFetcher::fetchPrice(self::URL));
    }

    public function test_out_of_stock_product_throws(): void
    {
        $this->fakePage($this->jsonLd(365000000, 'OutOfStock'));

        $this->expectException(FetcherOutOfStockException::class);

        PskMarketPriceFetcher::fetchPrice(self::URL);
    }

    private function fakePage(string $content): void
    {
        Http::fake(['pskmarket.com/*' => Http::response(
            '<!DOCTYPE html><html><body class="product-template-default single single-product postid-59892">'.$content.'</body></html>',
            200
        )]);
    }

    private function jsonLd(int $rialPrice, string $availability): string
    {
        return '<script type="application/ld+json">'.json_encode(['@graph' => [[
            '@type' => 'Product',
            'offers' => [
                '@type' => 'Offer',
                'price' => (string) $rialPrice,
                'priceCurrency' => 'IRR',
                'availability' => 'http://schema.org/'.$availability,
            ],
        ]]]).'</script>';
    }

    private function variationForm(int $productId, int $price, bool $inStock): string
    {
        $variations = htmlspecialchars((string) json_encode([['display_price' => $price, 'is_in_stock' => $inStock]]), ENT_QUOTES);

        return '<form class="variations_form cart" data-product_id="'.$productId.'" data-product_variations="'.$variations.'"></form>';
    }
}
