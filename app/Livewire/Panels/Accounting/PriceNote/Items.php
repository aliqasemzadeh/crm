<?php

namespace App\Livewire\Panels\Accounting\PriceNote;

use App\Models\Sepidar\INV\Item;
use App\Support\ItemVat;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Illuminate\Support\Facades\Cache;

class Items extends Component
{
    public string $search = '';

    public $groupingId;

    #[On('panels.accounting.price-note.items.refresh')]
    public function refresh(): void
    {
        Cache::forget("items_by_grouping_v2_{$this->groupingId}");
        unset($this->items);
    }

    public function mount($groupingId): void
    {
        $this->groupingId = $groupingId;
    }

    #[Computed]
    public function items()
    {
        $groupingId = $this->groupingId;

        if (!blank($this->search)) {
            $items = Item::query()
                ->where('CodingGroupRef', $groupingId)
                ->where('Title', 'like', '%' . $this->search . '%')
                ->get();

            ItemVat::prefetchLastReceiptLines($items->pluck('ItemID')->map(fn ($id): int => (int) $id)->all());

            return $items;
        }

        $cacheKey = "items_by_grouping_v2_{$groupingId}";
        $items = Cache::remember($cacheKey, now()->addMinutes(8000), function () use ($groupingId) {
            return Item::query()
                ->where('CodingGroupRef', $groupingId)
                ->get();
        });

        ItemVat::prefetchLastReceiptLines($items->pluck('ItemID')->map(fn ($id): int => (int) $id)->all());

        return $items;
    }

    public function placeholder()
    {
        return <<<'HTML'
        <div>
            <flux:icon.loader-circle />
        </div>
        HTML;
    }

    public function render()
    {
        return view('livewire.panels.accounting.price-note.items');
    }
}
