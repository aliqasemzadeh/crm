<?php

namespace App\Livewire\Panels\Accounting\PriceNote;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Services\PriceFetcher\FetcherUpdater;
use App\Support\DigikalaPriceFetcher;
use App\Support\EtechShopPriceFetcher;
use App\Support\FafaitPriceFetcher;
use App\Support\FaterPriceFetcher;
use App\Support\FeyzComputerPriceFetcher;
use App\Support\HadishPriceFetcher;
use App\Support\JalboPriceFetcher;
use App\Support\MarkaziPriceFetcher;
use App\Support\MytisfoonPriceFetcher;
use App\Support\PcKosarPriceFetcher;
use App\Support\PskMarketPriceFetcher;
use App\Support\SamanPcPriceFetcher;
use App\Support\SelePriceFetcher;
use App\Support\SetareganPriceFetcher;
use App\Support\SnappShopPriceFetcher;
use App\Support\TechnolifePriceFetcher;
use App\Support\TechnosunPriceFetcher;
use App\Support\WooPriceFetcher;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class FetcherCard extends Component
{
    public $itemId;

    protected array $supportedFetchers = [
        'DigikalaPriceFetcher' => DigikalaPriceFetcher::class,
        'FafaitPriceFetcher' => FafaitPriceFetcher::class,
        'FaterPriceFetcher' => FaterPriceFetcher::class,
        'MarkaziPriceFetcher' => MarkaziPriceFetcher::class,
        'SetareganPriceFetcher' => SetareganPriceFetcher::class,
        'HadishPriceFetcher' => HadishPriceFetcher::class,
        'TechnolifePriceFetcher' => TechnolifePriceFetcher::class,
        'SnappShopPriceFetcher' => SnappShopPriceFetcher::class,
        'SelePriceFetcher' => SelePriceFetcher::class,
        'MytisfoonPriceFetcher' => MytisfoonPriceFetcher::class,
        'SamanPcPriceFetcher' => SamanPcPriceFetcher::class,
        'FeyzComputerPriceFetcher' => FeyzComputerPriceFetcher::class,
        'EtechShopPriceFetcher' => EtechShopPriceFetcher::class,
        'TechnosunPriceFetcher' => TechnosunPriceFetcher::class,
        'JalboPriceFetcher' => JalboPriceFetcher::class,
        'PcKosarPriceFetcher' => PcKosarPriceFetcher::class,
        'PskMarketPriceFetcher' => PskMarketPriceFetcher::class,
        'WooCommerce' => WooPriceFetcher::class,
    ];

    #[Computed]
    public function fetchers()
    {
        $cacheKey = 'item-fetchers-'.$this->itemId;

        $cached = Cache::get($cacheKey);

        if ($this->isValidFetchersCollection($cached)) {
            return $cached;
        }

        if ($cached !== null) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 3600, function () {
            return ItemPriceFetcher::where('item_id', $this->itemId)->get();
        });
    }

    protected function isValidFetchersCollection(mixed $value): bool
    {
        if (! $value instanceof Collection) {
            return false;
        }

        if ($value->isEmpty()) {
            return true;
        }

        return $value->every(fn ($item) => $item instanceof ItemPriceFetcher);
    }

    protected function bustFetchersCache(): void
    {
        Cache::forget('item-fetchers-'.$this->itemId);
        unset($this->fetchers);
    }

    public function run($id)
    {
        $itemFetcher = ItemPriceFetcher::find($id);

        if (! $itemFetcher) {
            return;
        }

        $success = app(FetcherUpdater::class)->update($itemFetcher);
        $itemFetcher->refresh();
        Flux::toast(
            $success
                ? __('app.saved_successfully', ['name' => __('app.fetcher')])
                : ($itemFetcher->isOutOfStock() ? $itemFetcher->sourceOutOfStockLabel() : __('app.fetcher_fetch_failed')),
            variant: $success ? 'success' : 'danger'
        );

        $this->bustFetchersCache();
    }

    public function delete($id)
    {
        ItemPriceFetcher::find($id)?->delete();
        $this->bustFetchersCache();
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.fetcher')]));
    }

    public function placeholder()
    {
        return <<<'HTML'
            <div class="mt-2"><flux:icon.loader-circle class="size-4" /></div>
        HTML;
    }

    public function render()
    {
        return view('livewire.panels.accounting.price-note.fetcher-card');
    }
}
