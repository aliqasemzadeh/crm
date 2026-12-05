<?php

use App\Models\CurrencyRate;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\INV\Cluster;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Models\Sepidar\SLS\PriceNoteItem;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $clusterId;

    public string $clusterTitle = '';

    #[Computed]
    public function clusterMeta(): array
    {
        $cluster = Cluster::query()
            ->whereKey($this->clusterId)
            ->first(['id', 'item_refs']);

        if (! $cluster) {
            return ['total' => 0, 'refs' => collect()];
        }

        $refs = collect($cluster->item_refs ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        return [
            'total' => $refs->count(),
            'refs' => $refs,
        ];
    }

    #[Computed]
    public function rateIrr(): int
    {
        return (int) (CurrencyRate::getRate(now()) ?? 0);
    }

    #[Computed]
    public function rows()
    {
        $refs = $this->clusterMeta['refs'];

        if ($refs->isEmpty()) {
            return collect();
        }

        $items = Item::query()
            ->whereIn('ItemID', $refs->all())
            ->get(['ItemID', 'Title', 'Code'])
            ->keyBy('ItemID');

        $inStock = Item::query()
            ->whereIn('ItemID', $refs->all())
            ->whereInStock((string) config('sepidar.FiscalYearRef'))
            ->pluck('ItemID')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $priceNotes = PriceNoteItem::query()
            ->whereIn('ItemRef', $refs->all())
            ->get(['PriceNoteItemID', 'ItemRef', 'Fee'])
            ->keyBy('ItemRef');

        $stats = ItemUsdtPriceStat::query()
            ->whereIn('item_id', $refs->all())
            ->get()
            ->keyBy(fn (ItemUsdtPriceStat $row) => (int) $row->item_id);

        return $refs->map(function (int $itemId) use ($items, $priceNotes, $stats, $inStock) {
            $item = $items->get($itemId);
            $note = $priceNotes->get($itemId);
            $stat = $stats->get($itemId);

            return [
                'id' => $itemId,
                'title' => (string) ($item?->Title ?? __('app.not_specified')),
                'code' => (string) ($item?->Code ?? ''),
                'fee' => (int) ($note?->Fee ?? 0),
                'in_stock' => $inStock->has($itemId),
                'stat' => $stat ? [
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
                ] : null,
            ];
        });
    }

    public function placeholder(array $params = [])
    {
        $title = e($params['clusterTitle'] ?? '');
        $loading = e(__('app.loading'));

        return <<<HTML
        <flux:card class="mb-4">
            <div class="mb-4 flex items-center justify-between gap-3">
                <flux:heading size="lg">{$title}</flux:heading>
            </div>
            <div class="flex flex-col items-center justify-center gap-3 py-10">
                <flux:icon.loading class="size-8 text-zinc-400" />
                <flux:text class="text-zinc-500">{$loading}</flux:text>
            </div>
        </flux:card>
        HTML;
    }
};
?>

<flux:card
    class="mb-4"
    wire:key="quick-pricing-cluster-card-{{ $clusterId }}"
    x-data
    x-on:quick-pricing-focus-next.window="
        const current = Number($event.detail?.itemId ?? 0);
        if (!current) return;
        const inputs = [...$el.querySelectorAll('[data-quick-fee-input]')];
        const idx = inputs.findIndex((el) => Number(el.dataset.quickFeeInput) === current);
        if (idx < 0 || idx >= inputs.length - 1) return;
        const next = inputs[idx + 1];
        next.focus();
        if (typeof next.select === 'function') next.select();
    "
>
    <div class="mb-4 flex items-center justify-between gap-3">
        <div>
            <flux:heading size="lg">{{ $clusterTitle }}</flux:heading>
            <flux:text>
                @php
                    $availableCount = $this->rows->where('in_stock', true)->count();
                    $totalCount = $this->rows->count();
                @endphp
                @if ($totalCount > $availableCount)
                    {{ __('app.item_cluster_items_count', [
                        'available' => number_format($availableCount),
                        'total' => number_format($totalCount),
                    ]) }}
                @else
                    {{ __('app.quick_pricing_cluster_items_count', ['count' => $totalCount]) }}
                @endif
                @if ($this->rateIrr > 0)
                    <span class="mx-1 text-zinc-400">·</span>
                    {{ __('app.today_usdt_rate', ['rate' => number_format($this->rateIrr)]) }}
                @endif
            </flux:text>
        </div>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('app.code') }}</flux:table.column>
            <flux:table.column>{{ __('app.title') }}</flux:table.column>
            <flux:table.column>{{ __('app.fee') }}</flux:table.column>
            <flux:table.column>{{ __('app.options') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->rows as $row)
                <livewire:sale.quick-pricing.item-price
                    :item-id="$row['id']"
                    :title="$row['title']"
                    :code="$row['code']"
                    :initial-fee="$row['fee']"
                    :rate-irr="$this->rateIrr"
                    :in-stock="$row['in_stock']"
                    :stat="$row['stat']"
                    :key="'quick-price-'.$clusterId.'-'.$row['id']"
                />
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="text-center text-zinc-500">
                        {{ __('app.no_results') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</flux:card>
