<?php

use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Services\Sale\PriceNoteFeeService;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;
use Morilog\Jalali\Jalalian;

new class extends Component
{
    public int $itemId;

    public string $title = '';

    public string $code = '';

    public mixed $fee = '';

    public bool $feeSaved = false;

    public int $rateIrr = 0;

    public bool $inStock = true;

    public ?array $stat = null;

    public string $usdtAmount = '';

    public function mount(
        int $itemId,
        string $title,
        string $code,
        int $initialFee = 0,
        int $rateIrr = 0,
        bool $inStock = true,
        ?array $stat = null,
    ): void {
        $this->itemId = $itemId;
        $this->title = $title;
        $this->code = $code;
        $this->fee = $initialFee > 0 ? number_format($initialFee) : '';
        $this->rateIrr = $rateIrr;
        $this->inStock = $inStock;
        $this->stat = $stat;
    }

    public function updatedFee(): void
    {
        $this->feeSaved = false;
    }

    public function refreshUsdtStats(SyncItemUsdtPricesService $service): void
    {
        $this->authorize('sales_quick_pricing_index');

        $result = $service->ensureItemUsdtData($this->itemId);

        if ($result['items'] === 0 && ! ItemUsdtPrice::query()->where('item_ref', $this->itemId)->exists()) {
            $this->stat = null;
            Flux::toast(__('app.item_usdt_prices_empty'), variant: 'danger');

            return;
        }

        $service->rebuildStatsForItems([$this->itemId]);

        $stat = ItemUsdtPriceStat::query()
            ->where('item_id', $this->itemId)
            ->first();

        $this->stat = $this->mapStat($stat);

        Flux::toast(
            $result['calculated']
                ? __('app.usdt_price_updated')
                : __('app.item_usdt_stats_rebuilt')
        );
    }

    public function applyUsdt(): void
    {
        $this->authorize('sales_item_fee');

        if ($this->rateIrr < 1) {
            Flux::toast(__('app.usdt_price_missing_rate'), variant: 'danger');

            return;
        }

        $usdt = (float) str_replace(',', '', (string) $this->usdtAmount);

        if ($usdt <= 0) {
            return;
        }

        $this->fee = number_format((int) round($usdt * $this->rateIrr));
        $this->feeSaved = false;
        $this->usdtAmount = '';
    }

    public function applyStatUsdt(string $field): void
    {
        $this->authorize('sales_item_fee');

        $allowed = [
            'purchase_avg_usdt',
            'purchase_min_usdt',
            'purchase_max_usdt',
            'purchase_first_usdt',
            'purchase_last_usdt',
            'sale_avg_usdt',
            'sale_min_usdt',
            'sale_max_usdt',
            'sale_first_usdt',
            'sale_last_usdt',
        ];

        if (! in_array($field, $allowed, true)) {
            return;
        }

        if ($this->rateIrr < 1) {
            Flux::toast(__('app.usdt_price_missing_rate'), variant: 'danger');

            return;
        }

        $value = $this->stat[$field] ?? null;

        if ($value === null || (float) $value <= 0) {
            return;
        }

        $this->fee = number_format((int) round((float) $value * $this->rateIrr));
        $this->feeSaved = false;
    }

    public function save(PriceNoteFeeService $priceNoteFeeService): void
    {
        $this->authorize('sales_item_fee');

        $priceNoteFeeService->save($this->itemId, $this->fee);
        $this->feeSaved = true;

        Flux::toast(__('app.saved_successfully', [
            'name' => $this->title !== '' ? $this->title : $priceNoteFeeService->itemName($this->itemId),
        ]));

        $this->dispatchFocusNext();
    }

    #[On('panels.sale.quick-pricing.save-all')]
    public function saveFromBatch(PriceNoteFeeService $priceNoteFeeService): void
    {
        if (! auth()->user()?->can('sales_item_fee')) {
            return;
        }

        $normalized = $priceNoteFeeService->normalizeFee($this->fee);
        if ($normalized < 1) {
            return;
        }

        $priceNoteFeeService->save($this->itemId, $normalized);
        $this->feeSaved = true;
    }

    public function formatUsdt(mixed $value): string
    {
        return $value !== null ? number_format((float) $value, 2) : '—';
    }

    public function formatIrrFromUsdt(mixed $value): string
    {
        if ($value === null || $this->rateIrr < 1) {
            return '—';
        }

        return number_format((int) round((float) $value * $this->rateIrr));
    }

    public function formatDate(?string $date): string
    {
        if (! $date) {
            return '—';
        }

        return Jalalian::fromDateTime($date)->format('Y/m/d');
    }

    public function hasStat(): bool
    {
        if (! is_array($this->stat)) {
            return false;
        }

        foreach ($this->stat as $value) {
            if ($value !== null && $value !== '') {
                return true;
            }
        }

        return false;
    }

    protected function dispatchFocusNext(): void
    {
        $this->js(
            'window.dispatchEvent(new CustomEvent("quick-pricing-focus-next", { detail: { itemId: '.$this->itemId.' } }))'
        );
    }

    protected function mapStat(?ItemUsdtPriceStat $stat): ?array
    {
        if (! $stat) {
            return null;
        }

        return [
            'purchase_avg_usdt' => $stat->purchase_avg_usdt !== null ? (float) $stat->purchase_avg_usdt : null,
            'purchase_min_usdt' => $stat->purchase_min_usdt !== null ? (float) $stat->purchase_min_usdt : null,
            'purchase_max_usdt' => $stat->purchase_max_usdt !== null ? (float) $stat->purchase_max_usdt : null,
            'purchase_first_usdt' => $stat->purchase_first_usdt !== null ? (float) $stat->purchase_first_usdt : null,
            'purchase_last_usdt' => $stat->purchase_last_usdt !== null ? (float) $stat->purchase_last_usdt : null,
            'purchase_min_date' => $stat->purchase_min_date?->format('Y-m-d'),
            'purchase_max_date' => $stat->purchase_max_date?->format('Y-m-d'),
            'purchase_first_date' => $stat->purchase_first_date?->format('Y-m-d'),
            'purchase_last_date' => $stat->purchase_last_date?->format('Y-m-d'),
            'sale_avg_usdt' => $stat->sale_avg_usdt !== null ? (float) $stat->sale_avg_usdt : null,
            'sale_min_usdt' => $stat->sale_min_usdt !== null ? (float) $stat->sale_min_usdt : null,
            'sale_max_usdt' => $stat->sale_max_usdt !== null ? (float) $stat->sale_max_usdt : null,
            'sale_first_usdt' => $stat->sale_first_usdt !== null ? (float) $stat->sale_first_usdt : null,
            'sale_last_usdt' => $stat->sale_last_usdt !== null ? (float) $stat->sale_last_usdt : null,
            'sale_min_date' => $stat->sale_min_date?->format('Y-m-d'),
            'sale_max_date' => $stat->sale_max_date?->format('Y-m-d'),
            'sale_first_date' => $stat->sale_first_date?->format('Y-m-d'),
            'sale_last_date' => $stat->sale_last_date?->format('Y-m-d'),
        ];
    }
};
?>

@php
    $hasStat = $this->hasStat();
    $modalName = 'panels.sale.quick-pricing.usdt-stat.'.$itemId;
@endphp

<flux:table.row wire:key="quick-pricing-row-{{ $itemId }}" class="{{ $inStock ? '' : 'bg-rose-50 dark:bg-rose-500/10' }}">
    <flux:table.cell class="whitespace-nowrap {{ $inStock ? '' : 'text-rose-700 dark:text-rose-300' }}">{{ $code }}</flux:table.cell>
    <flux:table.cell>
        <div class="font-medium {{ $inStock ? '' : 'text-rose-700 dark:text-rose-300' }}">{{ $title }}</div>
        @unless ($inStock)
            <div class="text-xs text-rose-600 dark:text-rose-400">{{ __('app.out_of_stock') }}</div>
        @endunless
    </flux:table.cell>
    <flux:table.cell class="min-w-64">
        @can('sales_item_fee')
            <div class="flex items-start gap-1">
                <flux:tooltip position="top" interactive>
                    <div class="min-w-48 flex-1">
                        <flux:input
                            wire:model="fee"
                            wire:keydown.enter.prevent="save"
                            data-quick-fee-input="{{ $itemId }}"
                            mask:dynamic="$money($input, '.', ',', 0)"
                            :icon-trailing="$feeSaved ? 'check' : ''"
                            :class="$feeSaved ? '!border-green-500' : ''"
                        />
                    </div>
                    <flux:tooltip.content class="max-w-xs space-y-2 p-1">
                        @if ($hasStat)
                            <div class="space-y-1.5 text-start">
                                <div class="flex items-center justify-between gap-3">
                                    <flux:text size="sm" class="text-zinc-300">{{ __('app.purchase') }} · {{ __('app.last') }}</flux:text>
                                    <button
                                        type="button"
                                        class="text-start text-sm font-medium text-white hover:underline"
                                        wire:click="applyStatUsdt('purchase_last_usdt')"
                                    >
                                        {{ $this->formatUsdt($stat['purchase_last_usdt'] ?? null) }} {{ __('app.usdt') }}
                                        <span class="block text-xs font-normal text-zinc-400">{{ $this->formatIrrFromUsdt($stat['purchase_last_usdt'] ?? null) }} {{ __('app.rial') }}</span>
                                    </button>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <flux:text size="sm" class="text-zinc-300">{{ __('app.sale') }} · {{ __('app.last') }}</flux:text>
                                    <button
                                        type="button"
                                        class="text-start text-sm font-medium text-white hover:underline"
                                        wire:click="applyStatUsdt('sale_last_usdt')"
                                    >
                                        {{ $this->formatUsdt($stat['sale_last_usdt'] ?? null) }} {{ __('app.usdt') }}
                                        <span class="block text-xs font-normal text-zinc-400">{{ $this->formatIrrFromUsdt($stat['sale_last_usdt'] ?? null) }} {{ __('app.rial') }}</span>
                                    </button>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <flux:text size="sm" class="text-zinc-300">{{ __('app.purchase') }} · {{ __('app.avg') }}</flux:text>
                                    <button
                                        type="button"
                                        class="text-start text-sm font-medium text-white hover:underline"
                                        wire:click="applyStatUsdt('purchase_avg_usdt')"
                                    >
                                        {{ $this->formatUsdt($stat['purchase_avg_usdt'] ?? null) }} {{ __('app.usdt') }}
                                        <span class="block text-xs font-normal text-zinc-400">{{ $this->formatIrrFromUsdt($stat['purchase_avg_usdt'] ?? null) }} {{ __('app.rial') }}</span>
                                    </button>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <flux:text size="sm" class="text-zinc-300">{{ __('app.sale') }} · {{ __('app.avg') }}</flux:text>
                                    <button
                                        type="button"
                                        class="text-start text-sm font-medium text-white hover:underline"
                                        wire:click="applyStatUsdt('sale_avg_usdt')"
                                    >
                                        {{ $this->formatUsdt($stat['sale_avg_usdt'] ?? null) }} {{ __('app.usdt') }}
                                        <span class="block text-xs font-normal text-zinc-400">{{ $this->formatIrrFromUsdt($stat['sale_avg_usdt'] ?? null) }} {{ __('app.rial') }}</span>
                                    </button>
                                </div>
                            </div>
                        @else
                            <flux:text size="sm">{{ __('app.item_usdt_prices_empty') }}</flux:text>
                        @endif
                    </flux:tooltip.content>
                </flux:tooltip>

                <flux:dropdown>
                    <flux:tooltip content="{{ __('app.usdt_calculator') }}">
                        <flux:button
                            type="button"
                            size="sm"
                            variant="ghost"
                            color="emerald"
                            icon="calculator"
                            icon:variant="outline"
                        />
                    </flux:tooltip>
                    <flux:popover class="w-56 space-y-3 p-3">
                        <flux:heading size="sm">{{ __('app.usdt_calculator') }}</flux:heading>
                        @if ($rateIrr > 0)
                            <flux:text size="sm" class="text-zinc-500">
                                {{ __('app.today_usdt_rate', ['rate' => number_format($rateIrr)]) }}
                            </flux:text>
                        @else
                            <flux:text size="sm" class="text-red-500">{{ __('app.usdt_price_missing_rate') }}</flux:text>
                        @endif
                        <flux:input
                            wire:model.live="usdtAmount"
                            type="number"
                            step="any"
                            min="0"
                            size="sm"
                            placeholder="{{ __('app.usdt_amount') }}"
                        />
                        @php
                            $previewUsdt = (float) str_replace(',', '', (string) $usdtAmount);
                            $previewIrr = ($previewUsdt > 0 && $rateIrr > 0)
                                ? number_format((int) round($previewUsdt * $rateIrr))
                                : '—';
                        @endphp
                        <flux:text size="sm">
                            {{ __('app.irr_equivalent') }}:
                            <span class="font-semibold tabular-nums">{{ $previewIrr }}</span>
                            {{ __('app.rial') }}
                        </flux:text>
                        <flux:button
                            type="button"
                            variant="primary"
                            color="emerald"
                            class="w-full"
                            size="sm"
                            wire:click="applyUsdt"
                        >
                            {{ __('app.apply_usdt_price') }}
                        </flux:button>
                    </flux:popover>
                </flux:dropdown>
            </div>
        @else
            {{ $fee !== '' ? $fee : '—' }}
        @endcan
    </flux:table.cell>
    <flux:table.cell class="whitespace-nowrap">
        <div class="flex items-center gap-1">
            <flux:tooltip content="{{ __('app.update_usdt_price') }}">
                <flux:button
                    size="xs"
                    variant="primary"
                    color="emerald"
                    icon="refresh-cw"
                    icon:variant="outline"
                    wire:click="refreshUsdtStats"
                    wire:loading.attr="disabled"
                    wire:target="refreshUsdtStats"
                />
            </flux:tooltip>

            <flux:tooltip content="{{ __('app.item_usdt_info') }}">
                <flux:modal.trigger name="{{ $modalName }}">
                    <flux:button
                        size="xs"
                        variant="primary"
                        color="sky"
                        icon="badge-dollar-sign"
                        icon:variant="outline"
                    />
                </flux:modal.trigger>
            </flux:tooltip>

            @can('sales_item_fee')
                <flux:tooltip content="{{ __('app.save') }}">
                    <flux:button
                        size="xs"
                        variant="primary"
                        color="orange"
                        icon="save"
                        icon:variant="outline"
                        wire:click="save"
                    />
                </flux:tooltip>
            @endcan
        </div>

        <flux:modal name="{{ $modalName }}" class="md:w-md" flyout position="right">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('app.item_usdt_info') }}</flux:heading>
                    <flux:text class="mt-2">
                        {{ $title }}
                        @if ($code !== '')
                            <span class="text-zinc-500">({{ $code }})</span>
                        @endif
                    </flux:text>
                    @if ($rateIrr > 0)
                        <flux:text size="sm" class="mt-1 text-zinc-500">
                            {{ __('app.today_usdt_rate', ['rate' => number_format($rateIrr)]) }}
                        </flux:text>
                    @endif
                </div>

                <flux:button
                    size="sm"
                    variant="primary"
                    color="emerald"
                    icon="refresh-cw"
                    icon:variant="outline"
                    wire:click="refreshUsdtStats"
                    wire:loading.attr="disabled"
                    wire:target="refreshUsdtStats"
                    class="w-full"
                >
                    {{ __('app.update_usdt_price') }}
                </flux:button>

                @if ($hasStat)
                    <div class="space-y-4">
                        <flux:heading size="sm">{{ __('app.purchase_usdt_stats') }}</flux:heading>
                        <div class="grid grid-cols-2 gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <div>
                                <flux:text size="sm">{{ __('app.avg') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['purchase_avg_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatIrrFromUsdt($stat['purchase_avg_usdt'] ?? null) }} {{ __('app.rial') }}</flux:text>
                            </div>
                            <div>
                                <flux:text size="sm">{{ __('app.min') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['purchase_min_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['purchase_min_date'] ?? null) }}</flux:text>
                            </div>
                            <div>
                                <flux:text size="sm">{{ __('app.max') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['purchase_max_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['purchase_max_date'] ?? null) }}</flux:text>
                            </div>
                            <div>
                                <flux:text size="sm">{{ __('app.first') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['purchase_first_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['purchase_first_date'] ?? null) }}</flux:text>
                            </div>
                            <div class="col-span-2">
                                <flux:text size="sm">{{ __('app.last') }}</flux:text>
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <flux:heading size="sm">{{ $this->formatUsdt($stat['purchase_last_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                        <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['purchase_last_date'] ?? null) }} · {{ $this->formatIrrFromUsdt($stat['purchase_last_usdt'] ?? null) }} {{ __('app.rial') }}</flux:text>
                                    </div>
                                    @can('sales_item_fee')
                                        <flux:button size="xs" variant="primary" color="emerald" wire:click="applyStatUsdt('purchase_last_usdt')">
                                            {{ __('app.apply_usdt_price') }}
                                        </flux:button>
                                    @endcan
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <flux:heading size="sm">{{ __('app.sale_usdt_stats') }}</flux:heading>
                        <div class="grid grid-cols-2 gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <div>
                                <flux:text size="sm">{{ __('app.avg') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['sale_avg_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatIrrFromUsdt($stat['sale_avg_usdt'] ?? null) }} {{ __('app.rial') }}</flux:text>
                            </div>
                            <div>
                                <flux:text size="sm">{{ __('app.min') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['sale_min_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['sale_min_date'] ?? null) }}</flux:text>
                            </div>
                            <div>
                                <flux:text size="sm">{{ __('app.max') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['sale_max_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['sale_max_date'] ?? null) }}</flux:text>
                            </div>
                            <div>
                                <flux:text size="sm">{{ __('app.first') }}</flux:text>
                                <flux:heading size="sm">{{ $this->formatUsdt($stat['sale_first_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['sale_first_date'] ?? null) }}</flux:text>
                            </div>
                            <div class="col-span-2">
                                <flux:text size="sm">{{ __('app.last') }}</flux:text>
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <flux:heading size="sm">{{ $this->formatUsdt($stat['sale_last_usdt'] ?? null) }} {{ __('app.usdt') }}</flux:heading>
                                        <flux:text size="sm" class="text-zinc-500">{{ $this->formatDate($stat['sale_last_date'] ?? null) }} · {{ $this->formatIrrFromUsdt($stat['sale_last_usdt'] ?? null) }} {{ __('app.rial') }}</flux:text>
                                    </div>
                                    @can('sales_item_fee')
                                        <flux:button size="xs" variant="primary" color="emerald" wire:click="applyStatUsdt('sale_last_usdt')">
                                            {{ __('app.apply_usdt_price') }}
                                        </flux:button>
                                    @endcan
                                </div>
                            </div>
                        </div>
                    </div>
                @else
                    <flux:text>{{ __('app.item_usdt_prices_empty') }}</flux:text>
                @endif
            </div>
        </flux:modal>
    </flux:table.cell>
</flux:table.row>
