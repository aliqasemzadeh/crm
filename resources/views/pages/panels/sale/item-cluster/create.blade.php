<?php

use App\Livewire\Forms\Sale\ItemClusterForm;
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
    public ItemClusterForm $form;

    public string $search = '';

    public string $groupingFilter = '';

    public mixed $selectedItemId = null;

    /** @var array<int, array{id: int, title: string, code: string, in_stock: bool}> */
    public array $selectedItems = [];

    public function mount(): void
    {
        $this->authorize('sales_item_cluster_create');

        $this->form->reset();
        $this->form->is_active = true;
        $this->form->item_refs = [];

        $pending = session()->pull('sale.item_cluster.pending_item_refs', []);
        $refs = collect($pending)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $this->form->item_refs = $refs;
        $this->loadSelectedItems();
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

        $itemId = (int) $value;
        if ($itemId < 1 || in_array($itemId, $this->form->item_refs, true)) {
            $this->selectedItemId = null;

            return;
        }

        $item = Item::query()->where('ItemID', $itemId)->first(['ItemID', 'Title', 'Code']);
        if (! $item) {
            $this->selectedItemId = null;

            return;
        }

        $this->form->item_refs[] = $itemId;
        $this->selectedItems[$itemId] = [
            'id' => $itemId,
            'title' => (string) $item->Title,
            'code' => (string) $item->Code,
            'in_stock' => $this->inStockIds([$itemId])->has($itemId),
        ];

        $this->selectedItemId = null;
        $this->search = '';
        unset($this->searchItems);
    }

    public function sortItems(string $id, int $position): void
    {
        $itemId = (int) $id;
        $refs = array_values(array_map('intval', $this->form->item_refs));
        $currentIndex = array_search($itemId, $refs, true);

        if ($currentIndex === false) {
            return;
        }

        $moved = $refs[$currentIndex];
        unset($refs[$currentIndex]);
        $refs = array_values($refs);
        array_splice($refs, $position, 0, [$moved]);
        $this->form->item_refs = array_values($refs);

        $ordered = [];
        foreach ($this->form->item_refs as $ref) {
            if (isset($this->selectedItems[$ref])) {
                $ordered[$ref] = $this->selectedItems[$ref];
            }
        }
        $this->selectedItems = $ordered;
    }

    public function removeItem(int $itemId): void
    {
        $this->form->item_refs = array_values(array_filter(
            $this->form->item_refs,
            fn ($id) => (int) $id !== $itemId
        ));
        unset($this->selectedItems[$itemId]);
    }

    public function removeOutOfStockItems(): void
    {
        $outOfStockIds = collect($this->selectedItems)
            ->filter(fn (array $item) => ! ($item['in_stock'] ?? true))
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($outOfStockIds === []) {
            Flux::toast(__('app.no_out_of_stock_items_to_remove'));

            return;
        }

        $this->form->item_refs = array_values(array_filter(
            $this->form->item_refs,
            fn ($id) => ! in_array((int) $id, $outOfStockIds, true)
        ));

        foreach ($outOfStockIds as $itemId) {
            unset($this->selectedItems[$itemId]);
        }

        Flux::toast(__('app.out_of_stock_items_removed', ['count' => number_format(count($outOfStockIds))]));
    }

    public function save()
    {
        $this->authorize('sales_item_cluster_create');

        $this->form->validate();
        $payload = $this->form->toPayload();
        $payload['created_by'] = auth()->id();
        $payload['sort_order'] = (int) Cluster::query()->max('sort_order') + 1;

        $cluster = Cluster::query()->create($payload);
        $cluster->syncAvailableItemRefs();

        Flux::toast(__('app.saved_successfully', ['name' => __('app.item_cluster')]));

        return $this->redirect(route('panels.sale.item-cluster.edit', $cluster), navigate: true);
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

        $selected = $this->form->item_refs;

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

    public function loadSelectedItems(): void
    {
        $this->selectedItems = [];

        if ($this->form->item_refs === []) {
            return;
        }

        $items = Item::query()
            ->whereIn('ItemID', $this->form->item_refs)
            ->get(['ItemID', 'Title', 'Code'])
            ->keyBy('ItemID');

        $inStock = $this->inStockIds($this->form->item_refs);

        foreach ($this->form->item_refs as $itemId) {
            $item = $items->get($itemId);
            $this->selectedItems[$itemId] = [
                'id' => $itemId,
                'title' => (string) ($item?->Title ?? __('app.not_specified')),
                'code' => (string) ($item?->Code ?? ''),
                'in_stock' => $inStock->has((int) $itemId),
            ];
        }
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
    {{ __('app.sales') }} — {{ __('app.create_item_cluster') }}
</x-slot>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.create_item_cluster') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('app.item_clusters_description') }}</flux:subheading>
            </div>
            <flux:button variant="ghost" href="{{ route('panels.sale.item-cluster.index') }}" wire:navigate>
                {{ __('app.back') }}
            </flux:button>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <form wire:submit="save" class="space-y-6 max-w-4xl">
        <flux:card class="space-y-4">
            <flux:input wire:model="form.title" label="{{ __('app.title') }}" />
            <flux:textarea wire:model="form.description" label="{{ __('app.description') }}" rows="3" />
            <flux:field variant="inline">
                <flux:label>{{ __('app.active') }}</flux:label>
                <flux:switch wire:model="form.is_active" />
                <flux:error name="form.is_active" />
            </flux:field>
        </flux:card>

        <flux:card class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <flux:heading size="lg">{{ __('app.items') }}</flux:heading>
                @if (collect($selectedItems)->contains(fn (array $item) => ! ($item['in_stock'] ?? true)))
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
                        <flux:select.option value="{{ $item->ItemID }}" wire:key="cluster-create-search-{{ $item->ItemID }}">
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
            <flux:error name="form.item_refs" />

            <flux:table>
                <flux:table.columns>
                    <flux:table.column class="w-10"></flux:table.column>
                    <flux:table.column>{{ __('app.code') }}</flux:table.column>
                    <flux:table.column>{{ __('app.title') }}</flux:table.column>
                    <flux:table.column>{{ __('app.stock') }}</flux:table.column>
                    <flux:table.column>{{ __('app.options') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows wire:sort="sortItems">
                    @forelse ($selectedItems as $selected)
                        <flux:table.row
                            wire:key="cluster-create-row-{{ $selected['id'] }}"
                            wire:sort:item="{{ $selected['id'] }}"
                            class="{{ ($selected['in_stock'] ?? true) ? '' : 'bg-rose-50 dark:bg-rose-500/10' }}"
                        >
                            <flux:table.cell>
                                <flux:tooltip content="{{ __('app.sort_order') }}">
                                    <button type="button" wire:sort:handle class="cursor-grab p-1 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-300">
                                        <flux:icon name="grip-vertical" variant="micro" />
                                    </button>
                                </flux:tooltip>
                            </flux:table.cell>
                            <flux:table.cell class="{{ ($selected['in_stock'] ?? true) ? '' : 'text-rose-700 dark:text-rose-300' }}">{{ $selected['code'] }}</flux:table.cell>
                            <flux:table.cell class="{{ ($selected['in_stock'] ?? true) ? '' : 'font-medium text-rose-700 dark:text-rose-300' }}">{{ $selected['title'] }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($selected['in_stock'] ?? true)
                                    <flux:badge color="green" size="sm">{{ __('app.item_stock') }}</flux:badge>
                                @else
                                    <flux:badge color="rose" size="sm">{{ __('app.out_of_stock') }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <div wire:sort:ignore>
                                    <flux:tooltip content="{{ __('app.delete') }}">
                                        <flux:button
                                            type="button"
                                            size="xs"
                                            variant="primary"
                                            color="red"
                                            icon="trash"
                                            icon:variant="outline"
                                            wire:click="removeItem({{ $selected['id'] }})"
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

        <flux:button type="submit" variant="primary" color="orange" class="w-full md:w-auto">
            {{ __('app.save') }}
        </flux:button>
    </form>
</div>
