<?php

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Models\Sepidar\INV\Item;
use App\Services\PriceFetcher\FetcherUpdater;
use App\Support\FetcherPriceCheck;
use App\Support\FetcherReceiptPrice;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.sale')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $fetcherFilter = '';

    #[Url]
    public string $unitFilter = '';

    #[Url]
    public string $issueFilter = 'all';

    #[\Livewire\Attributes\Locked]
    public ?int $editingId = null;

    public string $unit = 'auto';

    public function mount(): void
    {
        $this->authorize('sales_fetcher_error_index');
    }

    public function updatedSearch(): void
    {
        $this->resetIssuePage();
    }

    public function updatedFetcherFilter(): void
    {
        $this->resetIssuePage();
    }

    public function updatedUnitFilter(): void
    {
        $this->resetIssuePage();
    }

    public function updatedIssueFilter(): void
    {
        $this->resetIssuePage();
    }

    #[Computed]
    public function fetchers(): LengthAwarePaginator
    {
        $issues = $this->issueRows();
        $page = $this->getPage();
        $perPage = 25;

        return new LengthAwarePaginator(
            $issues->forPage($page, $perPage)->values(),
            $issues->count(),
            $perPage,
            $page,
            [
                'path' => route('panels.sale.fetcher-error.index'),
                'query' => request()->query(),
            ]
        );
    }

    #[Computed]
    public function itemsById()
    {
        $ids = $this->fetchers->getCollection()->pluck('item_id')->filter()->unique()->values();

        if ($ids->isEmpty() || FetcherReceiptPrice::sepidarUnavailable()) {
            return collect();
        }

        try {
            return Item::query()
                ->whereIn('ItemID', $ids)
                ->get(['ItemID', 'Code', 'Title'])
                ->keyBy(fn (Item $item) => (int) $item->ItemID);
        } catch (\Throwable) {
            return collect();
        }
    }

    public function editUnit(int $id): void
    {
        $this->authorize('sales_fetcher_error_index');

        $row = $this->issueFetcher($id);
        $this->editingId = $row->id;
        $this->unit = $row->output_unit ?: 'auto';
        $this->resetValidation();
        Flux::modal('panels.sale.fetcher-error.unit.modal')->show();
    }

    #[Computed]
    public function editingSource(): ?ItemPriceFetcher
    {
        if (! $this->editingId) {
            return null;
        }

        return ItemPriceFetcher::query()->find($this->editingId);
    }

    #[Computed]
    public function editingSourceCount(): int
    {
        return $this->editingSource?->sameSourceRows()->count() ?? 0;
    }

    public function saveUnit(): void
    {
        $this->authorize('sales_fetcher_error_index');
        abort_unless($this->editingId, 404);

        $this->validate([
            'unit' => 'required|in:auto,rial,toman',
        ]);

        $row = $this->issueFetcher($this->editingId);
        $count = app(FetcherUpdater::class)->applyUnitToSameSource($row, $this->unit);

        $this->editingId = null;
        $this->forgetIssueLists();
        Flux::modal('panels.sale.fetcher-error.unit.modal')->close();
        Flux::toast(__('app.fetcher_unit_saved', ['count' => $count]));
    }

    public function retry(int $id): void
    {
        $this->authorize('sales_fetcher_error_index');

        $row = $this->issueFetcher($id);
        $success = app(FetcherUpdater::class)->update($row);

        $this->forgetIssueLists();
        Flux::toast(
            $success
                ? __('app.saved_successfully', ['name' => __('app.fetcher')])
                : ($row->message === __('app.out_of_stock') ? $row->message : __('app.fetcher_fetch_failed')),
            variant: $success ? 'success' : 'danger'
        );
    }

    public function formatJalali(mixed $date): string
    {
        if (! $date) {
            return '—';
        }

        return Jalalian::fromDateTime($date)->format('Y/m/d H:i');
    }

    public function unitLabel(?string $unit): string
    {
        return match ($unit) {
            'rial' => __('app.fetcher_unit_rial'),
            'toman' => __('app.fetcher_unit_toman'),
            'auto' => __('app.fetcher_output_unit_auto'),
            default => __('app.fetcher_unit_unknown'),
        };
    }

    public function formatNumber(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $number = (float) $value;

        return number_format($number, fmod($number, 1.0) ? 1 : 0);
    }

    private function resetIssuePage(): void
    {
        $this->resetPage();
        $this->forgetIssueLists();
    }

    private function forgetIssueLists(): void
    {
        unset($this->fetchers, $this->itemsById, $this->editingSource, $this->editingSourceCount);
    }

    private function issueFetcher(int $id): ItemPriceFetcher
    {
        return ItemPriceFetcher::query()->findOrFail($id);
    }

    /**
     * @return \Illuminate\Support\Collection<int, ItemPriceFetcher>
     */
    private function issueRows()
    {
        $search = trim($this->search);

        $rows = ItemPriceFetcher::query()
            ->when($this->fetcherFilter !== '', fn ($query) => $query->where('fetcher', $this->fetcherFilter))
            ->when($this->unitFilter !== '', fn ($query) => $query->where('output_unit', $this->unitFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $itemIds = $this->matchingItemIds($search);

                $query->where(function ($inner) use ($search, $itemIds): void {
                    $inner->where('fetcher', 'like', '%'.$search.'%')
                        ->orWhere('link', 'like', '%'.$search.'%')
                        ->orWhere('message', 'like', '%'.$search.'%');

                    if (ctype_digit($search)) {
                        $inner->orWhere('item_id', (int) $search);
                    }

                    if ($itemIds !== []) {
                        $inner->orWhereIn('item_id', $itemIds);
                    }
                });
            })
            ->orderByDesc('last_attempt_at')
            ->orderByDesc('id')
            ->get();

        $fees = FetcherReceiptPrice::lastFeesRial($rows->pluck('item_id')->all());

        return $rows
            ->map(function (ItemPriceFetcher $fetcher) use ($fees): ItemPriceFetcher {
                $fetcher->setAttribute('issue_state', FetcherPriceCheck::issueState(
                    $fetcher->message,
                    $fetcher->price,
                    $fetcher->last_test,
                    $fees[(int) $fetcher->item_id] ?? null
                ));

                return $fetcher;
            })
            ->filter(function (ItemPriceFetcher $fetcher): bool {
                $state = $fetcher->issue_state;

                return match ($this->issueFilter) {
                    'error' => (bool) ($state['error'] ?? false),
                    'gap' => (bool) ($state['gap'] ?? false),
                    default => (bool) ($state['error'] ?? false) || (bool) ($state['gap'] ?? false),
                };
            })
            ->values();
    }

    /**
     * @return list<int>
     */
    private function matchingItemIds(string $search): array
    {
        if (FetcherReceiptPrice::sepidarUnavailable()) {
            return [];
        }

        try {
            return Item::query()
                ->where(function ($query) use ($search): void {
                    $query->where('Code', 'like', '%'.$search.'%')
                        ->orWhere('Title', 'like', '%'.$search.'%');
                })
                ->limit(500)
                ->pluck('ItemID')
                ->map(fn ($id) => (int) $id)
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
};
?>

<x-slot name="title">
    {{ __('app.sales_fetcher_errors') }}
</x-slot>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.sales_fetcher_errors') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('app.sales_fetcher_errors_description') }}</flux:subheading>
            </div>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <flux:card class="mb-6">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
            <flux:input
                wire:model.live.debounce.400ms="search"
                icon="magnifying-glass"
                :label="__('app.search')"
                placeholder="{{ __('app.search_placeholder') }}"
            />
            <flux:select wire:model.live="issueFilter" :label="__('app.fetcher_issue')" searchable>
                <flux:select.option value="all">{{ __('app.fetcher_issue_all') }}</flux:select.option>
                <flux:select.option value="error">{{ __('app.fetcher_issue_error') }}</flux:select.option>
                <flux:select.option value="gap">{{ __('app.fetcher_issue_gap') }}</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="fetcherFilter" :label="__('app.fetcher')" searchable>
                <flux:select.option value="">{{ __('app.all_fetchers') }}</flux:select.option>
                @foreach (\App\Services\PriceFetcher\FetcherUpdater::SUPPORTED_FETCHERS as $name => $class)
                    <flux:select.option value="{{ $name }}">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="unitFilter" :label="__('app.fetcher_output_unit')" searchable>
                <flux:select.option value="">{{ __('app.all_units') }}</flux:select.option>
                <flux:select.option value="auto">{{ __('app.fetcher_output_unit_auto') }}</flux:select.option>
                <flux:select.option value="rial">{{ __('app.fetcher_unit_rial') }}</flux:select.option>
                <flux:select.option value="toman">{{ __('app.fetcher_unit_toman') }}</flux:select.option>
            </flux:select>
        </div>
    </flux:card>

    <flux:table :paginate="$this->fetchers">
        <flux:table.columns>
            <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
            <flux:table.column>{{ __('app.items') }}</flux:table.column>
            <flux:table.column>{{ __('app.fetcher') }}</flux:table.column>
            <flux:table.column>{{ __('app.fetcher_problem') }}</flux:table.column>
            <flux:table.column>{{ __('app.fetcher_raw_output') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->fetchers as $fetcher)
                @php
                    $item = $this->itemsById->get((int) $fetcher->item_id);
                    $check = $fetcher->last_test;
                    $issue = $fetcher->issue_state ?? [];
                @endphp
                <flux:table.row :key="$fetcher->id">
                    <flux:table.cell class="w-1 whitespace-nowrap">
                        <div class="flex items-center gap-1">
                            @can('sales_item_view')
                                <flux:tooltip content="{{ __('app.view') }}">
                                    <flux:button size="xs" variant="primary" color="sky" icon="eye" icon:variant="outline" href="{{ route('panels.sale.item.view', $fetcher->item_id) }}" wire:navigate />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.item_sales_stats') }}">
                                    <flux:button size="xs" variant="primary" color="violet" icon="chart-column" icon:variant="outline" href="{{ route('panels.sale.item.stats', $fetcher->item_id) }}" wire:navigate />
                                </flux:tooltip>
                            @endcan
                            <flux:tooltip content="{{ __('app.fetcher_open_source') }}">
                                <flux:button size="xs" variant="primary" color="zinc" icon="link" icon:variant="outline" href="{{ $fetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.fetcher_set_unit') }}">
                                <flux:button size="xs" variant="primary" color="amber" icon="cog" icon:variant="outline" wire:click="editUnit({{ $fetcher->id }})" />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.fetcher_retry') }}">
                                <flux:button size="xs" variant="primary" color="green" icon="play" icon:variant="outline" wire:click="retry({{ $fetcher->id }})" wire:loading.attr="disabled" />
                            </flux:tooltip>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="font-medium">{{ $item?->Code ?? $fetcher->item_id }}</div>
                        @if ($item)
                            <a href="{{ route('panels.sale.item.view', $item->ItemID) }}" wire:navigate class="text-sky-600 hover:underline dark:text-sky-400">
                                {{ $item->Title }}
                            </a>
                        @else
                            <div class="text-zinc-500">{{ $fetcher->item_id }}</div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div>{{ $fetcher->fetcher }}</div>
                        <div class="text-xs text-zinc-500">{{ $fetcher->base_domain ?: '—' }}</div>
                        <div class="max-w-xs truncate text-xs" title="{{ $fetcher->link }}">{{ $fetcher->link }}</div>
                        <div class="text-xs">{{ __('app.fetcher_output_unit') }}: {{ $this->unitLabel($fetcher->output_unit) }}</div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($fetcher->message)
                            <div class="text-sm text-red-600 dark:text-red-400">{{ $fetcher->message }}</div>
                        @endif
                        @if ($issue['gap'] ?? false)
                            <div class="text-sm text-amber-600 dark:text-amber-400">{{ __('app.fetcher_price_gap', ['percent' => $this->formatNumber($issue['diff_percent'] ?? null)]) }}</div>
                        @endif
                        @if ($check)
                            <div class="text-xs">{{ $check['status'] ?? __('app.fetcher_not_tested') }}</div>
                        @endif
                        <div class="text-xs text-zinc-500">{{ __('app.fetcher_last_attempt') }}: {{ $this->formatJalali($fetcher->last_attempt_at ?? $fetcher->updated_at) }}</div>
                        <div class="text-xs text-zinc-500">{{ __('app.fetcher_last_success') }}: {{ $this->formatJalali($fetcher->last_success_at) }}</div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($check)
                            <div>{{ __('app.fetcher_raw_output') }}: {{ ($check['amount'] ?? null) === null ? '—' : number_format($check['amount']) }} {{ $this->unitLabel($check['unit'] ?? null) }}</div>
                        @else
                            <div>{{ __('app.fetcher_not_tested') }}</div>
                        @endif
                        @if (($issue['toman'] ?? null) !== null)
                            <div>{{ __('app.fetcher_toman_equivalent') }}: {{ $this->formatNumber(\App\Support\Money::tomanToRial($issue['toman'])) }} {{ __('app.rial') }}</div>
                        @elseif ($fetcher->price)
                            <div>{{ __('app.last_fetched_price') }}: {{ number_format($fetcher->crmPriceRial()) }} {{ __('app.rial') }}</div>
                        @endif
                        <div>{{ __('app.fetcher_warehouse_toman') }}: {{ $this->formatNumber(($issue['receipt_toman'] ?? null) !== null ? \App\Support\Money::tomanToRial($issue['receipt_toman']) : null) }} {{ __('app.rial') }}</div>
                        @if (($issue['diff_percent'] ?? null) !== null)
                            <div class="{{ ($issue['gap'] ?? false) ? 'text-amber-600 dark:text-amber-400' : 'text-zinc-500' }}">{{ __('app.fetcher_price_diff') }}: {{ $this->formatNumber($issue['diff_percent']) }}%</div>
                        @endif
                        <div class="text-xs text-zinc-500">{{ __('app.fetcher_floor_toman') }}: {{ number_format(\App\Support\Money::tomanToRial($check['floor'] ?? $fetcher->floor_toman ?? 0)) }} {{ __('app.rial') }}</div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">{{ __('app.no_results') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="panels.sale.fetcher-error.unit.modal" flyout position="right" class="md:w-96">
        <div class="space-y-6">
            <flux:heading size="lg">{{ __('app.fetcher_set_unit') }}</flux:heading>
            @if ($this->editingSource)
                <flux:text>
                    {{ __('app.fetcher_unit_applies_to_source', [
                        'fetcher' => $this->editingSource->fetcher,
                        'domain' => $this->editingSource->base_domain ?: '—',
                        'count' => $this->editingSourceCount,
                    ]) }}
                </flux:text>
            @endif
            <flux:select wire:model="unit" :label="__('app.fetcher_output_unit')" searchable>
                <flux:select.option value="auto">{{ __('app.fetcher_output_unit_auto') }}</flux:select.option>
                <flux:select.option value="rial">{{ __('app.fetcher_unit_rial') }}</flux:select.option>
                <flux:select.option value="toman">{{ __('app.fetcher_unit_toman') }}</flux:select.option>
            </flux:select>
            <flux:error name="unit" />
            <flux:button wire:click="saveUnit" variant="primary" color="orange" class="w-full">
                {{ __('app.save') }}
            </flux:button>
        </div>
    </flux:modal>
</div>
