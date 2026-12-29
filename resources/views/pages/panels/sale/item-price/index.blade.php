<?php

use App\Models\Sepidar\GNR\Grouping;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\INV\ItemSiteExclusion;
use App\Services\Sale\SaleItemPriceStockSnapshot;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

new #[Layout('layouts.panels.sale')] class extends Component
{
    public $groupingId;

    public string $stockFilter = 'in_stock';

    public string $listFilter = '';

    /** @var array<int, int> */
    public array $selectedItemIds = [];

    public function mount($groupingId = 0): void
    {
        $this->authorize('sales_item_price_index');

        if (empty($groupingId)) {
            $this->groupingId = Grouping::query()
                ->whereNull('ParentGroupRef')
                ->where('EntityType', 'SG.Inventory.ItemManagement.Common.ItemCodingGroup')
                ->value('GroupingID') ?? Grouping::query()->value('GroupingID');

            return;
        }

        $grouping = Grouping::query()
            ->where('GroupingID', $groupingId)
            ->first(['GroupingID', 'Title', 'ParentGroupRef']);

        abort_unless($grouping, 404);

        $this->groupingId = (int) $grouping->GroupingID;
    }

    public function selectGrouping(int $groupingId): void
    {
        $this->groupingId = $groupingId;
        $this->stockFilter = 'in_stock';
        $this->listFilter = '';

        $this->js(
            'history.pushState({}, "", '.json_encode(
                route('panels.sale.item-price.index', ['groupingId' => $groupingId])
            ).')'
        );
    }

    public function filterByStat(string $key): void
    {
        if ($key === 'out_of_stock') {
            $this->stockFilter = 'out_of_stock';
            $this->listFilter = '';

            return;
        }

        $this->stockFilter = 'in_stock';
        $this->listFilter = in_array($key, ['without_fetcher', 'exceptions', 'without_site'], true) ? $key : '';
    }

    public function refreshStock(SaleItemPriceStockSnapshot $snapshot): void
    {
        try {
            $changed = $snapshot->refresh();
        } catch (\Throwable) {
            Flux::toast(__('app.item_price_stock_refresh_failed'), variant: 'danger');

            return;
        }

        unset($this->groupStats);
        $this->dispatch('panels.sale.item-price.items.refresh');

        Flux::toast($changed ? __('app.item_price_stock_refreshed') : __('app.item_price_stock_unchanged'));
    }

    #[On('panels.sale.item-price.selection.toggle')]
    public function toggleSelection(int $itemId, bool $checked): void
    {
        $itemId = (int) $itemId;

        if ($checked) {
            if (! in_array($itemId, $this->selectedItemIds, true)) {
                $this->selectedItemIds[] = $itemId;
            }

            return;
        }

        $this->selectedItemIds = array_values(array_filter(
            $this->selectedItemIds,
            fn ($id) => (int) $id !== $itemId
        ));
    }

    public function clearSelection(): void
    {
        $this->selectedItemIds = [];
    }

    public function goCreateCluster()
    {
        $this->authorize('sales_item_cluster_create');

        if ($this->selectedItemIds === []) {
            return null;
        }

        session([
            'sale.item_cluster.pending_item_refs' => array_values(array_unique(array_map(
                'intval',
                $this->selectedItemIds
            ))),
        ]);

        return $this->redirect(route('panels.sale.item-cluster.create'), navigate: true);
    }

    #[Computed]
    public function groupings()
    {
        return Cache::remember(
            'sale_item_price_root_groupings_v1',
            now()->addHours(6),
            fn () => Grouping::query()
                ->whereNull('ParentGroupRef')
                ->where('EntityType', 'SG.Inventory.ItemManagement.Common.ItemCodingGroup')
                ->get(['GroupingID', 'Title'])
                ->map(fn (Grouping $grouping) => [
                    'GroupingID' => $grouping->GroupingID,
                    'Title' => $grouping->Title,
                ])
                ->all()
        );
    }

    #[Computed]
    public function currentGrouping(): ?Grouping
    {
        if (! $this->groupingId) {
            return null;
        }

        return Grouping::query()
            ->where('GroupingID', $this->groupingId)
            ->first(['GroupingID', 'Title', 'ParentGroupRef']);
    }

    #[Computed]
    public function parentGrouping(): ?Grouping
    {
        $parentId = $this->currentGrouping?->ParentGroupRef;

        if (! $parentId) {
            return null;
        }

        return Grouping::query()
            ->where('GroupingID', $parentId)
            ->first(['GroupingID', 'Title', 'ParentGroupRef']);
    }

    #[Computed]
    public function rootGrouping(): ?Grouping
    {
        return $this->currentGrouping?->rootAncestor();
    }

    #[Computed]
    public function isDedicatedGroupPage(): bool
    {
        return filled($this->currentGrouping?->ParentGroupRef);
    }

    #[Computed]
    public function hasDirectItems(): bool
    {
        return Item::query()->where('CodingGroupRef', $this->groupingId)->exists();
    }

    /**
     * @return list<array{GroupingID: int, Title: string, ParentGroupRef: int|null}>
     */
    #[Computed]
    public function accordionEntries(): array
    {
        $groupingId = (int) $this->groupingId;

        return Cache::remember(
            'sale_item_price_accordion_entries_v1_'.$groupingId,
            now()->addHours(6),
            function () use ($groupingId) {
                $children = $this->childGroupings($groupingId);
                $childIds = array_column($children, 'GroupingID');

                $grandchildrenByParent = $childIds === []
                    ? collect()
                    : Grouping::query()
                        ->whereIn('ParentGroupRef', $childIds)
                        ->get(['GroupingID', 'Title', 'ParentGroupRef'])
                        ->groupBy('ParentGroupRef');

                $entries = [];

                foreach ($children as $child) {
                    $grandchildren = $grandchildrenByParent->get($child['GroupingID'], collect());

                    if ($grandchildren->isNotEmpty()) {
                        foreach ($grandchildren as $grandchild) {
                            $entries[] = [
                                'GroupingID' => (int) $grandchild->GroupingID,
                                'Title' => $grandchild->Title,
                                'ParentGroupRef' => $grandchild->ParentGroupRef,
                            ];
                        }

                        continue;
                    }

                    $entries[] = $child;
                }

                return $entries;
            }
        );
    }

    /**
     * @return list<array{key: string, label: string, value: int, icon: string, frame: string, icon_bg: string, icon_text: string}>
     */
    #[Computed]
    public function groupStats(): array
    {
        $snapshot = app(SaleItemPriceStockSnapshot::class);
        $groupingId = (int) $this->groupingId;
        $version = $snapshot->cacheVersion();

        return $snapshot->remember(
            'sale_item_price_group_stats_v2_'.$groupingId.'_'.$version,
            now()->addMinutes(10),
            function () use ($snapshot) {
                $groupingIds = $this->hasDirectItems
                    ? [(int) $this->groupingId]
                    : ($this->currentGrouping?->getAllChildrenIds() ?? [(int) $this->groupingId]);

                $quantities = $snapshot->quantities();
                $excluded = array_flip(ItemSiteExclusion::cachedItemRefs());
                $fetchers = array_flip($snapshot->fetcherItemIds());
                $items = Item::query()
                    ->whereIn('CodingGroupRef', $groupingIds)
                    ->get(['ItemID', 'IranCode']);

                $inStock = 0;
                $outOfStock = 0;
                $withoutFetcher = 0;
                $exceptions = 0;
                $withoutSite = 0;

                foreach ($items as $item) {
                    $itemId = (int) $item->ItemID;
                    $isInStock = ((float) ($quantities[$itemId] ?? 0)) > 0;
                    $hasSiteCode = filled(trim((string) ($item->IranCode ?? '')));
                    $isExcluded = isset($excluded[$itemId]);

                    if ($isInStock) {
                        $inStock++;
                    } else {
                        $outOfStock++;
                    }

                    if (! $isInStock) {
                        continue;
                    }

                    if ($isExcluded) {
                        $exceptions++;

                        continue;
                    }

                    if (! $hasSiteCode) {
                        $withoutSite++;

                        continue;
                    }

                    if (! isset($fetchers[$itemId])) {
                        $withoutFetcher++;
                    }
                }

                return [
                    [
                        'key' => 'in_stock',
                        'label' => __('app.item_price_group_in_stock_count'),
                        'value' => $inStock,
                        'icon' => 'boxes',
                        'frame' => 'border-emerald-200 dark:border-emerald-800 hover:border-emerald-400',
                        'icon_bg' => 'bg-emerald-100 dark:bg-emerald-900/30',
                        'icon_text' => 'text-emerald-700 dark:text-emerald-400',
                    ],
                    [
                        'key' => 'out_of_stock',
                        'label' => __('app.item_price_group_out_of_stock_count'),
                        'value' => $outOfStock,
                        'icon' => 'package-x',
                        'frame' => 'border-zinc-200 dark:border-zinc-700 hover:border-zinc-400',
                        'icon_bg' => 'bg-zinc-100 dark:bg-zinc-900/30',
                        'icon_text' => 'text-zinc-600 dark:text-zinc-400',
                    ],
                    [
                        'key' => 'without_fetcher',
                        'label' => __('app.sales_items_with_site_code_without_fetcher'),
                        'value' => $withoutFetcher,
                        'icon' => 'arrow-down-tray',
                        'frame' => 'border-sky-200 dark:border-sky-800 hover:border-sky-400',
                        'icon_bg' => 'bg-sky-100 dark:bg-sky-900/30',
                        'icon_text' => 'text-sky-700 dark:text-sky-400',
                    ],
                    [
                        'key' => 'exceptions',
                        'label' => __('app.sales_items_site_exclusions'),
                        'value' => $exceptions,
                        'icon' => 'ban',
                        'frame' => 'border-amber-200 dark:border-amber-800 hover:border-amber-400',
                        'icon_bg' => 'bg-amber-100 dark:bg-amber-900/30',
                        'icon_text' => 'text-amber-700 dark:text-amber-400',
                    ],
                    [
                        'key' => 'without_site',
                        'label' => __('app.sales_items_without_site_code_excepted'),
                        'value' => $withoutSite,
                        'icon' => 'shield-alert',
                        'frame' => 'border-rose-200 dark:border-rose-800 hover:border-rose-400',
                        'icon_bg' => 'bg-rose-100 dark:bg-rose-900/30',
                        'icon_text' => 'text-rose-700 dark:text-rose-400',
                    ],
                ];
            }
        );
    }

    /**
     * @return list<array{GroupingID: int, Title: string, ParentGroupRef: int|null}>
     */
    private function childGroupings(int $groupingId): array
    {
        return Cache::remember(
            "sale_item_price_groupings_parent_v1_{$groupingId}",
            now()->addHours(6),
            fn () => Grouping::query()
                ->where('ParentGroupRef', $groupingId)
                ->get(['GroupingID', 'Title', 'ParentGroupRef'])
                ->map(fn (Grouping $grouping) => [
                    'GroupingID' => (int) $grouping->GroupingID,
                    'Title' => $grouping->Title,
                    'ParentGroupRef' => $grouping->ParentGroupRef,
                ])
                ->all()
        );
    }
};
?>

<x-slot name="title">
    {{ $this->isDedicatedGroupPage && $this->currentGrouping ? $this->currentGrouping->Title.' - '.__('app.price_notes') : __('app.price_notes') }}
</x-slot>

<div>
    <div class="relative mb-6 w-full">
        <div>
            <flux:heading size="xl" level="1">
                {{ $this->isDedicatedGroupPage && $this->currentGrouping ? $this->currentGrouping->Title : __('app.price_notes') }}
            </flux:heading>
            <flux:subheading size="lg" class="mb-6">{{ __('app.sales_item_price_description') }}</flux:subheading>
            @if ($this->isDedicatedGroupPage && $this->currentGrouping)
                <flux:breadcrumbs class="mb-4">
                    <flux:breadcrumbs.item href="{{ route('panels.sale.item-price.index') }}" wire:navigate>
                        {{ __('app.price_notes') }}
                    </flux:breadcrumbs.item>
                    @if ($this->rootGrouping && (int) $this->rootGrouping->GroupingID !== (int) $this->currentGrouping->GroupingID)
                        <flux:breadcrumbs.item
                            href="{{ route('panels.sale.item-price.index', ['groupingId' => $this->rootGrouping->GroupingID]) }}"
                            wire:navigate
                        >
                            {{ $this->rootGrouping->Title }}
                        </flux:breadcrumbs.item>
                    @endif
                    @if ($this->parentGrouping && (int) $this->parentGrouping->GroupingID !== (int) ($this->rootGrouping?->GroupingID))
                        <flux:breadcrumbs.item
                            href="{{ route('panels.sale.item-price.index', ['groupingId' => $this->parentGrouping->GroupingID]) }}"
                            wire:navigate
                        >
                            {{ $this->parentGrouping->Title }}
                        </flux:breadcrumbs.item>
                    @endif
                    <flux:breadcrumbs.item>{{ $this->currentGrouping->Title }}</flux:breadcrumbs.item>
                </flux:breadcrumbs>
            @endif
        </div>
        <flux:separator variant="subtle" />
    </div>

    @can('sales_item_cluster_create')
        @if (count($selectedItemIds) > 0)
            <div class="sticky top-2 z-20 mb-4 rounded-xl border border-teal-200 bg-teal-50/95 p-3 shadow-sm dark:border-teal-800 dark:bg-teal-950/90 backdrop-blur">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:text class="font-medium">
                        {{ __('app.selected_items_count', ['count' => count($selectedItemIds)]) }}
                    </flux:text>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button variant="ghost" wire:click="clearSelection">
                            {{ __('app.clear_selection') }}
                        </flux:button>
                        <flux:button variant="primary" color="teal" icon="layers" wire:click="goCreateCluster">
                            {{ __('app.add_to_cluster') }}
                        </flux:button>
                    </div>
                </div>
            </div>
        @endif
    @endcan

    <livewire:panels.sale.item-price.fetchers />
    <livewire:panels.sale.item-price.edit-site />
    <livewire:panels.sale.item.upload-image />

    <div wire:key="sale-item-price-groupings-{{ $groupingId }}" class="flex overflow-x-auto md:grid md:grid-cols-6 gap-4 pb-2 scrollbar-hide">
        @foreach($this->groupings as $groupingItem)
            <flux:button
                variant="primary"
                :color="(int) $groupingItem['GroupingID'] === (int) ($this->rootGrouping?->GroupingID ?? $groupingId) ? 'green' : ''"
                class="w-full shrink-0 md:shrink"
                href="{{ route('panels.sale.item-price.index', ['groupingId' => $groupingItem['GroupingID']]) }}"
                wire:click.prevent="selectGrouping({{ $groupingItem['GroupingID'] }})"
            >
                {{ $groupingItem['Title'] }}
            </flux:button>
        @endforeach
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <div class="grid flex-1 grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-5">
            @foreach ($this->groupStats as $stat)
                @php
                    $isActive = ($stat['key'] === 'out_of_stock' && $stockFilter === 'out_of_stock' && $listFilter === '')
                        || ($stat['key'] === 'in_stock' && $stockFilter === 'in_stock' && $listFilter === '')
                        || ($stat['key'] === $listFilter);
                @endphp
                <button
                    type="button"
                    wire:click="filterByStat('{{ $stat['key'] }}')"
                    class="relative w-full cursor-pointer rounded-xl border bg-white p-4 text-start shadow-sm transition-colors dark:bg-zinc-800 {{ $stat['frame'] }} {{ $isActive ? 'ring-2 ring-emerald-400' : '' }}"
                >
                    <flux:subheading size="sm">{{ $stat['label'] }}</flux:subheading>
                    <div class="mt-2 flex items-end justify-between">
                        <flux:heading size="xl" class="leading-none tabular-nums">{{ number_format($stat['value']) }}</flux:heading>
                        <div class="rounded-lg p-2 {{ $stat['icon_bg'] }}">
                            <flux:icon icon="{{ $stat['icon'] }}" variant="micro" class="{{ $stat['icon_text'] }}" />
                        </div>
                    </div>
                </button>
            @endforeach
        </div>
        <flux:tooltip content="{{ __('app.item_price_refresh_stock') }}">
            <flux:button variant="primary" color="emerald" icon="refresh-cw" icon:variant="outline" wire:click="refreshStock" />
        </flux:tooltip>
    </div>

    <div class="mt-4" wire:key="sale-item-price-content-{{ $groupingId }}-{{ $stockFilter }}-{{ $listFilter }}">
        @if($this->hasDirectItems)
            <livewire:panels.sale.item-price.items
                :grouping-id="$groupingId"
                :selected-item-ids="$selectedItemIds"
                :show-group-tools="true"
                :stock-filter="$stockFilter"
                :list-filter="$listFilter"
                :key="'sale-items-'.$groupingId.'-'.$stockFilter.'-'.$listFilter"
                lazy
            />
        @else
            <flux:accordion>
                @foreach($this->accordionEntries as $sub_grouping)
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <flux:accordion.item>
                                <flux:accordion.heading>
                                    {{ $sub_grouping['Title'] }}
                                </flux:accordion.heading>
                                <flux:accordion.content>
                                    <livewire:panels.sale.item-price.items
                                        :grouping-id="$sub_grouping['GroupingID']"
                                        :selected-item-ids="$selectedItemIds"
                                        :stock-filter="$stockFilter"
                                        :list-filter="$listFilter"
                                        :key="'sale-items-'.$sub_grouping['GroupingID'].'-'.$stockFilter.'-'.$listFilter"
                                        lazy
                                    />
                                </flux:accordion.content>
                            </flux:accordion.item>
                        </div>
                        <div class="shrink-0 pt-4">
                            <flux:tooltip content="{{ __('app.open_group_in_new_tab') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="sky"
                                    icon="external-link"
                                    icon:variant="outline"
                                    href="{{ route('panels.sale.item-price.index', ['groupingId' => $sub_grouping['GroupingID']]) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                />
                            </flux:tooltip>
                        </div>
                    </div>
                @endforeach
            </flux:accordion>
        @endif
    </div>
</div>
