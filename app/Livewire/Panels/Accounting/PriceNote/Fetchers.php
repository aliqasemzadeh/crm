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
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class Fetchers extends Component
{
    public $itemId;

    public $fetcher;

    public $link;

    public array $supportedFetchers = [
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

    #[On('panels.accounting.price-note.fetchers.assign-data')]
    public function assignData($id)
    {
        $this->itemId = $id;
        $this->reset(['fetcher', 'link']);
        unset($this->fetchers);
        $this->js('$flux.modal(\'panels.accounting.price-note.fetchers.modal\').show()');
    }

    #[Computed]
    public function fetchers()
    {
        if (! $this->itemId) {
            return collect();
        }

        return ItemPriceFetcher::where('item_id', $this->itemId)->get();
    }

    protected function bustFetchersCache(): void
    {
        Cache::forget('item-fetchers-'.$this->itemId);
        unset($this->fetchers);
    }

    public function add()
    {
        // Livewire does not trim input, and pasted links often carry a space.
        $this->link = trim((string) $this->link);

        $this->validate([
            'fetcher' => 'required',
            'link' => 'required|url',
        ]);

        ItemPriceFetcher::create([
            'item_id' => $this->itemId,
            'fetcher' => $this->fetcher,
            'link' => $this->link,
            'output_unit' => ItemPriceFetcher::inheritedOutputUnit($this->fetcher, $this->link),
        ]);

        $this->bustFetchersCache();
        $this->reset(['fetcher', 'link']);
        Flux::toast(__('app.saved_successfully', ['name' => __('app.fetcher')]));
    }

    public function delete($id)
    {
        ItemPriceFetcher::find($id)?->delete();
        $this->bustFetchersCache();
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.fetcher')]));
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

    public function placeholder()
    {
        return <<<'HTML'
            <flux:icon.loader-circle />
        HTML;
    }

    public function render()
    {
        return view('livewire.panels.accounting.price-note.fetchers');
    }
}
