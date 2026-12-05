<?php

use App\Models\Sepidar\FMK\FiscalYear;
use App\Models\Sepidar\Local\DocumentUsdtPrice;
use App\Models\Sepidar\Local\SLS\InvoiceProfit;
use App\Models\Sepidar\SLS\Invoice;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.administrator')] class extends Component
{
    public int|string $fiscalYearRef;

    public int $selectedMonth = 0;

    public function mount(): void
    {
        $this->authorize('administrator_performance_invoice_index');
        $this->fiscalYearRef = (int) config('sepidar.FiscalYearRef');
    }

    public function updatedFiscalYearRef(): void
    {
        $this->selectedMonth = 0;
        unset($this->monthlyStats);
        unset($this->monthInvoices);
    }

    public function selectMonth(int $month): void
    {
        $this->selectedMonth = $month;
        unset($this->monthInvoices);
    }

    public function resyncInvoice(int $invoiceId, SyncItemUsdtPricesService $service): void
    {
        $result = $service->syncInvoiceById($invoiceId);

        Cache::forget("admin_performance_invoice_stats_v2_{$this->fiscalYearRef}");
        unset($this->monthlyStats);
        unset($this->monthInvoices);

        if (! $result['found']) {
            Flux::toast(__('app.not_found'), variant: 'danger');

            return;
        }

        if (! ($result['document'] ?? false)) {
            $message = __('app.usdt_price_sync_failed');

            if (($result['skip_reasons']['missing_rate'] ?? 0) > 0) {
                $message = __('app.usdt_price_missing_rate');
            } elseif (($result['skip_reasons']['missing_date'] ?? 0) > 0) {
                $message = __('app.usdt_price_missing_date');
            } elseif (($result['skip_reasons']['zero_amount'] ?? 0) > 0) {
                $message = __('app.usdt_price_zero_amount');
            }

            Flux::toast($message, variant: 'danger');

            return;
        }

        Flux::toast(__('app.usdt_price_updated'));
    }

    #[Computed]
    public function fiscalYears()
    {
        return FiscalYear::query()->orderByDesc('FiscalYearId')->get();
    }

    /**
     * @return Collection<int, float|null>
     */
    protected function usdtPricesByInvoiceId(Collection $invoiceIds): Collection
    {
        if ($invoiceIds->isEmpty()) {
            return collect();
        }

        return DocumentUsdtPrice::query()
            ->where('document_type', DocumentUsdtPrice::TYPE_INVOICE)
            ->whereIn('sepidar_document_id', $invoiceIds)
            ->get(['sepidar_document_id', 'price_usdt'])
            ->mapWithKeys(fn (DocumentUsdtPrice $row) => [
                (int) $row->sepidar_document_id => $row->price_usdt !== null ? (float) $row->price_usdt : null,
            ]);
    }

    /**
     * @return Collection<int, float|null>
     */
    protected function profitsByInvoiceId(Collection $invoiceIds): Collection
    {
        if ($invoiceIds->isEmpty()) {
            return collect();
        }

        return InvoiceProfit::query()
            ->whereIn('invoice_ref', $invoiceIds)
            ->selectRaw('invoice_ref, SUM(profit_usdt) as profit_usdt')
            ->groupBy('invoice_ref')
            ->get()
            ->mapWithKeys(fn ($row) => [
                (int) $row->invoice_ref => $row->profit_usdt !== null ? (float) $row->profit_usdt : null,
            ]);
    }

    /**
     * @return array{
     *     monthly_sell: array<int, float>,
     *     monthly_profit: array<int, float>,
     *     total_sell: float,
     *     total_profit: float
     * }
     */
    #[Computed]
    public function monthlyStats(): array
    {
        $fiscalYearRef = (int) $this->fiscalYearRef;
        $cacheKey = "admin_performance_invoice_stats_v2_{$fiscalYearRef}";

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($fiscalYearRef) {
            $invoices = Invoice::query()
                ->where('FiscalYearRef', $fiscalYearRef)
                ->whereNotNull('Date')
                ->get(['InvoiceId', 'Date']);

            $monthlySell = array_fill(1, 12, 0.0);
            $monthlyProfit = array_fill(1, 12, 0.0);

            if ($invoices->isEmpty()) {
                return [
                    'monthly_sell' => $monthlySell,
                    'monthly_profit' => $monthlyProfit,
                    'total_sell' => 0.0,
                    'total_profit' => 0.0,
                ];
            }

            $invoiceIds = $invoices->pluck('InvoiceId');
            $prices = $this->usdtPricesByInvoiceId($invoiceIds);
            $profits = $this->profitsByInvoiceId($invoiceIds);

            foreach ($invoices as $invoice) {
                $invoiceId = (int) $invoice->InvoiceId;
                $month = Jalalian::fromDateTime($invoice->Date)->getMonth();
                $monthlySell[$month] += (float) ($prices[$invoiceId] ?? 0);
                $monthlyProfit[$month] += (float) ($profits[$invoiceId] ?? 0);
            }

            return [
                'monthly_sell' => $monthlySell,
                'monthly_profit' => $monthlyProfit,
                'total_sell' => array_sum($monthlySell),
                'total_profit' => array_sum($monthlyProfit),
            ];
        });
    }

    #[Computed]
    public function monthInvoices(): Collection
    {
        if ($this->selectedMonth < 1 || $this->selectedMonth > 12) {
            return collect();
        }

        $fiscalYearRef = (int) $this->fiscalYearRef;

        $invoices = Invoice::query()
            ->with(['creator'])
            ->where('FiscalYearRef', $fiscalYearRef)
            ->whereNotNull('Date')
            ->orderBy('Date')
            ->orderBy('Number')
            ->get(['InvoiceId', 'Number', 'CustomerRealName', 'Date', 'Price', 'Creator', 'SaleTypeRef']);

        $filtered = $invoices->filter(function (Invoice $invoice) {
            return Jalalian::fromDateTime($invoice->Date)->getMonth() === $this->selectedMonth;
        })->values();

        if ($filtered->isEmpty()) {
            return $filtered;
        }

        $invoiceIds = $filtered->pluck('InvoiceId');
        $prices = $this->usdtPricesByInvoiceId($invoiceIds);
        $profits = $this->profitsByInvoiceId($invoiceIds);

        return $filtered->map(function (Invoice $invoice) use ($prices, $profits) {
            $invoiceId = (int) $invoice->InvoiceId;
            $invoice->setAttribute('price_usdt', $prices->get($invoiceId));
            $invoice->setAttribute('profit_usdt', $profits->get($invoiceId));

            return $invoice;
        });
    }
};

?>

<x-slot name="title">
    {{ __('app.performance_invoices') }}
</x-slot>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.performance_invoices') }}</flux:heading>
                <flux:subheading size="lg" class="mb-2">{{ __('app.performance_invoices_description') }}</flux:subheading>
            </div>

            <div class="flex items-center gap-2">
                <div wire:loading wire:target="fiscalYearRef, selectMonth">
                    <flux:icon.loader-circle class="animate-spin text-zinc-400" />
                </div>
                <flux:select wire:model.live="fiscalYearRef" class="w-48">
                    @foreach($this->fiscalYears as $year)
                        <flux:select.option value="{{ $year->FiscalYearId }}">{{ $year->Title }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>
        <flux:separator variant="subtle" class="mt-4" />
    </div>

    <div class="relative space-y-6 mb-10" wire:loading.class="opacity-60" wire:target="fiscalYearRef">
        @php
            $monthlySell = $this->monthlyStats['monthly_sell'];
            $monthlyProfit = $this->monthlyStats['monthly_profit'];
            $totalSell = $this->monthlyStats['total_sell'];
            $totalProfit = $this->monthlyStats['total_profit'];
            $maxAmount = max($monthlySell);
        @endphp

        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-4">
            @foreach($monthlySell as $monthNumber => $sellAmount)
                @php
                    $profitAmount = $monthlyProfit[$monthNumber] ?? 0;
                    $isSelected = $selectedMonth === (int) $monthNumber;
                    $isMax = $sellAmount > 0 && $sellAmount == $maxAmount;
                    $colorClass = match (true) {
                        $isSelected => 'border-sky-500 bg-sky-50/50 dark:bg-sky-900/20 ring-2 ring-sky-400/40',
                        $isMax => 'border-green-500 bg-green-50/50 dark:bg-green-900/20',
                        default => '',
                    };
                    $profitClass = $profitAmount < 0
                        ? 'text-red-600 dark:text-red-400'
                        : 'text-emerald-700 dark:text-emerald-400';
                @endphp
                <flux:card
                    wire:click="selectMonth({{ $monthNumber }})"
                    wire:loading.class="pointer-events-none opacity-70"
                    wire:target="selectMonth({{ $monthNumber }})"
                    class="flex flex-col items-center justify-center p-6 border-t-4 cursor-pointer transition hover:shadow-md {{ $colorClass }}"
                >
                    <div class="relative mb-2 flex min-h-7 w-full items-center justify-center">
                        <flux:heading size="lg" wire:loading.remove wire:target="selectMonth({{ $monthNumber }})">
                            {{ __('app.jalali_months.'.$monthNumber) }}
                        </flux:heading>
                        <div wire:loading wire:target="selectMonth({{ $monthNumber }})" class="flex items-center justify-center">
                            <flux:icon.loader-circle class="animate-spin size-5 text-zinc-500" />
                        </div>
                    </div>
                    <flux:text size="lg" class="font-bold text-zinc-800 dark:text-zinc-100">
                        {{ number_format($sellAmount, 2) }}
                        <span class="text-sm font-normal text-zinc-500">{{ __('app.usdt') }}</span>
                    </flux:text>
                    <flux:text size="sm" class="mt-1 font-semibold {{ $profitClass }}">
                        {{ __('app.profit_usdt') }}:
                        {{ number_format($profitAmount, 2) }}
                    </flux:text>
                </flux:card>
            @endforeach
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <flux:card class="bg-zinc-50 dark:bg-zinc-900 border-t-4 border-zinc-500">
                <div class="flex justify-between items-center">
                    <flux:heading size="lg">{{ __('app.total_sell_usdt') }}</flux:heading>
                    <flux:text size="2xl" class="font-black text-zinc-900 dark:text-white">
                        {{ number_format($totalSell, 2) }}
                        <span class="text-lg font-bold">{{ __('app.usdt') }}</span>
                    </flux:text>
                </div>
            </flux:card>
            <flux:card class="bg-zinc-50 dark:bg-zinc-900 border-t-4 {{ $totalProfit < 0 ? 'border-red-500' : 'border-emerald-500' }}">
                <div class="flex justify-between items-center">
                    <flux:heading size="lg">{{ __('app.total_profit_usdt') }}</flux:heading>
                    <flux:text size="2xl" class="font-black {{ $totalProfit < 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                        {{ number_format($totalProfit, 2) }}
                        <span class="text-lg font-bold">{{ __('app.usdt') }}</span>
                    </flux:text>
                </div>
            </flux:card>
        </div>
    </div>

    <livewire:panels.accounting.invoice.view />

    @if ($selectedMonth > 0)
        <div class="space-y-4" wire:loading.class="opacity-60" wire:target="selectMonth, fiscalYearRef">
            <div class="flex items-center justify-between gap-4">
                <flux:heading size="lg">
                    {{ __('app.performance_month_invoices', ['month' => __('app.jalali_months.'.$selectedMonth)]) }}
                </flux:heading>
                <flux:badge color="sky" size="sm">
                    {{ $this->monthInvoices->count() }} {{ __('app.invoices') }}
                </flux:badge>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
                    <flux:table.column>{{ __('app.number') }}</flux:table.column>
                    <flux:table.column>{{ __('app.name') }}</flux:table.column>
                    <flux:table.column>{{ __('app.creator') }}</flux:table.column>
                    <flux:table.column>{{ __('app.category') }}</flux:table.column>
                    <flux:table.column>{{ __('app.price') }}</flux:table.column>
                    <flux:table.column>{{ __('app.price') }} ({{ __('app.usdt') }})</flux:table.column>
                    <flux:table.column>{{ __('app.profit_usdt') }}</flux:table.column>
                    <flux:table.column>{{ __('app.date') }}</flux:table.column>
                </flux:table.columns>

                @forelse ($this->monthInvoices as $invoice)
                    @php
                        $priceUsdt = $invoice->price_usdt;
                        $profitUsdt = $invoice->profit_usdt;
                        $profitClass = ($profitUsdt !== null && $profitUsdt < 0)
                            ? 'text-red-600 dark:text-red-400 font-semibold'
                            : '';
                    @endphp
                    <flux:table.row :key="$invoice->InvoiceId">
                        <flux:table.cell class="w-1 whitespace-nowrap">
                            <div class="flex items-center gap-2">
                                <flux:tooltip content="{{ __('app.recalculate_profit_and_rate') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="emerald"
                                        icon="refresh-cw"
                                        icon:variant="outline"
                                        wire:click="resyncInvoice({{ $invoice->InvoiceId }})"
                                        wire:loading.attr="disabled"
                                        wire:target="resyncInvoice({{ $invoice->InvoiceId }})"
                                    />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.view') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="sky"
                                        icon="eye"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.accounting.invoice.view.assign-data', { InvoiceId: '{{ $invoice->InvoiceId }}' })"
                                    />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.invoice_details') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="teal"
                                        icon="file-text"
                                        icon:variant="outline"
                                        href="{{ route('panels.accounting.invoice.view', $invoice->InvoiceId) }}"
                                        wire:navigate
                                    />
                                </flux:tooltip>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $invoice->Number }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $invoice->CustomerRealName }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $invoice->creator?->Name ?? '-' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            @if ($invoice->SaleTypeRef == 1)
                                {{ __('app.official') }}
                            @else
                                {{ __('app.unofficial') }}
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ number_format($invoice->Price) }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            @if ($priceUsdt !== null)
                                {{ number_format($priceUsdt, 2) }}
                            @else
                                -
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap {{ $profitClass }}">
                            @if ($profitUsdt !== null)
                                {{ number_format($profitUsdt, 2) }}
                            @else
                                -
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            {{ $invoice->Date ? Jalalian::fromDateTime($invoice->Date)->format('Y/m/d') : '-' }}
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="9">
                            <flux:text>{{ __('app.performance_month_invoices_empty') }}</flux:text>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table>
        </div>
    @endif
</div>
