<?php

use App\Models\Sepidar\GNR\Grouping;
use App\Models\Sepidar\INV\Item;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

new #[Layout('layouts.panels.sale')] class extends Component
{
    public $groupingId;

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

        $this->js(
            'history.pushState({}, "", '.json_encode(
                route('panels.sale.item-price.index', ['groupingId' => $groupingId])
            ).')'
        );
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
        return Cache::remember(
            'sale_item_price_has_direct_items_v1_'.(int) $this->groupingId,
            now()->addHours(6),
            fn () => Item::query()->where('CodingGroupRef', $this->groupingId)->exists()
        );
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
     * @return array{items_count: int, in_stock_count: int}
     */
    #[Computed]
    public function groupStats(): array
    {
        $groupingId = (int) $this->groupingId;
        $fiscalYearRef = (string) config('sepidar.FiscalYearRef');

        return Cache::remember(
            'sale_item_price_group_stats_v1_'.$groupingId.'_'.$fiscalYearRef,
            now()->addMinutes(10),
            function () use ($fiscalYearRef) {
                $groupingIds = $this->hasDirectItems
                    ? [(int) $this->groupingId]
                    : ($this->currentGrouping?->getAllChildrenIds() ?? [(int) $this->groupingId]);

                $baseQuery = Item::query()->whereIn('CodingGroupRef', $groupingIds);

                return [
                    'items_count' => (clone $baseQuery)->count(),
                    'in_stock_count' => (clone $baseQuery)->whereInStock($fiscalYearRef)->count(),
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

    @if ($this->isDedicatedGroupPage)
        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 dark:border-sky-800 dark:bg-sky-950/40">
                <flux:subheading size="sm">{{ __('app.item_price_group_items_count') }}</flux:subheading>
                <flux:heading size="xl" class="mt-2 tabular-nums">{{ number_format($this->groupStats['items_count']) }}</flux:heading>
            </div>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-800 dark:bg-emerald-950/40">
                <flux:subheading size="sm">{{ __('app.item_price_group_in_stock_count') }}</flux:subheading>
                <flux:heading size="xl" class="mt-2 tabular-nums">{{ number_format($this->groupStats['in_stock_count']) }}</flux:heading>
            </div>
        </div>
    @endif

    <div class="mt-4" wire:key="sale-item-price-content-{{ $groupingId }}">
        @if($this->hasDirectItems)
            <livewire:panels.sale.item-price.items
                :grouping-id="$groupingId"
                :selected-item-ids="$selectedItemIds"
                :show-group-tools="$this->isDedicatedGroupPage"
                :key="'sale-items-'.$groupingId.'-'.($this->isDedicatedGroupPage ? 'tools' : 'plain')"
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
                                        :key="'sale-items-'.$sub_grouping['GroupingID']"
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
