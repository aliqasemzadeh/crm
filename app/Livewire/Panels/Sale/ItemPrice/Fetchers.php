<?php

namespace App\Livewire\Panels\Sale\ItemPrice;

use App\Livewire\Forms\Sale\ItemPriceFetcherForm;
use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Models\Sepidar\INV\Item;
use App\Services\PriceFetcher\FetcherUpdater;
use App\Services\Sale\SaleItemPriceStockSnapshot;
use App\Support\DigikalaPriceFetcher;
use App\Support\FetcherOutOfStockException;
use App\Support\FetcherPriceCheck;
use App\Support\FetcherReceiptPrice;
use App\Support\HadishPriceFetcher;
use App\Support\Money;
use App\Support\WooPriceFetcher;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Fetchers extends Component
{
    public ItemPriceFetcherForm $form;

    #[Locked]
    public $itemId;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public array $supportedFetchers = FetcherUpdater::SUPPORTED_FETCHERS;

    #[On('panels.sale.item-price.fetchers.assign-data')]
    public function assignData($id)
    {
        $this->authorize('sales_item_fetchers');

        $this->itemId = $id;
        $this->resetForm();
        unset($this->fetchers, $this->item);
        Flux::modal('panels.sale.item-price.fetchers.modal')->show();
    }

    #[On('panels.sale.item-price.items.refresh')]
    public function refreshItem(): void
    {
        unset($this->fetchers, $this->item);
    }

    #[Computed]
    public function fetchers()
    {
        if (! $this->itemId) {
            return collect();
        }

        return ItemPriceFetcher::where('item_id', $this->itemId)->get();
    }

    #[Computed]
    public function item(): ?Item
    {
        if (! $this->itemId) {
            return null;
        }

        try {
            return Item::query()->find($this->itemId);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function bustFetchersCache(): void
    {
        Cache::forget('item-fetchers-'.$this->itemId);
        app(SaleItemPriceStockSnapshot::class)->forgetFetcherItemIds();
        unset($this->fetchers);
        $this->dispatch('panels.sale.item-price.items.refresh');
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->form->resetDefaults();
        $this->resetValidation();
    }

    private function assignment(int $id): ItemPriceFetcher
    {
        $this->authorize('sales_item_fetchers');

        return ItemPriceFetcher::where('item_id', $this->itemId)->findOrFail($id);
    }

    public function create(): void
    {
        $this->authorize('sales_item_fetchers');
        abort_unless($this->itemId, 404);

        $this->resetForm();
        Flux::modal('panels.sale.item-price.fetchers.form.modal')->show();
    }

    public function edit(int $id): void
    {
        $row = $this->assignment($id);
        $this->editingId = $id;
        $this->form->fetcher = (string) $row->fetcher;
        $this->form->link = (string) $row->link;
        $this->form->unit = $row->output_unit ?: 'auto';
        $this->form->floor = $row->floorRial();
        $this->resetValidation();
        Flux::modal('panels.sale.item-price.fetchers.form.modal')->show();
    }

    public function save(): void
    {
        $this->authorize('sales_item_fetchers');
        abort_unless($this->itemId, 404);
        $this->form->validate();

        $isNew = ! $this->editingId;
        if ($isNew && $this->form->unit === 'auto') {
            $this->form->unit = ItemPriceFetcher::inheritedOutputUnit($this->form->fetcher, $this->form->link);
        }

        $row = $this->editingId ? $this->assignment($this->editingId) : new ItemPriceFetcher;
        $row->fill([
            'output_unit' => $this->form->unit,
            'floor_toman' => (int) round(Money::rialToToman($this->form->floorRial())),
            'item_id' => $this->itemId,
            'fetcher' => $this->form->fetcher,
            'link' => $this->form->link,
        ]);

        if ($row->isDirty(['fetcher', 'link'])) {
            $row->price = null;
            $row->message = null;
            $row->last_test = null;
        }

        $row->save();
        $count = app(FetcherUpdater::class)->applyUnitToSameSource($row, $this->form->unit);
        $this->bustFetchersCache();
        $this->resetForm();
        Flux::modal('panels.sale.item-price.fetchers.form.modal')->close();
        Flux::toast(
            $count > 1
                ? __('app.fetcher_unit_saved', ['count' => $count])
                : __('app.saved_successfully', ['name' => __('app.fetcher')])
        );
    }

    public function delete($id)
    {
        $this->assignment($id)->delete();
        if ($this->editingId === (int) $id) {
            $this->resetForm();
            Flux::modal('panels.sale.item-price.fetchers.form.modal')->close();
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
        $outOfStock = false;
        try {
            if (in_array($class, [DigikalaPriceFetcher::class, HadishPriceFetcher::class, WooPriceFetcher::class], true)) {
                $amount = $class::fetchPrice($row->link, Log::channel('single'), $detected);
            } elseif ($class) {
                $amount = $class::fetchPrice($row->link, Log::channel('single'));
            }
        } catch (FetcherOutOfStockException) {
            $outOfStock = true;
        } catch (\Exception $e) {
            report($e);
        }
        $check = $outOfStock
            ? FetcherPriceCheck::outOfStock(
                $amount,
                $detected,
                $row->output_unit,
                (int) $row->floor_toman,
                FetcherReceiptPrice::lastFeeRial((int) $row->item_id)
            )
            : FetcherPriceCheck::evaluate(
                $amount,
                $detected,
                $row->output_unit,
                (int) $row->floor_toman,
                FetcherReceiptPrice::lastFeeRial((int) $row->item_id)
            );
        $row->update(['last_test' => $check + ['at' => now()->toDateTimeString()]]);
        $this->bustFetchersCache();
    }

    public function run($id)
    {
        $itemFetcher = $this->assignment($id);

        $success = app(FetcherUpdater::class)->update($itemFetcher);
        Flux::toast(
            $success
                ? __('app.saved_successfully', ['name' => __('app.fetcher')])
                : ($itemFetcher->message === __('app.out_of_stock') ? $itemFetcher->message : __('app.fetcher_fetch_failed')),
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
        return view('livewire.panels.sale.item-price.fetchers');
    }
}
