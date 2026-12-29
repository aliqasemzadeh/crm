<?php

use App\Models\Sepidar\INV\Item;
use App\Support\ItemVat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.accounting')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $siteCodeFilter = '';

    public string $sortBy = 'CreationDate';

    public string $sortDirection = 'desc';

    public function mount(): void
    {
        $this->authorize('accounting_item_index');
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

    public function filterByStat(string $key): void
    {
        $this->siteCodeFilter = $key === 'without_irancode' ? 'without' : '';
        $this->resetPage();
        unset($this->items);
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
            });
    }

    #[Computed]
    public function stats(): Collection
    {
        $baseQuery = $this->itemsBaseQuery(false);

        return collect([
            [
                'key' => 'all',
                'label' => __('app.all_items'),
                'value' => (clone $baseQuery)->count(),
                'icon' => 'boxes',
                'frame' => 'border-zinc-200 dark:border-zinc-700 hover:border-zinc-400 dark:hover:border-zinc-500',
                'selected' => 'ring-2 ring-zinc-500 ring-offset-2 ring-offset-white dark:ring-offset-zinc-800',
                'icon_bg' => 'bg-zinc-100 dark:bg-zinc-900/30',
                'icon_text' => 'text-zinc-600 dark:text-zinc-400',
            ],
            [
                'key' => 'without_irancode',
                'label' => __('app.without_irancode'),
                'value' => (clone $baseQuery)->notSiteExcluded()->withoutSiteCode()->count(),
                'icon' => 'shield-alert',
                'frame' => 'border-zinc-200 dark:border-zinc-700 hover:border-rose-400',
                'selected' => 'ring-2 ring-rose-500 ring-offset-2 ring-offset-white dark:ring-offset-zinc-800',
                'icon_bg' => 'bg-rose-100 dark:bg-rose-900/30',
                'icon_text' => 'text-rose-700 dark:text-rose-400',
            ],
        ]);
    }

    #[Computed]
    public function items()
    {
        $items = $this->itemsBaseQuery()
            ->when($this->search !== '', function (Builder $query): void {
                $query->where(function (Builder $inner): void {
                    $inner->where('Code', 'like', '%'.$this->search.'%')
                        ->orWhere('Title', 'like', '%'.$this->search.'%')
                        ->orWhere('IranCode', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->siteCodeFilter === 'without', fn (Builder $query) => $query->notSiteExcluded()->withoutSiteCode())
            ->tap(fn (Builder $query) => $this->sortBy ? $query->orderBy($this->sortBy, $this->sortDirection) : $query)
            ->paginate(50);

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
                <flux:subheading size="lg" class="mb-6">{{ __('app.accounting_items_description') }}</flux:subheading>
            </div>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 md:grid-cols-2">
        @foreach ($this->stats as $stat)
            <button
                type="button"
                wire:click="filterByStat('{{ $stat['key'] }}')"
                class="relative w-full cursor-pointer rounded-xl border bg-white p-4 text-start shadow-sm transition-colors dark:bg-zinc-800 {{ $stat['frame'] }} {{ ($stat['key'] === 'without_irancode' && $siteCodeFilter === 'without') || ($stat['key'] === 'all' && $siteCodeFilter === '') ? $stat['selected'] : '' }}"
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

    <flux:card class="mb-6">
        <flux:input
            wire:model.live.debounce.400ms="search"
            icon="search"
            placeholder="{{ __('app.item_search_placeholder') }}"
        />
    </flux:card>

    <flux:table :paginate="$this->items">
        <flux:table.columns>
            <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
            <flux:table.column>{{ __('app.image') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'Code'" :direction="$sortDirection" wire:click="sort('Code')">{{ __('app.code') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'Title'" :direction="$sortDirection" wire:click="sort('Title')">{{ __('app.title') }}</flux:table.column>
            <flux:table.column>{{ __('app.irancode') }}</flux:table.column>
            <flux:table.column>{{ __('app.grouping') }}</flux:table.column>
            <flux:table.column>{{ __('app.stock') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'CreationDate'" :direction="$sortDirection" wire:click="sort('CreationDate')">{{ __('app.created_at') }}</flux:table.column>
            <flux:table.column>{{ __('app.creator') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->items as $item)
                <flux:table.row :key="$item->ItemID">
                    <flux:table.cell class="w-1 whitespace-nowrap">
                        <div class="flex items-center gap-2">
                            @can('accounting_profit_index')
                                <flux:tooltip content="{{ __('app.item_usdt_info') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="emerald"
                                        icon="banknote"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.accounting.item.usdt-price.assign-data', { id: {{ $item->ItemID }} })"
                                    />
                                </flux:tooltip>
                            @endcan
                            <flux:tooltip content="{{ __('app.item_details') }}">
                                <flux:button size="xs" variant="primary" color="sky" icon="eye" icon:variant="outline" href="{{ route('panels.accounting.item.show', $item->ItemID) }}" wire:navigate />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.invoices') }}">
                                <flux:button size="xs" variant="primary" color="sky" icon="file-text" icon:variant="outline" wire:click="$dispatch('panels.accounting.grouping.item.invoice.assign-data', { id: '{{ $item->ItemID }}' })" />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.receipts') }}">
                                <flux:button size="xs" variant="primary" color="green" icon="clipboard-list" icon:variant="outline" wire:click="$dispatch('panels.accounting.grouping.item.receipt.assign-data', { id: '{{ $item->ItemID }}' })" />
                            </flux:tooltip>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>
                        @if ($item->image)
                            <img src="data:image/jpeg;base64,{{ base64_encode($item->image->Thumbnail) }}" class="h-10 w-10 rounded shadow-sm" alt="">
                        @else
                            <div class="flex h-10 w-10 items-center justify-center rounded bg-zinc-100 dark:bg-zinc-800">
                                <flux:icon name="image" class="text-zinc-400" />
                            </div>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell class="whitespace-nowrap">{{ $item->Code }}</flux:table.cell>

                    <flux:table.cell>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('panels.accounting.item.show', $item->ItemID) }}" wire:navigate class="font-medium text-sky-600 hover:underline dark:text-sky-400">
                                {{ $item->Title }}
                            </a>
                            <x-item.vat-badge :item="$item" />
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>
                        @if ($item->hasSiteCode())
                            <span class="break-all font-medium">{{ trim((string) $item->IranCode) }}</span>
                        @else
                            <flux:badge color="rose" size="sm">{{ __('app.warehouse_item_site_code_badge_missing') }}</flux:badge>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>{{ $item->grouping->Title ?? '-' }}</flux:table.cell>

                    <flux:table.cell class="tabular-nums">{{ number_format((float) ($item->stock_quantity ?? 0)) }}</flux:table.cell>

                    <flux:table.cell class="whitespace-nowrap">
                        {{ $item->CreationDate ? Jalalian::fromDateTime($item->CreationDate)->format('Y/m/d') : '—' }}
                    </flux:table.cell>

                    <flux:table.cell>{{ $item->creator->Name ?? $item->creator->UserName ?? '-' }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="9" class="text-center text-zinc-500">{{ __('app.no_results') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <livewire:panels.accounting.item.usdt-price />
    <livewire:panels.accounting.invoice.view />
</div>
