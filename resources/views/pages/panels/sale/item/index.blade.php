<?php

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Models\Sepidar\GNR\Grouping;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\INV\ItemSiteExclusion;
use App\Services\Sale\SaleTemporaryInvoice;
use App\Support\ItemVat;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.panels.sale')] class extends Component
{
    use WithPagination;

    #[\Livewire\Attributes\Locked]
    public bool $fetcherPage = false;

    public string $viewMode = 'stats';

    public string $search = '';

    public string $groupingFilter = '';

    public string $stockFilter = 'in_stock';

    public string $siteCodeFilter = '';

    public string $sortBy = 'CreationDate';

    public string $sortDirection = 'desc';

    /** @var array<int, int> */
    public array $selectedItemIds = [];

    public function mount(): void
    {
        $this->authorize('sales_item_index');
        if (request()->routeIs('panels.sale.item.fetchers')) {
            $this->fetcherPage = true;
            $this->viewMode = 'list';
            $this->siteCodeFilter = 'without_fetcher';
            $this->groupingFilter = request()->string('group')->toString();
            $this->stockFilter = request('stock') === 'all' ? '' : 'in_stock';
        }
    }

    public function sendToTemporaryInvoice(int $itemId, SaleTemporaryInvoice $draft): void
    {
        $this->authorize('sales_invoice_create');

        if (! Item::query()->whereKey($itemId)->exists()) {
            Flux::toast(__('app.failed_to_add_to_temporary_invoice'), variant: 'danger');

            return;
        }

        $draft->add($itemId);
        $this->dispatch('panels.sale.temporary-invoice.updated');
        Flux::toast(__('app.added_to_temporary_invoice'));
    }

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedGroupingFilter(): void
    {
        $this->resetPage();
        unset($this->stats);
    }

    public function updatedStockFilter(): void
    {
        $this->resetPage();
        unset($this->stats);
    }

    public function updatedSiteCodeFilter(): void
    {
        $this->resetPage();
    }

    public function filterByStat(string $key): void
    {
        if ($key === 'without_fetcher') {
            $this->redirectRoute('panels.sale.item.fetchers', ['group' => $this->groupingFilter, 'stock' => $this->stockFilter ?: 'all'], navigate: true);
            return;
        }
        $this->siteCodeFilter = match ($key) {
            'without_irancode' => 'without',
            'with_site_code', 'without_fetcher', 'exceptions' => $key,
            default => '',
        };
        $this->viewMode = 'list';
        $this->resetPage();
        unset($this->items);
    }

    public function backToStats(): void
    {
        if ($this->fetcherPage) {
            $this->redirectRoute('panels.sale.item.index', navigate: true);
            return;
        }
        $this->viewMode = 'stats';
        $this->siteCodeFilter = '';
        $this->search = '';
        $this->selectedItemIds = [];
        $this->resetPage();
        unset($this->items, $this->stats);
    }

    public function restoreSiteExclusion(int $itemId): void
    {
        $this->authorize('sales_item_site_edit');

        ItemSiteExclusion::restoreItem($itemId);
        unset($this->items, $this->stats);
        Flux::toast(__('app.item_site_exclusion_restored'));
    }

    public function toggleItem(int $itemId): void
    {
        $itemId = (int) $itemId;
        $selected = array_map('intval', $this->selectedItemIds);

        if (in_array($itemId, $selected, true)) {
            $this->selectedItemIds = array_values(array_filter(
                $selected,
                fn ($id) => $id !== $itemId
            ));

            return;
        }

        $this->selectedItemIds = array_values(array_unique([...$selected, $itemId]));
    }

    public function togglePageSelection(): void
    {
        $pageIds = $this->items->getCollection()
            ->pluck('ItemID')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($pageIds === []) {
            return;
        }

        $selected = array_map('intval', $this->selectedItemIds);
        $allSelected = collect($pageIds)->every(fn ($id) => in_array($id, $selected, true));

        if ($allSelected) {
            $this->selectedItemIds = array_values(array_filter(
                $selected,
                fn ($id) => ! in_array($id, $pageIds, true)
            ));

            return;
        }

        $this->selectedItemIds = array_values(array_unique([...$selected, ...$pageIds]));
    }

    public function clearSelection(): void
    {
        $this->selectedItemIds = [];
    }

    public function addSelectedToSiteExclusions(): void
    {
        $this->authorize('sales_item_site_edit');

        $itemIds = $this->selectedExistingItemIds();

        if ($itemIds === []) {
            return;
        }

        $added = ItemSiteExclusion::excludeMany($itemIds, Auth::id());

        $this->selectedItemIds = [];
        $this->resetPage();
        unset($this->items, $this->stats);

        if ($added === 0) {
            Flux::toast(__('app.items_site_exclusions_already'), variant: 'warning');

            return;
        }

        Flux::toast(__('app.items_site_exclusions_saved', ['count' => $added]));
    }

    public function restoreSelectedFromSiteExclusions(): void
    {
        $this->authorize('sales_item_site_edit');

        $itemIds = $this->selectedExistingItemIds();

        if ($itemIds === []) {
            return;
        }

        $restored = ItemSiteExclusion::restoreMany($itemIds);

        $this->selectedItemIds = [];
        $this->resetPage();
        unset($this->items, $this->stats);

        Flux::toast(__('app.items_site_exclusions_restored', ['count' => $restored]));
    }

    /**
     * @return list<int>
     */
    private function selectedExistingItemIds(): array
    {
        $itemIds = array_values(array_unique(array_map('intval', $this->selectedItemIds)));

        if ($itemIds === []) {
            return [];
        }

        return Item::query()
            ->whereIntegerInRaw('ItemID', $itemIds)
            ->pluck('ItemID')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    #[On('panels.sale.item.upload-image.saved')]
    public function refreshAfterImageUpload(): void
    {
        unset($this->items);
    }

    #[On('panels.sale.item-price.items.refresh')]
    public function refreshAfterSiteCodeUpdate(): void
    {
        unset($this->items, $this->stats, $this->pageFetchers);
    }

    /**
     * @return Builder<Item>
     */
    private function itemsBaseQuery(bool $withRelations = true): Builder
    {
        $fiscalYearRef = (string) config('sepidar.FiscalYearRef');

        return Item::query()
            ->when($withRelations, function (Builder $query) use ($fiscalYearRef): void {
                $query->with(['grouping', 'image', 'creator'])
                    ->withSum([
                        'stockSummaries as stock_quantity' => function ($stockQuery) use ($fiscalYearRef): void {
                            $stockQuery->where('FiscalYearRef', $fiscalYearRef);
                        },
                    ], 'Quantity');
            })
            ->when($this->groupingFilter !== '', function (Builder $query): void {
                $grouping = Grouping::query()->find((int) $this->groupingFilter);
                if (! $grouping) {
                    return;
                }

                $query->whereIn('CodingGroupRef', $grouping->getAllChildrenIds());
            })
            ->when($this->stockFilter === 'in_stock', function (Builder $query) use ($fiscalYearRef): void {
                $query->whereInStock($fiscalYearRef);
            });
    }

    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    private function applySiteListFilter(Builder $query, string $filter): Builder
    {
        if ($filter === 'exceptions') {
            return $query->siteExcluded();
        }

        $query->notSiteExcluded();

        if ($filter === 'with_site_code') {
            return $query->withSiteCode();
        }

        if ($filter === 'without_fetcher') {
            // Fetcher assignments and Sepidar items use separate database connections.
            $assignedIds = ItemPriceFetcher::query()->whereNotNull('item_id')->distinct()->pluck('item_id');

            return $query->withSiteCode()->whereIntegerNotInRaw('ItemID', $assignedIds);
        }

        if ($filter === 'without') {
            $query->withoutSiteCode();
        }

        return $query;
    }

    public function listTitle(): string
    {
        return match ($this->siteCodeFilter) {
            'without' => __('app.sales_items_without_site_code_excepted'),
            'with_site_code' => __('app.sales_items_with_site_code'),
            'without_fetcher' => __('app.sales_items_with_site_code_without_fetcher'),
            'exceptions' => __('app.sales_items_site_exclusions'),
            default => $this->stockFilter === 'in_stock'
                ? __('app.warehouse_stats_in_stock_total')
                : __('app.all_items'),
        };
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
    public function stats(): Collection
    {
        $baseQuery = $this->itemsBaseQuery(false);
        $total = (clone $baseQuery)->notSiteExcluded()->count();
        $withIranCode = (clone $baseQuery)->notSiteExcluded()->withSiteCode()->count();
        $withoutIranCode = (clone $baseQuery)->notSiteExcluded()->withoutSiteCode()->count();
        $exceptions = (clone $baseQuery)->siteExcluded()->count();

        return collect([
            [
                'key' => 'all',
                'label' => $this->stockFilter === 'in_stock'
                    ? __('app.warehouse_stats_in_stock_total')
                    : __('app.all_items'),
                'value' => $total,
                'icon' => 'boxes',
                'frame' => 'border-zinc-200 dark:border-zinc-700 hover:border-zinc-400 dark:hover:border-zinc-500',
                'icon_bg' => 'bg-zinc-100 dark:bg-zinc-900/30',
                'icon_text' => 'text-zinc-600 dark:text-zinc-400',
            ],
            [
                'key' => 'with_site_code',
                'label' => __('app.sales_items_with_site_code_excepted'),
                'value' => $withIranCode,
                'icon' => 'globe',
                'frame' => 'border-emerald-200 dark:border-emerald-800 hover:border-emerald-400',
                'icon_bg' => 'bg-emerald-100 dark:bg-emerald-900/30',
                'icon_text' => 'text-emerald-700 dark:text-emerald-400',
            ],
            [
                'key' => 'without_irancode',
                'label' => __('app.sales_items_without_site_code_excepted'),
                'value' => $withoutIranCode,
                'icon' => 'shield-alert',
                'frame' => 'border-zinc-200 dark:border-zinc-700 hover:border-rose-400',
                'icon_bg' => 'bg-rose-100 dark:bg-rose-900/30',
                'icon_text' => 'text-rose-700 dark:text-rose-400',
            ],
            [
                'key' => 'without_fetcher',
                'label' => __('app.sales_items_with_site_code_without_fetcher'),
                'value' => $this->applySiteListFilter(clone $baseQuery, 'without_fetcher')->count(),
                'icon' => 'list',
                'frame' => 'border-zinc-200 dark:border-zinc-700 hover:border-sky-400',
                'icon_bg' => 'bg-sky-100 dark:bg-sky-900/30',
                'icon_text' => 'text-sky-700 dark:text-sky-400',
            ],
            [
                'key' => 'exceptions',
                'label' => __('app.sales_items_site_exclusions'),
                'value' => $exceptions,
                'icon' => 'ban',
                'frame' => 'border-zinc-200 dark:border-zinc-700 hover:border-amber-400',
                'icon_bg' => 'bg-amber-100 dark:bg-amber-900/30',
                'icon_text' => 'text-amber-700 dark:text-amber-400',
            ],
        ]);
    }

    #[Computed]
    public function pageFetchers(): Collection
    {
        $this->authorize('sales_item_fetchers');
        return ItemPriceFetcher::whereIn('item_id', $this->items->getCollection()->modelKeys())
            ->get()
            ->groupBy(fn (ItemPriceFetcher $fetcher) => (int) $fetcher->item_id);
    }

    #[Computed]
    public function items()
    {
        $query = $this->itemsBaseQuery()
            ->when($this->search !== '', function (Builder $query): void {
                $query->where(function (Builder $inner): void {
                    $inner->where('Code', 'like', '%'.$this->search.'%')
                        ->orWhere('Title', 'like', '%'.$this->search.'%')
                        ->orWhere('IranCode', 'like', '%'.$this->search.'%');
                });
            });

        $this->applySiteListFilter($query, $this->siteCodeFilter);

        $items = $query
            ->tap(fn (Builder $query) => $this->sortBy ? $query->orderBy($this->sortBy, $this->sortDirection) : $query)
            ->paginate(150);

        ItemVat::prefetchLastReceiptLines(
            $items->getCollection()->pluck('ItemID')->map(fn ($id): int => (int) $id)->all()
        );

        return $items;
    }
};
?>

<x-slot name="title">
    {{ __('app.items') }}
</x-slot>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.items') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('app.sales_items_description') }}</flux:subheading>
            </div>
            @if ($viewMode === 'list')
                <flux:button variant="ghost" icon="arrow-right" wire:click="backToStats">
                    {{ __('app.back_to_item_stats') }}
                </flux:button>
            @endif
        </div>
        <flux:separator variant="subtle" />
    </div>

    <livewire:panels.sale.item-price.edit-site />
    <livewire:panels.sale.item-price.fetchers />
    <livewire:panels.sale.item.upload-image />

    @if ($viewMode === 'stats')
        <flux:card class="mb-6">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                <flux:select
                    wire:model.live="groupingFilter"
                    searchable
                    placeholder="{{ __('app.grouping') }}"
                >
                    <flux:select.option value="">{{ __('app.all_groupings') }}</flux:select.option>
                    @foreach ($this->groupings as $grouping)
                        <flux:select.option value="{{ $grouping['GroupingID'] }}">
                            {{ $grouping['Title'] }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select
                    wire:model.live="stockFilter"
                    searchable
                    placeholder="{{ __('app.warehouse_stock_filter') }}"
                >
                    <flux:select.option value="in_stock">{{ __('app.warehouse_stock_in_stock') }}</flux:select.option>
                    <flux:select.option value="">{{ __('app.warehouse_stock_all') }}</flux:select.option>
                </flux:select>
            </div>
        </flux:card>

        <div class="mb-6 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-5">
            @foreach ($this->stats as $stat)
                <button
                    type="button"
                    wire:click="filterByStat('{{ $stat['key'] }}')"
                    class="relative w-full cursor-pointer rounded-xl border bg-white p-4 text-start shadow-sm transition-colors dark:bg-zinc-800 {{ $stat['frame'] }}"
                >
                    <flux:subheading size="sm" class="uppercase tracking-wider">{{ $stat['label'] }}</flux:subheading>
                    <div class="mt-2 flex items-end justify-between">
                        <flux:heading size="xl" class="leading-none tabular-nums">{{ number_format($stat['value']) }}</flux:heading>
                        <div class="rounded-lg p-2 {{ $stat['icon_bg'] }}">
                            <flux:icon icon="{{ $stat['icon'] }}" variant="micro" class="{{ $stat['icon_text'] }}" />
                        </div>
                    </div>
                </button>
            @endforeach
        </div>
    @else
        @can('sales_item_site_edit')
            @if (count($selectedItemIds) > 0)
                <div class="sticky top-2 z-20 mb-4 rounded-xl border {{ $siteCodeFilter === 'exceptions' ? 'border-emerald-200 bg-emerald-50/95 dark:border-emerald-800 dark:bg-emerald-950/90' : 'border-amber-200 bg-amber-50/95 dark:border-amber-800 dark:bg-amber-950/90' }} p-3 shadow-sm backdrop-blur">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <flux:text class="font-medium">
                            {{ __('app.selected_items_count', ['count' => count($selectedItemIds)]) }}
                        </flux:text>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:button variant="ghost" wire:click="clearSelection">
                                {{ __('app.clear_selection') }}
                            </flux:button>
                            @if ($siteCodeFilter === 'exceptions')
                                <flux:button variant="primary" color="emerald" icon="rotate-ccw" wire:click="restoreSelectedFromSiteExclusions" wire:confirm="{{ __('app.are_you_sure') }}">
                                    {{ __('app.restore_selected_from_site_exclusions') }}
                                </flux:button>
                            @else
                                <flux:button variant="primary" color="amber" icon="ban" wire:click="addSelectedToSiteExclusions" wire:confirm="{{ __('app.are_you_sure') }}">
                                    {{ __('app.add_to_site_exceptions') }}
                                </flux:button>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        @endcan

        <div class="mb-4">
            <flux:heading size="lg">{{ $this->listTitle() }}</flux:heading>
            @if ($fetcherPage)
                <flux:select wire:model.live="siteCodeFilter" label="{{ __('app.sales_items_display_filter') }}">
                    <flux:select.option value="without_fetcher">{{ __('app.sales_items_without_fetcher_option') }}</flux:select.option>
                    <flux:select.option value="with_site_code">{{ __('app.sales_items_with_site_code') }}</flux:select.option>
                </flux:select>
            @endif
        </div>

        <flux:card class="mb-6">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <flux:input
                    wire:model.live.debounce.400ms="search"
                    icon="search"
                    placeholder="{{ __('app.search_placeholder') }}"
                />
                <flux:select
                    wire:model.live="groupingFilter"
                    searchable
                    placeholder="{{ __('app.grouping') }}"
                >
                    <flux:select.option value="">{{ __('app.all_groupings') }}</flux:select.option>
                    @foreach ($this->groupings as $grouping)
                        <flux:select.option value="{{ $grouping['GroupingID'] }}">
                            {{ $grouping['Title'] }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select
                    wire:model.live="stockFilter"
                    searchable
                    placeholder="{{ __('app.warehouse_stock_filter') }}"
                >
                    <flux:select.option value="in_stock">{{ __('app.warehouse_stock_in_stock') }}</flux:select.option>
                    <flux:select.option value="">{{ __('app.warehouse_stock_all') }}</flux:select.option>
                </flux:select>
            </div>
        </flux:card>

        <flux:table :paginate="$this->items">
            <flux:table.columns>
                @can('sales_item_site_edit')
                    <flux:table.column class="w-10">
                        <flux:checkbox
                            size="sm"
                            wire:change="togglePageSelection"
                            :checked="$this->items->count() > 0 && collect($this->items->items())->every(fn ($item) => in_array((int) $item->ItemID, array_map('intval', $selectedItemIds), true))"
                        />
                    </flux:table.column>
                @endcan
                <flux:table.column>{{ __('app.image') }}</flux:table.column>
                <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'Code'" :direction="$sortDirection" wire:click="sort('Code')">{{ __('app.code') }}</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'Title'" :direction="$sortDirection" wire:click="sort('Title')">{{ __('app.title') }}</flux:table.column>
                @if ($fetcherPage) @can('sales_item_fetchers') <flux:table.column>{{ __('app.sales_item_fetchers_status') }}</flux:table.column> @endcan @endif
                <flux:table.column>{{ __('app.irancode') }}</flux:table.column>
                <flux:table.column>{{ __('app.grouping') }}</flux:table.column>
                @can('sales_item_stock_summary')
                    <flux:table.column>{{ __('app.stock') }}</flux:table.column>
                @endcan
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->items as $item)
                    <flux:table.row :key="$item->ItemID">
                        @can('sales_item_site_edit')
                            <flux:table.cell>
                                <flux:checkbox
                                    size="sm"
                                    :checked="in_array((int) $item->ItemID, array_map('intval', $selectedItemIds), true)"
                                    wire:change="toggleItem({{ (int) $item->ItemID }})"
                                />
                            </flux:table.cell>
                        @endcan
                        <flux:table.cell>
                            @if($item->image)
                                <img src="data:image/jpeg;base64,{{ base64_encode($item->image->Thumbnail) }}" class="w-10 h-10 rounded shadow-sm" alt="">
                            @else
                                <div class="w-10 h-10 bg-zinc-100 dark:bg-zinc-800 rounded flex items-center justify-center">
                                    <flux:icon name="image" class="text-zinc-400" />
                                </div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="w-1 whitespace-nowrap">
                            <div class="flex items-center gap-1">
                                @can('sales_invoice_create')
                                    <flux:tooltip content="{{ __('app.send_to_temporary_invoice') }}">
                                        <flux:button size="xs" variant="primary" color="teal" icon="file-text" icon:variant="outline" wire:click="sendToTemporaryInvoice({{ $item->ItemID }})" />
                                    </flux:tooltip>
                                @endcan
                                @can('sales_item_view')
                                    <flux:tooltip content="{{ __('app.view') }}">
                                        <flux:button size="xs" variant="primary" color="sky" icon="eye" icon:variant="outline" href="{{ route('panels.sale.item.view', $item->ItemID) }}" wire:navigate />
                                    </flux:tooltip>
                                @endcan
                                @can('sales_item_image')
                                    <flux:tooltip content="{{ __('app.warehouse_item_upload_image') }}">
                                        <flux:button size="xs" variant="primary" color="violet" icon="image" icon:variant="outline" wire:click="$dispatch('panels.sale.item.upload-image.assign-data', { id: '{{ $item->ItemID }}' })" />
                                    </flux:tooltip>
                                @endcan
                                @can('sales_item_site_edit')
                                    <flux:tooltip content="{{ __('app.website_edit') }}">
                                        <flux:button size="xs" variant="primary" color="fuchsia" icon="globe" icon:variant="outline" wire:click="$dispatch('panels.sale.item-price.edit-site.assign-data', { id: '{{ $item->ItemID }}' })" />
                                    </flux:tooltip>
                                @endcan
                                @can('sales_item_fetchers')
                                    <x-ui.action-fetchers tooltip="{{ __('app.fetchers') }}" wire:click="$dispatch('panels.sale.item-price.fetchers.assign-data', { id: '{{ $item->ItemID }}' })" />
                                @endcan
                                @if ($siteCodeFilter === 'exceptions')
                                    @can('sales_item_site_edit')
                                        <flux:tooltip content="{{ __('app.restore_to_site_calculations') }}">
                                            <flux:button size="xs" variant="primary" color="emerald" icon="rotate-ccw" icon:variant="outline" wire:click="restoreSiteExclusion({{ $item->ItemID }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                        </flux:tooltip>
                                    @endcan
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $item->Code }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('panels.sale.item.view', $item->ItemID) }}" wire:navigate class="font-medium text-sky-600 hover:underline dark:text-sky-400">
                                    {{ $item->Title }}
                                </a>
                                <x-item.vat-badge :item="$item" />
                            </div>
                        </flux:table.cell>
                        @if ($fetcherPage)
                            @can('sales_item_fetchers')
                                <flux:table.cell>
                                    @forelse ($this->pageFetchers->get((int) $item->ItemID, []) as $assignment)
                                        <div wire:key="item-page-fetcher-{{ $assignment->id }}-{{ $assignment->updated_at?->timestamp }}">{{ $assignment->fetcher }} · {{ $assignment->base_domain ?: '—' }} · {{ $assignment->crmPriceRial() !== null ? number_format($assignment->crmPriceRial()).' '.__('app.rial') : '—' }} · {{ $assignment->last_test['status'] ?? __('app.fetcher_not_tested') }}</div>
                                        <x-sale.fetcher.status :fetcher="$assignment" />
                                    @empty
                                        {{ __('app.sales_item_without_fetcher') }}
                                    @endforelse
                                </flux:table.cell>
                            @endcan
                        @endif
                        <flux:table.cell>
                            @if ($item->hasSiteCode())
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="break-all font-medium">{{ trim((string) $item->IranCode) }}</span>
                                    <flux:badge color="emerald" size="sm">{{ __('app.warehouse_item_site_code_badge_set') }}</flux:badge>
                                </div>
                            @else
                                <flux:badge color="rose" size="sm">{{ __('app.warehouse_item_site_code_badge_missing') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $item->grouping->Title ?? '-' }}</flux:table.cell>
                        @can('sales_item_stock_summary')
                            <flux:table.cell class="tabular-nums">{{ number_format((float) ($item->stock_quantity ?? 0)) }}</flux:table.cell>
                        @endcan
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="9" class="text-center text-zinc-500">{{ __('app.no_results') }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif
</div>
