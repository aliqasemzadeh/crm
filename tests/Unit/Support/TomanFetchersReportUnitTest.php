<?php

namespace Tests\Unit\Support;

use App\Support\EtechShopPriceFetcher;
use App\Support\FetcherPriceCheck;
use App\Support\FeyzComputerPriceFetcher;
use App\Support\JalboPriceFetcher;
use App\Support\MytisfoonPriceFetcher;
use App\Support\PcKosarPriceFetcher;
use App\Support\PskMarketPriceFetcher;
use App\Support\SamanPcPriceFetcher;
use App\Support\SelePriceFetcher;
use App\Support\TechnosunPriceFetcher;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TomanFetchersReportUnitTest extends TestCase
{
    /**
     * @param  class-string  $fetcher
     */
    #[DataProvider('fetchers')]
    public function test_price_is_accepted_with_automatic_unit_and_no_receipt(string $fetcher, int $listedPrice): void
    {
        Http::fake(['*' => Http::response('<script type="application/ld+json">'.json_encode([
            '@type' => 'Product',
            'offers' => ['price' => $listedPrice, 'priceCurrency' => 'IRR', 'availability' => 'https://schema.org/InStock'],
        ]).'</script>', 200)]);

        $unit = null;
        $amount = $fetcher::fetchPrice('https://shop.test/product/1', null, $unit);
        $check = FetcherPriceCheck::evaluate($amount, $unit, 'auto', 0);

        $this->assertSame(14299000, $amount);
        $this->assertSame('toman', $unit);
        $this->assertSame('قبول', $check['status']);
        $this->assertSame(14299000, $check['toman']);
    }

    /**
     * @return array<string, array{class-string, int}>
     */
    public static function fetchers(): array
    {
        return [
            'sele' => [SelePriceFetcher::class, 142990000],
            'mytisfoon' => [MytisfoonPriceFetcher::class, 142990000],
            'samanpc' => [SamanPcPriceFetcher::class, 142990000],
            'feyz' => [FeyzComputerPriceFetcher::class, 142990000],
            // etechshop labels Toman amounts as IRR.
            'etechshop' => [EtechShopPriceFetcher::class, 14299000],
            'technosun' => [TechnosunPriceFetcher::class, 142990000],
            'jalbo' => [JalboPriceFetcher::class, 142990000],
            'pckosar' => [PcKosarPriceFetcher::class, 142990000],
            'pskmarket' => [PskMarketPriceFetcher::class, 142990000],
        ];
    }
}
