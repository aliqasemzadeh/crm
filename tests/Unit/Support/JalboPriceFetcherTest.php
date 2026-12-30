<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\JalboPriceFetcher;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JalboPriceFetcherTest extends TestCase
{
    private const URL = 'https://jalbo.net/product/asus-dual-geforce-rtx-5060';

    public function test_cheapest_in_stock_variant_is_used_and_converted_to_toman(): void
    {
        $this->fakePage($this->groupPage('InStock', 'InStock'));

        $this->assertSame(180200000, JalboPriceFetcher::fetchPrice(self::URL.'?off=267054'));
    }

    public function test_out_of_stock_variant_is_skipped(): void
    {
        $this->fakePage($this->groupPage('OutOfStock', 'InStock'));

        $this->assertSame(186000000, JalboPriceFetcher::fetchPrice(self::URL));
    }

    public function test_variant_in_link_selects_its_own_price(): void
    {
        $this->fakePage($this->groupPage('InStock', 'InStock'));

        $this->assertSame(186000000, JalboPriceFetcher::fetchPrice(self::URL.'?variant=7113970'));
    }

    #[DataProvider('unavailableVariants')]
    public function test_unavailable_variant_in_link_throws(string $variantId): void
    {
        $this->fakePage($this->groupPage('InStock', 'OutOfStock'));

        $this->expectException(FetcherOutOfStockException::class);

        JalboPriceFetcher::fetchPrice(self::URL.'?variant='.$variantId);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unavailableVariants(): array
    {
        return ['sold out' => ['7113970'], 'no longer listed' => ['999']];
    }

    public function test_single_product_price_is_converted_to_toman(): void
    {
        $this->fakePage($this->page('instock', [
            '@type' => 'Product',
            'offers' => $this->offer(148000000, 'InStock'),
        ]));

        $this->assertSame(14800000, JalboPriceFetcher::fetchPrice(self::URL));
    }

    public function test_out_of_stock_product_with_old_price_throws(): void
    {
        $this->fakePage($this->page('oos', [
            '@type' => 'Product',
            'offers' => $this->offer(82500000, 'OutOfStock'),
        ]));

        $this->expectException(FetcherOutOfStockException::class);

        JalboPriceFetcher::fetchPrice(self::URL);
    }

    public function test_oos_meta_without_json_ld_throws(): void
    {
        $this->fakePage($this->page('oos'));

        $this->expectException(FetcherOutOfStockException::class);

        JalboPriceFetcher::fetchPrice(self::URL);
    }

    public function test_buy_box_price_is_used_without_old_or_related_prices(): void
    {
        $this->fakePage($this->page('instock', null, '<del id="ComparePrice">184,000,000</del><span class="price" id="ProductPrice" data-price="180200000">180,200,000</span>'));

        $this->assertSame(180200000, JalboPriceFetcher::fetchPrice(self::URL));
    }

    public function test_related_price_is_not_used_when_main_price_is_missing(): void
    {
        $this->fakePage($this->page('instock'));

        $this->assertNull(JalboPriceFetcher::fetchPrice(self::URL));
    }

    public function test_failed_request_returns_null(): void
    {
        Http::fake(['jalbo.net/*' => Http::response('', 500)]);

        $this->assertNull(JalboPriceFetcher::fetchPrice(self::URL));
    }

    private function fakePage(string $html): void
    {
        Http::fake(['jalbo.net/*' => Http::response($html, 200)]);
    }

    private function groupPage(string $firstStock, string $secondStock): string
    {
        return $this->page('instock', [
            '@type' => 'ProductGroup',
            'hasVariant' => [
                ['@type' => 'Product', 'sku' => '5127750', 'offers' => $this->offer(1802000000, $firstStock)],
                ['@type' => 'Product', 'sku' => '7113970', 'offers' => $this->offer(1860000000, $secondStock)],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function offer(int $rialPrice, string $availability): array
    {
        return [
            '@type' => 'Offer',
            'availability' => 'https://schema.org/'.$availability,
            'price' => $rialPrice,
            'priceCurrency' => 'IRR',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $product
     */
    private function page(string $availability, ?array $product = null, string $buyBox = ''): string
    {
        $jsonLd = $product === null
            ? ''
            : '<script type="application/ld+json">'.json_encode([$product, ['@type' => 'BreadcrumbList']]).'</script>';

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta property="product:availability" content="{$availability}" >
{$jsonLd}
</head>
<body>
<div class="price-area">{$buyBox}</div>
<div id="box_related"><span class="price d-block">385,000,000</span> <span class="currency">تومان</span></div>
</body>
</html>
HTML;
    }
}
