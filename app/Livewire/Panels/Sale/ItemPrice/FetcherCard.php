<?php

namespace App\Livewire\Panels\Sale\ItemPrice;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Services\PriceFetcher\FetcherUpdater;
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
        $this->authorize('sales_item_fetchers');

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
        return view('livewire.panels.sale.item-price.fetcher-card');
    }
}
