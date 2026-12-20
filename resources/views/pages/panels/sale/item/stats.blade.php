<?php

use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\INV\ItemAction;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Services\Sale\ItemSalesStatsService;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.sale')] class extends Component
{
    use WithPagination;

    public Item $item;

    #[Url]
    public int $selectedYear = 0;

    public bool $showRial = false;

    public string $selectedCustomerId = '';

    public string $actionSearch = '';

    public function mount(Item $item, SyncItemUsdtPricesService $sync): void
    {
        $this->authorize('sales_item_view');

        $this->item = $item->load(['image']);
        $this->selectedYear = $this->selectedYear ?: (int) Jalalian::now()->getYear();

        $years = app(ItemSalesStatsService::class)->availableYears((int) $this->item->ItemID);

        if (! in_array($this->selectedYear, $years, true)) {
            $this->selectedYear = $years[0] ?? (int) Jalalian::now()->getYear();
        }

        $hasStat = ItemUsdtPriceStat::query()
            ->where('item_id', $this->item->ItemID)
            ->exists();

        if (! $hasStat) {
            $sync->ensureItemUsdtData((int) $this->item->ItemID);
            ItemSalesStatsService::clearCache((int) $this->item->ItemID);
        }
    }

    public function updatedSelectedYear(): void
    {
        $this->selectedCustomerId = '';
        $this->resetPage('customerInvoicesPage');
        unset($this->yearStats, $this->yearPurchaseStats, $this->priceChart, $this->quantityChart, $this->purchaseQuantityChart, $this->purchasePriceChart, $this->customerChart, $this->selectedCustomer, $this->customerInvoices);
        Flux::modal('panels.sale.item.stats.customer.modal')->close();
    }

    public function reload(SyncItemUsdtPricesService $sync): void
    {
        $this->authorize('sales_item_view');

        $sync->ensureItemUsdtData((int) $this->item->ItemID);
        ItemSalesStatsService::clearCache((int) $this->item->ItemID, $this->selectedYear);
        unset($this->yearStats, $this->yearPurchaseStats, $this->lifetimeStats, $this->priceChart, $this->quantityChart, $this->purchaseQuantityChart, $this->purchasePriceChart, $this->customerChart, $this->selectedCustomer, $this->customerInvoices, $this->availableYears);

        Flux::toast(__('app.item_sales_stats_reloaded'));
    }

    public function openCustomerDetails(string $customerId): void
    {
        $this->authorize('sales_item_view');

        $customer = collect($this->yearStats['customers'] ?? [])->firstWhere('id', $customerId);

        if (! $customer) {
            return;
        }

        $this->selectedCustomerId = $customerId;
        $this->resetPage('customerInvoicesPage');
        unset($this->selectedCustomer, $this->customerInvoices);

        Flux::modal('panels.sale.item.stats.customer.modal')->show();
    }

    public function updatedActionSearch(): void
    {
        $this->resetPage('actionsPage');
        unset($this->itemActions);
    }

    public function deleteAction(int $id): void
    {
        $this->authorize('sales_item_action_delete');

        ItemAction::query()
            ->where('item_ref', $this->item->ItemID)
            ->whereKey($id)
            ->firstOrFail()
            ->delete();

        unset($this->itemActions);

        Flux::toast(__('app.deleted_successfully', ['name' => __('app.item_sales_action')]));
    }

    #[On('panels.sale.item.stats.actions-updated')]
    public function refreshActions(): void
    {
        unset($this->itemActions);
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function availableYears(): array
    {
        return app(ItemSalesStatsService::class)->availableYears((int) $this->item->ItemID);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function yearStats(): array
    {
        return app(ItemSalesStatsService::class)->yearStats((int) $this->item->ItemID, $this->selectedYear);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function yearPurchaseStats(): array
    {
        return app(ItemSalesStatsService::class)->yearPurchaseStats((int) $this->item->ItemID, $this->selectedYear);
    }

    /**
     * @return array{sale: array<string, mixed>, purchase: array<string, mixed>}
     */
    #[Computed]
    public function lifetimeStats(): array
    {
        return app(ItemSalesStatsService::class)->lifetimeStats((int) $this->item->ItemID);
    }

    /**
     * @return list<array{month: string, quantity: float}>
     */
    #[Computed]
    public function quantityChart(): array
    {
        return collect($this->yearStats['months'] ?? [])
            ->map(fn (array $month) => [
                'month' => $month['month'],
                'quantity' => (float) $month['quantity'],
            ])
            ->all();
    }

    /**
     * @return list<array{month: string, price: float, avg_usdt: float, avg_rial: float}>
     */
    #[Computed]
    public function priceChart(): array
    {
        return collect($this->yearStats['months'] ?? [])
            ->map(fn (array $month) => [
                'month' => $month['month'],
                'price' => $this->showRial ? (float) $month['avg_rial'] : (float) $month['avg_usdt'],
                'avg_usdt' => (float) $month['avg_usdt'],
                'avg_rial' => (float) $month['avg_rial'],
            ])
            ->all();
    }

    /**
     * @return list<array{month: string, quantity: float}>
     */
    #[Computed]
    public function purchaseQuantityChart(): array
    {
        return collect($this->yearPurchaseStats['months'] ?? [])
            ->map(fn (array $month) => [
                'month' => $month['month'],
                'quantity' => (float) $month['quantity'],
            ])
            ->all();
    }

    /**
     * @return list<array{month: string, price: float, avg_usdt: float, avg_rial: float}>
     */
    #[Computed]
    public function purchasePriceChart(): array
    {
        return collect($this->yearPurchaseStats['months'] ?? [])
            ->map(fn (array $month) => [
                'month' => $month['month'],
                'price' => $this->showRial ? (float) $month['avg_rial'] : (float) $month['avg_usdt'],
                'avg_usdt' => (float) $month['avg_usdt'],
                'avg_rial' => (float) $month['avg_rial'],
            ])
            ->all();
    }

    /**
     * @return list<array{id: string, label: string, value: float}>
     */
    #[Computed]
    public function customerChart(): array
    {
        return collect($this->yearStats['customers'] ?? [])
            ->filter(fn (array $customer) => (float) $customer['value'] > 0)
            ->map(fn (array $customer) => [
                'id' => $customer['id'],
                'label' => $customer['label'],
                'value' => (float) $customer['value'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function selectedCustomer(): ?array
    {
        if ($this->selectedCustomerId === '') {
            return null;
        }

        return collect($this->yearStats['customers'] ?? [])->firstWhere('id', $this->selectedCustomerId);
    }

    #[Computed]
    public function itemActions(): LengthAwarePaginator
    {
        $search = trim($this->actionSearch);

        return ItemAction::query()
            ->with(['creator:id,first_name,last_name'])
            ->where('item_ref', $this->item->ItemID)
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('title', 'like', '%'.$search.'%')
                        ->orWhere('link', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('action_date')
            ->orderByDesc('id')
            ->paginate(10, pageName: 'actionsPage');
    }

    #[Computed]
    public function customerInvoices(): LengthAwarePaginator
    {
        $lines = collect($this->yearStats['lines'] ?? [])
            ->where('customer_id', $this->selectedCustomerId)
            ->sortByDesc('date')
            ->values();

        $page = $this->getPage('customerInvoicesPage');
        $perPage = 10;

        return new LengthAwarePaginator(
            $lines->forPage($page, $perPage)->values(),
            $lines->count(),
            $perPage,
            $page,
            [
                'path' => route('panels.sale.item.stats', $this->item->ItemID),
                'pageName' => 'customerInvoicesPage',
            ]
        );
    }
};
?>

<x-slot name="title">
    {{ __('app.item_sales_stats') }} — {{ $item->Title }} - {{ config('app.name') }}
</x-slot>

<div class="space-y-5 sm:space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="flex min-w-0 gap-3 sm:gap-4">
            <div class="shrink-0">
                @if ($item->image?->Thumbnail)
                    <img
                        src="data:image/jpeg;base64,{{ base64_encode($item->image->Thumbnail) }}"
                        alt="{{ $item->Title }}"
                        class="size-16 rounded-xl object-cover shadow-md sm:size-20"
                    >
                @elseif ($item->image)
                    <img
                        src="{{ route('item.image', $item->ItemID) }}"
                        alt="{{ $item->Title }}"
                        class="size-16 rounded-xl object-cover shadow-md sm:size-20"
                    >
                @else
                    <div class="flex size-16 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800 sm:size-20">
                        <flux:icon name="package" class="size-8 text-zinc-400" />
                    </div>
                @endif
            </div>
            <div class="min-w-0 space-y-1">
                <flux:heading size="xl" class="break-words text-lg sm:text-xl">{{ __('app.item_sales_stats_title') }}</flux:heading>
                <flux:text class="break-words">{{ $item->Title }}</flux:text>
                <flux:text size="sm" class="text-zinc-500">{{ __('app.code') }}: {{ $item->Code }}</flux:text>
                <flux:text size="sm" class="text-zinc-500">{{ __('app.item_sales_stats_description') }}</flux:text>
            </div>
        </div>

        <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-end">
            <div class="flex items-center gap-2">
                <flux:tooltip content="{{ __('app.reload') }}">
                    <flux:button
                        wire:click="reload"
                        icon="arrow-path"
                        icon:variant="outline"
                        size="sm"
                        variant="subtle"
                        wire:loading.attr="disabled"
                    />
                </flux:tooltip>
                <flux:tooltip content="{{ __('app.back') }}">
                    <flux:button
                        size="sm"
                        variant="ghost"
                        icon="arrow-right"
                        icon:variant="outline"
                        href="{{ route('panels.sale.item.view', $item->ItemID) }}"
                        wire:navigate
                    />
                </flux:tooltip>
            </div>
            <flux:field class="w-full sm:w-40">
                <flux:label>{{ __('app.item_sales_year') }}</flux:label>
                <flux:select wire:model.live="selectedYear" searchable>
                    @foreach ($this->availableYears as $year)
                        <flux:select.option value="{{ $year }}">{{ $year }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>
    </div>

    @if ($this->yearStats['summary']['usdt_incomplete'] ?? false)
        <flux:callout variant="warning" icon="triangle-alert">
            {{ __('app.item_sales_usdt_incomplete') }}
        </flux:callout>
    @endif

    @if ($this->yearPurchaseStats['summary']['usdt_incomplete'] ?? false)
        <flux:callout variant="warning" icon="triangle-alert">
            {{ __('app.item_purchase_usdt_incomplete') }}
        </flux:callout>
    @endif

    <div class="space-y-3" wire:loading.class="opacity-60" wire:target="selectedYear,reload">
        <flux:heading size="md">{{ __('app.item_stats_sales_section') }} {{ $selectedYear }}</flux:heading>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-3">
            <flux:card class="flex flex-col gap-1 bg-blue-50 p-3 sm:p-4 dark:bg-blue-950/20">
                <flux:text class="font-bold text-blue-700 dark:text-blue-400">{{ __('app.item_sales_year_quantity') }}</flux:text>
                <flux:heading size="lg" class="tabular-nums">{{ number_format($this->yearStats['summary']['quantity'] ?? 0) }}</flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-emerald-50 p-3 sm:p-4 dark:bg-emerald-950/20">
                <flux:text class="font-bold text-emerald-700 dark:text-emerald-400">{{ __('app.item_sales_year_rial') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearStats['summary']['rial'] ?? 0) }}
                    <span class="text-sm font-normal">{{ __('app.rial') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-amber-50 p-3 sm:p-4 dark:bg-amber-950/20">
                <flux:text class="font-bold text-amber-700 dark:text-amber-400">{{ __('app.item_sales_year_usdt') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearStats['summary']['usdt'] ?? 0, 2) }}
                    <span class="text-sm font-normal">{{ __('app.usdt') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-violet-50 p-3 sm:p-4 dark:bg-violet-950/20">
                <flux:text class="font-bold text-violet-700 dark:text-violet-400">{{ __('app.item_sales_avg_usdt') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearStats['summary']['avg_usdt'] ?? 0, 2) }}
                    <span class="text-sm font-normal">{{ __('app.usdt') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-sky-50 p-3 sm:p-4 dark:bg-sky-950/20">
                <flux:text class="font-bold text-sky-700 dark:text-sky-400">{{ __('app.item_sales_avg_rial') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearStats['summary']['avg_rial'] ?? 0) }}
                    <span class="text-sm font-normal">{{ __('app.rial') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-rose-50 p-3 sm:p-4 dark:bg-rose-950/20">
                <flux:text class="font-bold text-rose-700 dark:text-rose-400">{{ __('app.item_sales_customer_count') }}</flux:text>
                <flux:heading size="lg" class="tabular-nums">{{ number_format($this->yearStats['summary']['customers'] ?? 0) }}</flux:heading>
            </flux:card>
        </div>
    </div>

    <div class="space-y-3" wire:loading.class="opacity-60" wire:target="selectedYear,reload">
        <flux:heading size="md">{{ __('app.item_stats_purchase_section') }} {{ $selectedYear }}</flux:heading>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-3">
            <flux:card class="flex flex-col gap-1 bg-teal-50 p-3 sm:p-4 dark:bg-teal-950/20">
                <flux:text class="font-bold text-teal-700 dark:text-teal-400">{{ __('app.item_purchase_year_quantity') }}</flux:text>
                <flux:heading size="lg" class="tabular-nums">{{ number_format($this->yearPurchaseStats['summary']['quantity'] ?? 0) }}</flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-emerald-50 p-3 sm:p-4 dark:bg-emerald-950/20">
                <flux:text class="font-bold text-emerald-700 dark:text-emerald-400">{{ __('app.item_purchase_year_rial') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearPurchaseStats['summary']['rial'] ?? 0) }}
                    <span class="text-sm font-normal">{{ __('app.rial') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-amber-50 p-3 sm:p-4 dark:bg-amber-950/20">
                <flux:text class="font-bold text-amber-700 dark:text-amber-400">{{ __('app.item_purchase_year_usdt') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearPurchaseStats['summary']['usdt'] ?? 0, 2) }}
                    <span class="text-sm font-normal">{{ __('app.usdt') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-violet-50 p-3 sm:p-4 dark:bg-violet-950/20">
                <flux:text class="font-bold text-violet-700 dark:text-violet-400">{{ __('app.item_purchase_avg_usdt') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearPurchaseStats['summary']['avg_usdt'] ?? 0, 2) }}
                    <span class="text-sm font-normal">{{ __('app.usdt') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-sky-50 p-3 sm:p-4 dark:bg-sky-950/20">
                <flux:text class="font-bold text-sky-700 dark:text-sky-400">{{ __('app.item_purchase_avg_rial') }}</flux:text>
                <flux:heading size="lg" class="break-words tabular-nums">
                    {{ number_format($this->yearPurchaseStats['summary']['avg_rial'] ?? 0) }}
                    <span class="text-sm font-normal">{{ __('app.rial') }}</span>
                </flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1 bg-cyan-50 p-3 sm:p-4 dark:bg-cyan-950/20">
                <flux:text class="font-bold text-cyan-700 dark:text-cyan-400">{{ __('app.item_purchase_receipt_count') }}</flux:text>
                <flux:heading size="lg" class="tabular-nums">{{ number_format($this->yearPurchaseStats['summary']['receipts'] ?? 0) }}</flux:heading>
            </flux:card>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        @if (($this->lifetimeStats['sale']['avg'] ?? null) !== null)
            <flux:card class="space-y-3 p-3 sm:p-4">
                <flux:heading size="md">{{ __('app.item_sales_lifetime_usdt_title') }}</flux:heading>
                <div class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <div class="text-zinc-500">{{ __('app.avg') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) $this->lifetimeStats['sale']['avg'], 2) }} {{ __('app.usdt') }}</div>
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.min') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['sale']['min'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['sale']['min_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['sale']['min_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.max') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['sale']['max'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['sale']['max_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['sale']['max_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.first') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['sale']['first'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['sale']['first_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['sale']['first_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.last') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['sale']['last'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['sale']['last_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['sale']['last_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                </div>
            </flux:card>
        @endif

        @if (($this->lifetimeStats['purchase']['avg'] ?? null) !== null)
            <flux:card class="space-y-3 p-3 sm:p-4">
                <flux:heading size="md">{{ __('app.item_purchase_lifetime_usdt') }}</flux:heading>
                <div class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <div class="text-zinc-500">{{ __('app.avg') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) $this->lifetimeStats['purchase']['avg'], 2) }} {{ __('app.usdt') }}</div>
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.min') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['purchase']['min'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['purchase']['min_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['purchase']['min_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.max') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['purchase']['max'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['purchase']['max_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['purchase']['max_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.first') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['purchase']['first'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['purchase']['first_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['purchase']['first_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-zinc-500">{{ __('app.last') }}</div>
                        <div class="font-medium tabular-nums">{{ number_format((float) ($this->lifetimeStats['purchase']['last'] ?? 0), 2) }} {{ __('app.usdt') }}</div>
                        @if ($this->lifetimeStats['purchase']['last_date'] ?? null)
                            <div class="text-xs text-zinc-500">{{ Jalalian::fromDateTime($this->lifetimeStats['purchase']['last_date'])->format('Y/m/d') }}</div>
                        @endif
                    </div>
                </div>
            </flux:card>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2" wire:loading.class="opacity-60" wire:target="selectedYear,reload,showRial">
        <flux:card class="p-3 sm:p-4">
            <flux:heading size="lg" class="mb-4 text-base sm:text-lg">{{ __('app.item_sales_monthly_quantity_chart') }}</flux:heading>
            <flux:chart :value="$this->quantityChart" class="h-64 sm:h-80" wire:key="item-sales-qty-chart-{{ $selectedYear }}">
                <flux:chart.viewport class="min-h-[16rem] sm:min-h-[20rem]">
                    <flux:chart.svg>
                        <flux:chart.bar field="quantity" class="text-sky-500" radius="4" width="70%" />
                        <flux:chart.axis axis="x" field="month">
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.axis axis="y" :format="['useGrouping' => true]">
                            <flux:chart.axis.grid />
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.cursor type="area" />
                    </flux:chart.svg>
                </flux:chart.viewport>
                <flux:chart.tooltip>
                    <flux:chart.tooltip.heading field="month" />
                    <flux:chart.tooltip.value field="quantity" :label="__('app.quantity')" :format="['useGrouping' => true]" />
                </flux:chart.tooltip>
            </flux:chart>
        </flux:card>

        <flux:card class="p-3 sm:p-4">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.item_sales_monthly_price_chart') }}</flux:heading>
                <flux:switch wire:model.live="showRial" :label="$showRial ? __('app.item_sales_show_rial') : __('app.item_sales_show_usdt')" />
            </div>
            <flux:chart :value="$this->priceChart" class="h-64 sm:h-80" wire:key="item-sales-price-chart-{{ $selectedYear }}-{{ $showRial ? 'rial' : 'usdt' }}">
                <flux:chart.viewport class="min-h-[16rem] sm:min-h-[20rem]">
                    <flux:chart.svg>
                        <flux:chart.line field="price" class="{{ $showRial ? 'text-emerald-500' : 'text-amber-500' }}" />
                        <flux:chart.point field="price" class="{{ $showRial ? 'text-emerald-500' : 'text-amber-500' }}" />
                        <flux:chart.axis axis="x" field="month">
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.axis axis="y" :format="['useGrouping' => true]">
                            <flux:chart.axis.grid />
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.cursor />
                    </flux:chart.svg>
                </flux:chart.viewport>
                <flux:chart.tooltip>
                    <flux:chart.tooltip.heading field="month" />
                    <flux:chart.tooltip.value field="avg_usdt" :label="__('app.usdt')" :format="['useGrouping' => true, 'maximumFractionDigits' => 2]" />
                    <flux:chart.tooltip.value field="avg_rial" :label="__('app.rial')" :format="['useGrouping' => true]" />
                </flux:chart.tooltip>
            </flux:chart>
        </flux:card>
    </div>

    <flux:card class="space-y-3 p-3 sm:p-4" wire:loading.class="opacity-60" wire:target="selectedYear,reload">
        <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.item_monthly_sales_breakdown', ['year' => $selectedYear]) }}</flux:heading>
        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('app.item_sales_month') }}</flux:table.column>
                    <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_year_rial') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_year_usdt') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_avg_rial') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_avg_usdt') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->yearStats['months'] ?? [] as $month)
                        <flux:table.row :key="'month-'.$selectedYear.'-'.$month['month_number']">
                            <flux:table.cell>{{ $month['month'] }}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ number_format($month['quantity']) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['rial']) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['usdt'], 2) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['avg_rial']) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['avg_usdt'], 2) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                    <flux:table.row class="font-semibold">
                        <flux:table.cell>{{ __('app.item_sales_chart_year', ['year' => $selectedYear]) }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ number_format($this->yearStats['summary']['quantity'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearStats['summary']['rial'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearStats['summary']['usdt'] ?? 0, 2) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearStats['summary']['avg_rial'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearStats['summary']['avg_usdt'] ?? 0, 2) }}</flux:table.cell>
                    </flux:table.row>
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2" wire:loading.class="opacity-60" wire:target="selectedYear,reload,showRial">
        <flux:card class="p-3 sm:p-4">
            <flux:heading size="lg" class="mb-4 text-base sm:text-lg">{{ __('app.item_purchase_monthly_quantity_chart') }}</flux:heading>
            <flux:chart :value="$this->purchaseQuantityChart" class="h-64 sm:h-80" wire:key="item-purchase-qty-chart-{{ $selectedYear }}">
                <flux:chart.viewport class="min-h-[16rem] sm:min-h-[20rem]">
                    <flux:chart.svg>
                        <flux:chart.bar field="quantity" class="text-teal-500" radius="4" width="70%" />
                        <flux:chart.axis axis="x" field="month">
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.axis axis="y" :format="['useGrouping' => true]">
                            <flux:chart.axis.grid />
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.cursor type="area" />
                    </flux:chart.svg>
                </flux:chart.viewport>
                <flux:chart.tooltip>
                    <flux:chart.tooltip.heading field="month" />
                    <flux:chart.tooltip.value field="quantity" :label="__('app.quantity')" :format="['useGrouping' => true]" />
                </flux:chart.tooltip>
            </flux:chart>
        </flux:card>

        <flux:card class="p-3 sm:p-4">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.item_purchase_monthly_price_chart') }}</flux:heading>
                <flux:switch wire:model.live="showRial" :label="$showRial ? __('app.item_sales_show_rial') : __('app.item_sales_show_usdt')" />
            </div>
            <flux:chart :value="$this->purchasePriceChart" class="h-64 sm:h-80" wire:key="item-purchase-price-chart-{{ $selectedYear }}-{{ $showRial ? 'rial' : 'usdt' }}">
                <flux:chart.viewport class="min-h-[16rem] sm:min-h-[20rem]">
                    <flux:chart.svg>
                        <flux:chart.line field="price" class="{{ $showRial ? 'text-emerald-500' : 'text-amber-500' }}" />
                        <flux:chart.point field="price" class="{{ $showRial ? 'text-emerald-500' : 'text-amber-500' }}" />
                        <flux:chart.axis axis="x" field="month">
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.axis axis="y" :format="['useGrouping' => true]">
                            <flux:chart.axis.grid />
                            <flux:chart.axis.tick />
                        </flux:chart.axis>
                        <flux:chart.cursor />
                    </flux:chart.svg>
                </flux:chart.viewport>
                <flux:chart.tooltip>
                    <flux:chart.tooltip.heading field="month" />
                    <flux:chart.tooltip.value field="avg_usdt" :label="__('app.usdt')" :format="['useGrouping' => true, 'maximumFractionDigits' => 2]" />
                    <flux:chart.tooltip.value field="avg_rial" :label="__('app.rial')" :format="['useGrouping' => true]" />
                </flux:chart.tooltip>
            </flux:chart>
        </flux:card>
    </div>

    <flux:card class="space-y-3 p-3 sm:p-4" wire:loading.class="opacity-60" wire:target="selectedYear,reload">
        <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.item_monthly_purchase_breakdown', ['year' => $selectedYear]) }}</flux:heading>
        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('app.item_sales_month') }}</flux:table.column>
                    <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_purchase_year_rial') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_purchase_year_usdt') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_purchase_avg_rial') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_purchase_avg_usdt') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->yearPurchaseStats['months'] ?? [] as $month)
                        <flux:table.row :key="'purchase-month-'.$selectedYear.'-'.$month['month_number']">
                            <flux:table.cell>{{ $month['month'] }}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ number_format($month['quantity']) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['rial']) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['usdt'], 2) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['avg_rial']) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($month['avg_usdt'], 2) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                    <flux:table.row class="font-semibold">
                        <flux:table.cell>{{ __('app.item_purchase_chart_year', ['year' => $selectedYear]) }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ number_format($this->yearPurchaseStats['summary']['quantity'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearPurchaseStats['summary']['rial'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearPurchaseStats['summary']['usdt'] ?? 0, 2) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearPurchaseStats['summary']['avg_rial'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($this->yearPurchaseStats['summary']['avg_usdt'] ?? 0, 2) }}</flux:table.cell>
                    </flux:table.row>
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2" wire:loading.class="opacity-60" wire:target="selectedYear,reload">
        <flux:card class="p-3 sm:p-4">
            <flux:heading size="lg" class="mb-2 text-base sm:text-lg">{{ __('app.item_sales_customer_share') }}</flux:heading>
            <flux:text size="sm" class="mb-4 text-zinc-500">{{ __('app.item_sales_open_customer') }}</flux:text>

            @if ($this->customerChart === [])
                <flux:callout variant="secondary" icon="info">
                    {{ __('app.item_sales_no_customers') }}
                </flux:callout>
            @else
                <div
                    class="cursor-pointer"
                    x-data
                    x-on:click="
                        const sector = $event.target.closest('[data-sector]');
                        if (sector?.dataset?.key) {
                            $wire.openCustomerDetails(sector.dataset.key);
                        }
                    "
                >
                    <flux:chart :value="$this->customerChart" class="mx-auto max-w-md" wire:key="item-sales-customer-chart-{{ $selectedYear }}">
                        <flux:chart.viewport class="aspect-square">
                            <flux:chart.svg>
                                <flux:chart.pie field="value" label-field="label" class="transition-opacity data-inactive:opacity-40" />
                            </flux:chart.svg>
                        </flux:chart.viewport>
                        <flux:chart.tooltip>
                            <flux:chart.tooltip.value label-field="label" field="value" :format="['useGrouping' => true]">
                                <flux:chart.tooltip.indicator />
                            </flux:chart.tooltip.value>
                        </flux:chart.tooltip>
                    </flux:chart>
                </div>
            @endif
        </flux:card>

        <flux:card class="space-y-3 p-3 sm:p-4">
            <div class="flex items-center justify-between gap-2">
                <flux:heading size="md">{{ __('app.customers') }}</flux:heading>
                <flux:badge color="blue" size="sm">{{ number_format($this->yearStats['summary']['customers'] ?? 0) }}</flux:badge>
            </div>
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('app.customer') }}</flux:table.column>
                        <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                        <flux:table.column>{{ __('app.item_sales_share') }}</flux:table.column>
                        <flux:table.column>{{ __('app.usdt') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($this->yearStats['customers'] ?? [] as $customer)
                            <flux:table.row
                                :key="'customer-'.$customer['id']"
                                class="cursor-pointer"
                                wire:click="openCustomerDetails('{{ $customer['id'] }}')"
                            >
                                <flux:table.cell class="font-medium">{{ $customer['label'] }}</flux:table.cell>
                                <flux:table.cell class="tabular-nums">{{ number_format($customer['quantity']) }}</flux:table.cell>
                                <flux:table.cell class="tabular-nums">{{ number_format($customer['share'], 1) }}%</flux:table.cell>
                                <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($customer['usdt'], 2) }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="4" class="text-center text-zinc-500">{{ __('app.item_sales_no_customers') }}</flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>
        </flux:card>
    </div>

    <flux:modal
        name="panels.sale.item.stats.customer.modal"
        flyout
        position="right"
        class="md:w-[40rem]"
    >
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('app.item_sales_customer_details') }}</flux:heading>
                <flux:text class="mt-1">{{ $this->selectedCustomer['label'] ?? '—' }} — {{ $selectedYear }}</flux:text>
            </div>

            @if ($this->selectedCustomer)
                <div class="grid grid-cols-2 gap-3">
                    <flux:card class="p-3">
                        <flux:text size="sm" class="text-zinc-500">{{ __('app.quantity') }}</flux:text>
                        <flux:heading size="lg" class="tabular-nums">{{ number_format($this->selectedCustomer['quantity']) }}</flux:heading>
                    </flux:card>
                    <flux:card class="p-3">
                        <flux:text size="sm" class="text-zinc-500">{{ __('app.invoices_count') }}</flux:text>
                        <flux:heading size="lg" class="tabular-nums">{{ number_format($this->selectedCustomer['invoices']) }}</flux:heading>
                    </flux:card>
                    <flux:card class="p-3">
                        <flux:text size="sm" class="text-zinc-500">{{ __('app.rial') }}</flux:text>
                        <flux:heading size="lg" class="tabular-nums">{{ number_format($this->selectedCustomer['rial']) }}</flux:heading>
                    </flux:card>
                    <flux:card class="p-3">
                        <flux:text size="sm" class="text-zinc-500">{{ __('app.usdt') }}</flux:text>
                        <flux:heading size="lg" class="tabular-nums">{{ number_format($this->selectedCustomer['usdt'], 2) }}</flux:heading>
                    </flux:card>
                </div>
            @endif

            <div class="space-y-3">
                <flux:heading size="md">{{ __('app.item_sales_customer_invoices') }}</flux:heading>
                <div class="overflow-x-auto">
                    <flux:table :paginate="$this->customerInvoices">
                        <flux:table.columns>
                            <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
                            <flux:table.column>{{ __('app.date') }}</flux:table.column>
                            <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                            <flux:table.column>{{ __('app.fee') }}</flux:table.column>
                            <flux:table.column>{{ __('app.price') }}</flux:table.column>
                            <flux:table.column>{{ __('app.item_sales_line_usdt') }}</flux:table.column>
                            <flux:table.column>{{ __('app.item_sales_invoice_usdt') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($this->customerInvoices as $line)
                                <flux:table.row :key="'line-'.$line['invoice_item_id']">
                                    <flux:table.cell class="w-1 whitespace-nowrap">
                                        <flux:tooltip content="{{ __('app.view') }}">
                                            <flux:button
                                                size="xs"
                                                variant="primary"
                                                color="sky"
                                                icon="eye"
                                                icon:variant="outline"
                                                wire:click="$dispatch('panels.accounting.invoice.view.assign-data', { InvoiceId: '{{ $line['invoice_id'] }}' })"
                                            />
                                        </flux:tooltip>
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">{{ $line['jalali_date'] ?? '—' }}</flux:table.cell>
                                    <flux:table.cell class="tabular-nums">{{ number_format($line['quantity']) }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($line['fee']) }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap tabular-nums">{{ number_format($line['price']) }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap tabular-nums">
                                        {{ $line['usdt'] !== null ? number_format($line['usdt'], 2) : '—' }}
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap tabular-nums">
                                        {{ $line['invoice_usdt'] !== null ? number_format($line['invoice_usdt'], 2) : '—' }}
                                    </flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="7" class="text-center text-zinc-500">{{ __('app.no_results') }}</flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>
            </div>
        </div>
    </flux:modal>

    <flux:card class="space-y-4 p-3 sm:p-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.item_sales_actions') }}</flux:heading>
                <flux:text size="sm" class="mt-1 text-zinc-500">{{ __('app.item_sales_actions_description') }}</flux:text>
            </div>
            @can('sales_item_action_create')
                <flux:button
                    class="w-full sm:w-auto"
                    size="sm"
                    variant="primary"
                    color="teal"
                    icon="plus"
                    wire:click="$dispatch('panels.sale.item.action-create.assign-data', { itemId: {{ (int) $item->ItemID }} })"
                >
                    {{ __('app.item_sales_action_create') }}
                </flux:button>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <flux:table :paginate="$this->itemActions">
                <flux:table.columns>
                    <flux:table.column colspan="6">
                        <div class="flex w-full flex-col gap-1 pe-2 sm:items-end">
                            <flux:input
                                class="w-full sm:w-72"
                                size="sm"
                                placeholder="{{ __('app.item_sales_action_search_placeholder') }}"
                                wire:model.live.debounce.300ms="actionSearch"
                            />
                        </div>
                    </flux:table.column>
                </flux:table.columns>
                <flux:table.columns>
                    <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_action_title') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_action_date') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_action_link') }}</flux:table.column>
                    <flux:table.column>{{ __('app.item_sales_action_quantity') }}</flux:table.column>
                    <flux:table.column>{{ __('app.creator') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->itemActions as $action)
                        <flux:table.row :key="'item-action-'.$action->id">
                            <flux:table.cell class="w-1 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    @if ($action->link)
                                        <flux:tooltip content="{{ __('app.item_sales_action_link') }}">
                                            <flux:button
                                                size="xs"
                                                variant="primary"
                                                color="sky"
                                                icon="external-link"
                                                icon:variant="outline"
                                                href="{{ $action->link }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            />
                                        </flux:tooltip>
                                    @endif
                                    @can('sales_item_action_edit')
                                        <flux:tooltip content="{{ __('app.edit') }}">
                                            <flux:button
                                                size="xs"
                                                variant="primary"
                                                color="orange"
                                                icon="pencil"
                                                icon:variant="outline"
                                                wire:click="$dispatch('panels.sale.item.action-edit.assign-data', { id: {{ $action->id }}, itemId: {{ (int) $item->ItemID }} })"
                                            />
                                        </flux:tooltip>
                                    @endcan
                                    @can('sales_item_action_delete')
                                        <flux:tooltip content="{{ __('app.delete') }}">
                                            <flux:button
                                                size="xs"
                                                variant="primary"
                                                color="red"
                                                icon="trash"
                                                icon:variant="outline"
                                                wire:click="deleteAction({{ $action->id }})"
                                                wire:confirm="{{ __('app.are_you_sure') }}"
                                            />
                                        </flux:tooltip>
                                    @endcan
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="font-medium">{{ $action->title }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap">
                                {{ $action->action_date ? Jalalian::fromDateTime($action->action_date)->format('Y/m/d') : '—' }}
                            </flux:table.cell>
                            <flux:table.cell class="max-w-[16rem] truncate">
                                {{ $action->link ?: '—' }}
                            </flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ number_format($action->sales_quantity) }}</flux:table.cell>
                            <flux:table.cell>{{ $action->creator?->name ?: '—' }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="text-center text-zinc-500">{{ __('app.item_sales_actions_empty') }}</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    <livewire:sale.item.action-create :key="'item-action-create-'.$item->ItemID" />
    <livewire:sale.item.action-edit :key="'item-action-edit-'.$item->ItemID" />
    <livewire:panels.accounting.invoice.view />
</div>
