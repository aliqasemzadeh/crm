<?php

namespace App\Livewire\Panels\Sale\ItemPrice;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class Fetchers extends Component
{
    #[\Livewire\Attributes\Locked]
    public $itemId;
    #[\Livewire\Attributes\Locked]
    public ?int $editingId = null;
    public $floor = 0;
    public string $unit = 'auto';
    public $fetcher;
    public $link;

    #[\Livewire\Attributes\Locked]
    public array $supportedFetchers = [
        'DigikalaPriceFetcher' => \App\Support\DigikalaPriceFetcher::class,
        'FafaitPriceFetcher' => \App\Support\FafaitPriceFetcher::class,
        'FaterPriceFetcher' => \App\Support\FaterPriceFetcher::class,
        'MarkaziPriceFetcher' => \App\Support\MarkaziPriceFetcher::class,
        'SetareganPriceFetcher' => \App\Support\SetareganPriceFetcher::class,
        'HadishPriceFetcher' => \App\Support\HadishPriceFetcher::class,
        'TechnolifePriceFetcher' => \App\Support\TechnolifePriceFetcher::class,
        'SnappShopPriceFetcher' => \App\Support\SnappShopPriceFetcher::class,
        'WooCommerce' => \App\Support\WooPriceFetcher::class,
    ];

    #[On('panels.sale.item-price.fetchers.assign-data')]
    public function assignData($id)
    {
        $this->authorize('sales_item_fetchers');

        $this->itemId = $id;
        $this->resetForm();
        unset($this->fetchers);
        $this->js('$flux.modal(\'panels.sale.item-price.fetchers.modal\').show()');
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
        $this->dispatch('panels.sale.item-price.items.refresh');
    }

    public function resetForm(): void
    {
        $this->reset(['editingId', 'fetcher', 'link', 'unit', 'floor']);
        $this->resetValidation();
    }

    private function assignment(int $id): ItemPriceFetcher
    {
        $this->authorize('sales_item_fetchers');
        return ItemPriceFetcher::where('item_id', $this->itemId)->findOrFail($id);
    }

    public function edit(int $id): void
    {
        $row = $this->assignment($id);
        $this->editingId = $id;
        $this->fetcher = $row->fetcher;
        $this->link = $row->link;
        $this->unit = $row->output_unit;
        $this->floor = $row->floor_toman;
    }

    public function add()
    {
        $this->authorize('sales_item_fetchers');
        abort_unless($this->itemId, 404);
        $this->validate([
            'fetcher' => ['required', \Illuminate\Validation\Rule::in(array_keys($this->supportedFetchers))],
            'link' => 'required|url:http,https|max:2048',
            'unit' => 'required|in:auto,rial,toman',
            'floor' => 'required|integer|min:0|max:99999999999999',
        ]);

        $row = $this->editingId ? $this->assignment($this->editingId) : new ItemPriceFetcher;
        $row->fill([
            'output_unit' => $this->unit,
            'floor_toman' => $this->floor,
            'last_test' => null,
            'item_id' => $this->itemId,
            'fetcher' => $this->fetcher,
            'link' => $this->link,
        ]);

        if ($row->isDirty(['fetcher', 'link'])) {
            $row->price = null;
            $row->message = null;
        }
        $row->save();
        $this->bustFetchersCache();
        $this->resetForm();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.fetcher')]));
    }

    public function delete($id)
    {
        $this->assignment($id)->delete();
        if ($this->editingId === (int) $id) {
            $this->resetForm();
        }
        $this->bustFetchersCache();
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.fetcher')]));
    }

    public function testPrice(int $id): void
    {
        $row = $this->assignment($id);
        $class = $this->supportedFetchers[$row->fetcher] ?? null;
        $detected = null;
        $amount = null;
        try {
            if (in_array($class, [\App\Support\DigikalaPriceFetcher::class, \App\Support\WooPriceFetcher::class], true)) {
                $amount = $class::fetchPrice($row->link, Log::channel('single'), $detected);
            } elseif ($class) {
                $amount = $class::fetchPrice($row->link, Log::channel('single'));
            }
        } catch (\Exception $e) {
            report($e);
        }
        $row->update(['last_test' => \App\Support\FetcherPriceCheck::evaluate($amount, $detected, $row->output_unit, (int) $row->floor_toman) + ['at' => now()->toDateTimeString()]]);
        $this->bustFetchersCache();
    }

    public function run($id)
    {
        $itemFetcher = $this->assignment($id);

        $fetcherClass = $this->supportedFetchers[$itemFetcher->fetcher] ?? null;

        if ($fetcherClass) {
            try {
                $logger = Log::channel('single');
                $price = $fetcherClass::fetchPrice($itemFetcher->link, $logger);

                if ($price) {
                    $itemFetcher->update([
                        'price' => (string) $price,
                        'message' => null,
                    ]);
                    Flux::toast(__('app.saved_successfully', ['name' => __('app.fetcher')]));
                } else {
                    $itemFetcher->update([
                        'message' => 'Could not fetch price',
                    ]);
                    Flux::toast(text: 'Could not fetch price', variant: 'danger');
                }
            } catch (\Exception $e) {
                $itemFetcher->update([
                    'message' => $e->getMessage(),
                ]);
                Flux::toast(text: $e->getMessage(), variant: 'danger');
            }
        }

        $this->bustFetchersCache();
    }

    public function placeholder()
    {
        return <<<'HTML'
            <flux:icon.loading />
        HTML;
    }

    public function render()
    {
        return view('livewire.panels.sale.item-price.fetchers');
    }
}
