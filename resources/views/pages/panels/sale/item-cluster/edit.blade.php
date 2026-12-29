<?php

use App\Models\Sepidar\GNR\Grouping;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\INV\Cluster;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

return new #[Layout('layouts.panels.sale')] class extends Component
{
    public Cluster $cluster;

    public string $title = '';

    public string $description = '';

    public bool $is_active = true;

    public string $search = '';

    public string $groupingFilter = '';

    public mixed $selectedItemId = null;

    public function mount(Cluster $cluster): void
    {
        $this->authorize('sales_item_cluster_edit');

        $this->cluster = $cluster;
        $this->title = (string) $cluster->title;
        $this->description = (string) ($cluster->description ?? '');
        $this->is_active = (bool) $cluster->is_active;
    }

    public function saveMeta(): void
    {
        $this->authorize('sales_item_cluster_edit');

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ], [], [
            'title' => __('app.title'),
            'description' => __('app.description'),
            'is_active' => __('app.active'),
        ]);

        $this->cluster->update([
            'title' => trim($validated['title']),
            'description' => trim((string) ($validated['description'] ?? '')) !== ''
                ? trim((string) $validated['description'])
                : null,
            'is_active' => (bool) $validated['is_active'],
        ]);

        Flux::toast(__('app.saved_successfully', ['name' => __('app.item_cluster')]));
    }

    public function updatedGroupingFilter(): void
    {
        unset($this->searchItems);
    }

    public function updatedSelectedItemId(mixed $value): void
    {
        if (! $value) {
            return;
        }

        $this->authorize('sales_item_cluster_edit');

        $itemId = (int) $value;
        $refs = collect($this->cluster->item_refs ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($itemId < 1 || $refs->contains($itemId)) {
            $this->selectedItemId = null;

            return;
        }

        if (! Item::query()->where('ItemID', $itemId)->exists()) {
            $this->selectedItemId = null;

            return;
        }

        $refs->push($itemId);
        $this->cluster->update(['item_refs' => $refs->all()]);
        $this->cluster->syncAvailableItemRefs();
        $this->cluster->refresh();

        $this->selectedItemId = null;
        $this->search = '';
        unset($this->searchItems, $this->items);

        Flux::toast(__('app.saved_successfully', ['name' => __('app.items')]));
    }

    public function sortItems(string $id, int $position): void
    {
        $this->authorize('sales_item_cluster_edit');

        $itemId = (int) $id;
        $refs = collect($this->cluster->item_refs ?? [])
            ->map(fn ($ref) => (int) $ref)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $currentIndex = array_search($itemId, $refs, true);

        if ($currentIndex === false) {
            return;
        }

        $moved = $refs[$currentIndex];
        unset($refs[$currentIndex]);
        $refs = array_values($refs);
        array_splice($refs, $position, 0, [$moved]);
        $refs = array_values($refs);

        $this->cluster->update(['item_refs' => $refs]);
        $this->cluster->refresh();
        unset($this->items);

        Flux::toast(__('app.saved_successfully', ['name' => __('app.sort_order')]));
    }

    public function removeItem(int $itemId): void
    {
        $this->authorize('sales_item_cluster_edit');

        $refs = collect($this->cluster->item_refs ?? [])
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === $itemId)
            ->values()
            ->all();

        $this->cluster->update(['item_refs' => $refs]);
        $this->cluster->syncAvailableItemRefs();
        $this->cluster->refresh();
        unset($this->items);

        Flux::toast(__('app.deleted_successfully', ['name' => __('app.items')]));
    }

    public function removeOutOfStockItems(): void
    {
        $this->authorize('sales_item_cluster_edit');

        $refs = collect($this->cluster->item_refs ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($refs->isEmpty()) {
            return;
        }

        $inStock = $this->inStockIds($refs->all());
        $kept = $refs->filter(fn (int $id) => $inStock->has($id))->values()->all();
        $removed = $refs->count() - count($kept);

        if ($removed < 1) {
            Flux::toast(__('app.no_out_of_stock_items_to_remove'));

            return;
        }

        $this->cluster->update(['item_refs' => $kept]);
        $this->cluster->syncAvailableItemRefs();
        $this->cluster->refresh();
        unset($this->items);

        Flux::toast(__('app.out_of_stock_items_removed', ['count' => number_format($removed)]));
    }

    #[Computed]
    public function items()
    {
        $refs = collect($this->cluster->item_refs ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($refs->isEmpty()) {
            return collect();
        }

        $items = Item::query()
            ->whereIn('ItemID', $refs->all())
            ->get(['ItemID', 'Title', 'Code'])
            ->keyBy('ItemID');

        $inStock = $this->inStockIds($refs->all());

        return $refs->map(function (int $itemId) use ($items, $inStock) {
            $item = $items->get($itemId);

            return [
                'id' => $itemId,
                'title' => (string) ($item?->Title ?? __('app.not_specified')),
                'code' => (string) ($item?->Code ?? ''),
                'in_stock' => $inStock->has($itemId),
            ];
        });
    }

    #[Computed]
    public function groupings()
    {
        $rows = Cache::remember('sale_item_root_groupings_filter_v1', now()->addHours(6), function () {
            return Grouping::query()
                ->whereNull('ParentGroupRef')
                ->where('EntityType', 'SG.Inventory.ItemManagement.Common.ItemCodingGroup')
                ->orderBy('Title')
                ->get(['GroupingID', 'Title'])
                ->map(fn (Grouping $grouping) => [
                    'GroupingID' => $grouping->GroupingID,
                    'Title' => $grouping->Title,
                ])
                ->all();
        });

        return collect($rows);
    }

    #[Computed]
    public function searchItems()
    {
        if (mb_strlen($this->search) < 2) {
            return collect();
        }

        $selected = collect($this->cluster->item_refs ?? [])
            ->map(fn ($id) => (int) $id)
            ->all();

        $items = Item::query()
            ->with('image')
            ->where(function ($query) {
                $query->where('Title', 'like', '%'.$this->search.'%')
                    ->orWhere('Title_En', 'like', '%'.$this->search.'%')
                    ->orWhere('Code', 'like', '%'.$this->search.'%')
                    ->orWhere('IranCode', 'like', '%'.$this->search.'%');
            })
            ->when($selected !== [], fn ($query) => $query->whereNotIn('ItemID', $selected))
            ->when($this->groupingFilter !== '', function ($query) {
                $grouping = Grouping::query()->find((int) $this->groupingFilter);
                if (! $grouping) {
                    return;
                }

                $query->whereIn('CodingGroupRef', $grouping->getAllChildrenIds());
            })
            ->orderBy('Title')
            ->limit(40)
            ->get();

        $inStock = $this->inStockIds($items->pluck('ItemID')->all());

        return $items
            ->map(function (Item $item) use ($inStock) {
                $item->setAttribute('in_stock', $inStock->has((int) $item->ItemID));

                return $item;
            })
            ->sortBy([
                fn (Item $item) => $item->in_stock ? 0 : 1,
                fn (Item $item) => mb_strtolower((string) $item->Title),
            ])
            ->values()
            ->take(15);
    }

    /**
     * @param  array<int, int|string>  $itemIds
     * @return Collection<int, int>
     */
    protected function inStockIds(array $itemIds): Collection
    {
        $ids = collect($itemIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Item::query()
            ->whereIn('ItemID', $ids->all())
            ->whereInStock((string) config('sepidar.FiscalYearRef'))
            ->pluck('ItemID')
            ->map(fn ($id) => (int) $id)
            ->flip();
    }
};
?>

<x-slot name="title">
    {{ __('app.sales') }} — {{ __('app.edit_item_cluster') }}
</x-slot>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.edit_item_cluster') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ $cluster->title }}</flux:subheading>
            </div>
            <flux:button variant="ghost" href="{{ route('panels.sale.item-cluster.index') }}" wire:navigate>
                {{ __('app.back') }}
            </flux:button>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <div class="space-y-6 max-w-4xl">
        <form wire:submit="saveMeta" class="space-y-4">
            <flux:card class="space-y-4">
                <flux:input wire:model="title" label="{{ __('app.title') }}" />
                <flux:textarea wire:model="description" label="{{ __('app.description') }}" rows="3" />
                <flux:field variant="inline">
                    <flux:label>{{ __('app.active') }}</flux:label>
                    <flux:switch wire:model="is_active" />
                    <flux:error name="is_active" />
                </flux:field>
                <flux:button type="submit" variant="primary" color="orange" class="w-full">
                    {{ __('app.save') }}
                </flux:button>
            </flux:card>
        </form>

        <flux:card class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <flux:heading size="lg">{{ __('app.items') }}</flux:heading>
                @if ($this->items->contains(fn (array $row) => ! $row['in_stock']))
                    <flux:button
                        type="button"
                        size="sm"
                        variant="primary"
                        color="rose"
                        icon="package-x"
                        icon:variant="outline"
                        wire:click="removeOutOfStockItems"
                        wire:confirm="{{ __('app.are_you_sure') }}"
                    >
                        {{ __('app.remove_out_of_stock_items') }}
                    </flux:button>
                @endif
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select
                    wire:model.live="groupingFilter"
                    variant="listbox"
                    searchable
                    label="{{ __('app.main_grouping') }}"
                    placeholder="{{ __('app.all_groupings') }}"
                >
                    <flux:select.option value="">{{ __('app.all_groupings') }}</flux:select.option>
                    @foreach ($this->groupings as $grouping)
                        <flux:select.option value="{{ $grouping['GroupingID'] }}">
                            {{ $grouping['Title'] }}
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select
                    wire:model.live="selectedItemId"
                    variant="combobox"
                    :filter="false"
                    :placeholder="__('app.search_placeholder')"
                    label="{{ __('app.add_item') }}"
                >
                    <x-slot name="input">
                        <flux:select.input wire:model.live.debounce.400ms="search" />
                    </x-slot>

                    @foreach ($this->searchItems as $item)
                        <flux:select.option value="{{ $item->ItemID }}" wire:key="cluster-edit-search-{{ $item->ItemID }}">
                            <div class="flex items-center gap-2 {{ $item->in_stock ? '' : 'text-rose-700 dark:text-rose-300' }}">
                                @if($item->image?->Thumbnail || $item->image?->Image)
                                    <img src="data:image/jpeg;base64,{{ base64_encode($item->image?->Thumbnail ?? $item->image?->Image) }}" class="size-6 rounded object-cover" />
                                @else
                                    <flux:icon.package variant="mini" class="{{ $item->in_stock ? 'text-zinc-400' : 'text-rose-500 dark:text-rose-400' }}" />
                                @endif
                                <div>
                                    <div class="text-sm {{ $item->in_stock ? '' : 'font-medium text-rose-700 dark:text-rose-300' }}">{{ $item->Title }}</div>
                                    <div class="text-xs {{ $item->in_stock ? 'text-zinc-500' : 'text-rose-600/80 dark:text-rose-400/80' }}">
                                        {{ $item->Code }}
                                        @unless ($item->in_stock)
                                            · {{ __('app.out_of_stock') }}
                                        @endunless
                                    </div>
                                </div>
                            </div>
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column class="w-10"></flux:table.column>
                    <flux:table.column>{{ __('app.code') }}</flux:table.column>
                    <flux:table.column>{{ __('app.title') }}</flux:table.column>
                    <flux:table.column>{{ __('app.stock') }}</flux:table.column>
                    <flux:table.column>{{ __('app.options') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows wire:sort="sortItems">
                    @forelse ($this->items as $row)
                        <flux:table.row
                            wire:key="cluster-edit-row-{{ $row['id'] }}"
                            wire:sort:item="{{ $row['id'] }}"
                            class="{{ $row['in_stock'] ? '' : 'bg-rose-50 dark:bg-rose-500/10' }}"
                        >
                            <flux:table.cell>
                                <flux:tooltip content="{{ __('app.sort_order') }}">
                                    <button type="button" wire:sort:handle class="cursor-grab p-1 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-300">
                                        <flux:icon name="grip-vertical" variant="micro" />
                                    </button>
                                </flux:tooltip>
                            </flux:table.cell>
                            <flux:table.cell class="{{ $row['in_stock'] ? '' : 'text-rose-700 dark:text-rose-300' }}">{{ $row['code'] }}</flux:table.cell>
                            <flux:table.cell class="{{ $row['in_stock'] ? '' : 'font-medium text-rose-700 dark:text-rose-300' }}">{{ $row['title'] }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($row['in_stock'])
                                    <flux:badge color="green" size="sm">{{ __('app.item_stock') }}</flux:badge>
                                @else
                                    <flux:badge color="rose" size="sm">{{ __('app.out_of_stock') }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <div wire:sort:ignore>
                                    <flux:tooltip content="{{ __('app.delete') }}">
                                        <flux:button
                                            size="xs"
                                            variant="primary"
                                            color="red"
                                            icon="trash"
                                            icon:variant="outline"
                                            wire:click="removeItem({{ $row['id'] }})"
                                            wire:confirm="{{ __('app.are_you_sure') }}"
                                        />
                                    </flux:tooltip>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="text-center text-zinc-500">
                                {{ __('app.no_results') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    </div>
</div>
