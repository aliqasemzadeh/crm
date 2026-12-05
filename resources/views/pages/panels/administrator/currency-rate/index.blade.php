<?php

use App\Models\CurrencyRate;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.administrator')] class extends Component
{
    use WithPagination;

    public ?string $dateStart = null;

    public ?string $dateEnd = null;

    public string $currencyCode = 'USDT';

    protected function queryString(): array
    {
        $monthStart = Jalalian::now()->getFirstDayOfMonth()->format('Y/m/d');
        $monthEnd = Jalalian::now()->getEndDayOfMonth()->format('Y/m/d');

        return [
            'dateStart' => ['except' => $monthStart],
            'dateEnd' => ['except' => $monthEnd],
            'currencyCode' => ['except' => 'USDT'],
        ];
    }

    public function mount(): void
    {
        $this->authorize('administrator_currency_rate_index');

        if (! request()->hasAny(['dateStart', 'dateEnd'])) {
            $now = Jalalian::now();
            $this->dateStart = $now->getFirstDayOfMonth()->format('Y/m/d');
            $this->dateEnd = $now->getEndDayOfMonth()->format('Y/m/d');
        }
    }

    #[Computed]
    public function currencyCodes()
    {
        return CurrencyRate::query()
            ->select('currency_code')
            ->distinct()
            ->orderBy('currency_code')
            ->pluck('currency_code');
    }

    #[Computed]
    public function activePreset(): ?string
    {
        $now = Jalalian::now();
        $today = $now->format('Y/m/d');

        return match (true) {
            $this->dateStart === $today && $this->dateEnd === $today => 'today',
            $this->dateStart === $now->getFirstDayOfWeek()->format('Y/m/d')
                && $this->dateEnd === $now->getEndDayOfWeek()->format('Y/m/d') => 'week',
            $this->dateStart === $now->getFirstDayOfMonth()->format('Y/m/d')
                && $this->dateEnd === $now->getEndDayOfMonth()->format('Y/m/d') => 'month',
            default => null,
        };
    }

    private function filteredQuery()
    {
        return CurrencyRate::query()
            ->when($this->currencyCode !== '', fn ($q) => $q->where('currency_code', $this->currencyCode))
            ->when($this->dateStart, function ($q) {
                $start = Jalalian::fromFormat('Y/m/d', $this->dateStart)->toCarbon()->toDateString();
                $q->whereDate('rate_date', '>=', $start);
            })
            ->when($this->dateEnd, function ($q) {
                $end = Jalalian::fromFormat('Y/m/d', $this->dateEnd)->toCarbon()->toDateString();
                $q->whereDate('rate_date', '<=', $end);
            });
    }

    #[Computed]
    public function rates()
    {
        return $this->filteredQuery()
            ->orderByDesc('rate_date')
            ->paginate(20);
    }

    #[Computed]
    public function stats(): array
    {
        $row = $this->filteredQuery()
            ->selectRaw('COUNT(*) as days_count')
            ->selectRaw('AVG(rate_irr) as average_rate')
            ->selectRaw('MIN(rate_irr) as min_rate')
            ->selectRaw('MAX(rate_irr) as max_rate')
            ->first();

        return [
            'days_count' => (int) ($row->days_count ?? 0),
            'average_rate' => (float) ($row->average_rate ?? 0),
            'min_rate' => (int) ($row->min_rate ?? 0),
            'max_rate' => (int) ($row->max_rate ?? 0),
        ];
    }

    public function setRange(string $preset): void
    {
        $now = Jalalian::now();

        [$start, $end] = match ($preset) {
            'week' => [$now->getFirstDayOfWeek(), $now->getEndDayOfWeek()],
            'month' => [$now->getFirstDayOfMonth(), $now->getEndDayOfMonth()],
            default => [$now, $now],
        };

        $this->dateStart = $start->format('Y/m/d');
        $this->dateEnd = $end->format('Y/m/d');
        $this->resetPage();
        unset($this->rates, $this->stats, $this->activePreset);
    }

    public function clearFilters(): void
    {
        $now = Jalalian::now();

        $this->dateStart = $now->getFirstDayOfMonth()->format('Y/m/d');
        $this->dateEnd = $now->getEndDayOfMonth()->format('Y/m/d');
        $this->currencyCode = 'USDT';

        $this->resetPage();
        unset($this->rates, $this->stats, $this->activePreset, $this->currencyCodes);
        Flux::toast(__('app.filters_cleared'));
    }

    public function updatingDateStart(): void
    {
        $this->resetPage();
        unset($this->rates, $this->stats, $this->activePreset);
    }

    public function updatingDateEnd(): void
    {
        $this->resetPage();
        unset($this->rates, $this->stats, $this->activePreset);
    }

    public function updatingCurrencyCode(): void
    {
        $this->resetPage();
        unset($this->rates, $this->stats);
    }
};

?>

<x-slot name="title">
    {{ __('app.currency_rates') }}
</x-slot>
<div>
    <div class="relative mb-6 w-full">
        <div>
            <flux:heading size="xl" level="1">{{ __('app.currency_rates') }}</flux:heading>
            <flux:subheading size="lg" class="mb-6">{{ __('app.currency_rates_description') }}</flux:subheading>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <flux:card class="panel-filter-card mb-6">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
            <div wire:key="currency-rate-date-range-{{ $dateStart ?? 'all' }}-{{ $dateEnd ?? 'all' }}">
                <x-jalali-date-range
                    :label="__('app.date_range')"
                    :start="$dateStart"
                    :end="$dateEnd"
                    wire:model.start="dateStart"
                    wire:model.end="dateEnd"
                />
            </div>

            <flux:select
                wire:model.live="currencyCode"
                :label="__('app.currency_code')"
                searchable
            >
                @forelse ($this->currencyCodes as $code)
                    <flux:select.option value="{{ $code }}">{{ $code }}</flux:select.option>
                @empty
                    <flux:select.option value="USDT">USDT</flux:select.option>
                @endforelse
            </flux:select>

            <div class="flex items-end">
                <flux:button variant="primary" color="zinc" class="w-full" wire:click="clearFilters">
                    {{ __('app.clear_all_filters') }}
                </flux:button>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <flux:button
                size="xs"
                variant="{{ $this->activePreset === 'today' ? 'primary' : 'subtle' }}"
                color="teal"
                wire:click="setRange('today')"
            >{{ __('app.today') }}</flux:button>
            <flux:button
                size="xs"
                variant="{{ $this->activePreset === 'week' ? 'primary' : 'subtle' }}"
                color="teal"
                wire:click="setRange('week')"
            >{{ __('app.this_week') }}</flux:button>
            <flux:button
                size="xs"
                variant="{{ $this->activePreset === 'month' ? 'primary' : 'subtle' }}"
                color="teal"
                wire:click="setRange('month')"
            >{{ __('app.this_month') }}</flux:button>
        </div>
    </flux:card>

    <div
        class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
        wire:loading.class="opacity-60"
        wire:target="dateStart,dateEnd,currencyCode,setRange,clearFilters"
    >
        <flux:card class="border-t-4 border-teal-500 h-full">
            <flux:text>{{ __('app.currency_rate_average') }}</flux:text>
            <flux:heading size="xl" class="mt-2 tabular-nums text-teal-600 dark:text-teal-400">
                {{ number_format((int) round($this->stats['average_rate'])) }}
                <span class="text-sm font-normal text-zinc-500">{{ __('app.rial') }}</span>
            </flux:heading>
        </flux:card>

        <flux:card class="border-t-4 border-sky-500 h-full">
            <flux:text>{{ __('app.currency_rate_min') }}</flux:text>
            <flux:heading size="xl" class="mt-2 tabular-nums text-sky-600 dark:text-sky-400">
                {{ number_format($this->stats['min_rate']) }}
                <span class="text-sm font-normal text-zinc-500">{{ __('app.rial') }}</span>
            </flux:heading>
        </flux:card>

        <flux:card class="border-t-4 border-orange-500 h-full">
            <flux:text>{{ __('app.currency_rate_max') }}</flux:text>
            <flux:heading size="xl" class="mt-2 tabular-nums text-orange-600 dark:text-orange-400">
                {{ number_format($this->stats['max_rate']) }}
                <span class="text-sm font-normal text-zinc-500">{{ __('app.rial') }}</span>
            </flux:heading>
        </flux:card>

        <flux:card class="border-t-4 border-indigo-500 h-full">
            <flux:text>{{ __('app.currency_rate_days_count') }}</flux:text>
            <flux:heading size="xl" class="mt-2 tabular-nums text-indigo-600 dark:text-indigo-400">
                {{ number_format($this->stats['days_count']) }}
            </flux:heading>
        </flux:card>
    </div>

    <flux:table :paginate="$this->rates">
        <flux:table.columns>
            <flux:table.column class="whitespace-nowrap">{{ __('app.rate_date') }}</flux:table.column>
            <flux:table.column>{{ __('app.currency_code') }}</flux:table.column>
            <flux:table.column class="text-end">{{ __('app.rate_irr') }}</flux:table.column>
            <flux:table.column class="whitespace-nowrap">{{ __('app.updated_at') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->rates as $rate)
                <flux:table.row :key="$rate->id">
                    <flux:table.cell class="whitespace-nowrap tabular-nums">
                        {{ Jalalian::fromDateTime($rate->rate_date)->format('Y/m/d') }}
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" color="teal">{{ $rate->currency_code }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell class="text-end tabular-nums font-medium">
                        {{ number_format($rate->rate_irr) }}
                        <span class="text-zinc-500 text-xs">{{ __('app.rial') }}</span>
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap tabular-nums text-zinc-500">
                        {{ Jalalian::fromDateTime($rate->updated_at)->format('Y/m/d H:i') }}
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="text-center text-zinc-500">
                        {{ __('app.no_results_found') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
