<?php

namespace Tests\Unit\Models;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Services\PriceFetcher\FetcherUpdater;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ItemPriceFetcherOutputUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::put('fetcher-receipt-sqlsrv-down', true, now()->addMinute());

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
            $table->timestamp('last_price_change_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_unit_is_applied_to_same_fetcher_and_domain_only(): void
    {
        $fafait = $this->makeFetcher(1, 'FafaitPriceFetcher', 'https://www.fafait.net/product/a');
        $sameSource = $this->makeFetcher(2, 'FafaitPriceFetcher', 'https://fafait.net/product/b');
        $otherDomain = $this->makeFetcher(3, 'FafaitPriceFetcher', 'https://sikaskala.com/product/c');
        $otherFetcher = $this->makeFetcher(4, 'MarkaziPriceFetcher', 'https://fafait.net/product/d');

        $count = $fafait->applyOutputUnitToSameSource('toman');

        $this->assertSame(2, $count);
        $this->assertSame('toman', $fafait->fresh()->output_unit);
        $this->assertSame('toman', $sameSource->fresh()->output_unit);
        $this->assertSame('auto', $otherDomain->fresh()->output_unit);
        $this->assertSame('auto', $otherFetcher->fresh()->output_unit);
    }

    public function test_new_row_inherits_source_unit(): void
    {
        $this->makeFetcher(1, 'FafaitPriceFetcher', 'https://fafait.net/product/a', 'toman');
        $this->makeFetcher(2, 'FafaitPriceFetcher', 'https://sikaskala.com/product/c', 'rial');

        $this->assertSame('toman', ItemPriceFetcher::inheritedOutputUnit(
            'FafaitPriceFetcher',
            'https://www.fafait.net/product/new'
        ));
        $this->assertSame('auto', ItemPriceFetcher::inheritedOutputUnit(
            'MarkaziPriceFetcher',
            'https://fafait.net/product/new'
        ));
    }

    public function test_stored_raw_amount_is_reevaluated_after_unit_change(): void
    {
        $row = $this->makeFetcher(1, 'FafaitPriceFetcher', 'https://fafait.net/product/a', 'auto', [
            'price' => '100000',
            'last_test' => [
                'amount' => 1000000,
                'unit' => 'rial',
                'toman' => 100000,
                'basis' => 'مقایسه با ورودی انبار',
                'status' => 'قبول',
            ],
        ]);
        $sibling = $this->makeFetcher(2, 'FafaitPriceFetcher', 'https://fafait.net/product/b', 'auto', [
            'price' => '200000',
            'last_test' => [
                'amount' => 2000000,
                'unit' => 'rial',
                'toman' => 200000,
                'basis' => 'مقایسه با ورودی انبار',
                'status' => 'قبول',
            ],
        ]);

        app(FetcherUpdater::class)->applyUnitToSameSource($row, 'toman');

        $this->assertSame('1000000', $row->fresh()->price);
        $this->assertSame('toman', $row->fresh()->last_test['unit']);
        $this->assertSame(1000000, $row->fresh()->last_test['toman']);
        $this->assertSame('2000000', $sibling->fresh()->price);
        $this->assertSame('toman', $sibling->fresh()->output_unit);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function makeFetcher(int $itemId, string $fetcher, string $link, string $unit = 'auto', array $extra = []): ItemPriceFetcher
    {
        return ItemPriceFetcher::query()->create(array_merge([
            'item_id' => $itemId,
            'fetcher' => $fetcher,
            'link' => $link,
            'output_unit' => $unit,
        ], $extra));
    }
}
