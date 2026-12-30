<?php

namespace Tests\Unit\Services;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Services\PriceFetcher\FetcherUpdater;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FetcherUpdaterUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('item_price_fetchers');
        Schema::create('item_price_fetchers', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('item_id');
            $table->string('fetcher');
            $table->text('link');
            $table->string('price')->nullable();
            $table->text('message')->nullable();
            $table->unsignedBigInteger('floor_toman')->default(0);
            $table->string('output_unit', 8)->default('auto');
            $table->json('last_test')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_price_change_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Http::fake(['etechshop.ir/*' => Http::response(
            '<meta name="product_price" content="14299000" /><meta name="availability" content="instock" />',
            200
        )]);
    }

    public function test_reported_unit_is_accepted_when_last_receipt_is_far_from_the_market_price(): void
    {
        // Receipt of 8,000,000 Toman, too far from 14,299,000 to infer the unit from it.
        Cache::put('fetcher-receipt-fee-vat-1', 80000000.0, now()->addMinute());
        $row = $this->makeEtechRow('auto');

        $this->assertTrue(app(FetcherUpdater::class)->update($row));
        $this->assertSame('14299000', $row->fresh()->price);
        $this->assertNull($row->fresh()->message);
    }

    public function test_rial_setting_that_contradicts_the_reported_unit_is_rejected(): void
    {
        Cache::put('fetcher-receipt-fee-vat-1', 80000000.0, now()->addMinute());
        $row = $this->makeEtechRow('rial');

        $this->assertFalse(app(FetcherUpdater::class)->update($row));
        $this->assertNull($row->fresh()->price);
        $this->assertSame('مغایرت واحد با تنظیمات', $row->fresh()->last_test['status']);
    }

    private function makeEtechRow(string $unit): ItemPriceFetcher
    {
        return ItemPriceFetcher::query()->create([
            'item_id' => 1,
            'fetcher' => 'EtechShopPriceFetcher',
            'link' => 'https://etechshop.ir/product/9100',
            'output_unit' => $unit,
        ]);
    }
}
