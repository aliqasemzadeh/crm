<?php

namespace App\Services\Sale;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Models\Sepidar\INV\ItemStockSummary;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SaleItemPriceStockSnapshot
{
    public const SNAPSHOT_KEY = 'sale_item_price_stock_snapshot_v1';

    public const HASH_KEY = 'sale_item_price_stock_snapshot_hash_v1';

    public const VERSION_KEY = 'sale_item_price_cache_version_v1';

    public const FETCHER_IDS_KEY = 'sale_item_price_fetcher_item_ids_v1';

    /** @var array<int, float>|null */
    private ?array $quantities = null;

    /**
     * @return array<int, float>
     */
    public function quantities(): array
    {
        if ($this->quantities !== null) {
            return $this->quantities;
        }

        $cached = $this->store()->get($this->snapshotKey());

        if (is_array($cached)) {
            return $this->quantities = $this->normalizeQuantities($cached);
        }

        $this->refresh();

        return $this->quantities ?? [];
    }

    public function quantity(int $itemId): float
    {
        return (float) ($this->quantities()[$itemId] ?? 0);
    }

    public function cacheVersion(): int
    {
        return (int) $this->store()->get(self::VERSION_KEY, 1);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, mixed $ttl, Closure $callback): mixed
    {
        return $this->store()->remember($key, $ttl, $callback);
    }

    /**
     * @return list<int>
     */
    public function fetcherItemIds(): array
    {
        /** @var list<int> $ids */
        $ids = $this->store()->remember(self::FETCHER_IDS_KEY, now()->addMinutes(10), function (): array {
            return ItemPriceFetcher::query()
                ->whereNotNull('item_id')
                ->distinct()
                ->pluck('item_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => $id > 0)
                ->values()
                ->all();
        });

        return $ids;
    }

    public function forgetFetcherItemIds(): void
    {
        $this->store()->forget(self::FETCHER_IDS_KEY);
        Cache::forget(self::FETCHER_IDS_KEY);
        $this->bumpVersion();
    }

    public function refresh(): bool
    {
        $quantities = $this->readWarehouseQuantities();
        $hash = md5(json_encode($quantities));
        $previousHash = $this->store()->get($this->hashKey());
        $changed = $previousHash !== $hash || ! is_array($this->store()->get($this->snapshotKey()));

        $this->store()->forever($this->snapshotKey(), $quantities);
        $this->store()->forever($this->hashKey(), $hash);
        $this->quantities = $quantities;

        if ($changed) {
            $this->bumpVersion();
        }

        return $changed;
    }

    /**
     * @return array<int, float>
     */
    private function readWarehouseQuantities(): array
    {
        $fiscalYearRef = (string) config('sepidar.FiscalYearRef');

        $quantities = ItemStockSummary::query()
            ->where('FiscalYearRef', $fiscalYearRef)
            ->selectRaw('[ItemRef], SUM(CAST([Quantity] AS DECIMAL(18,4))) as qty')
            ->groupBy('ItemRef')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->ItemRef => (float) $row->qty])
            ->all();

        ksort($quantities);

        return $quantities;
    }

    private function bumpVersion(): void
    {
        $this->store()->forever(self::VERSION_KEY, $this->cacheVersion() + 1);
    }

    private function snapshotKey(): string
    {
        return self::SNAPSHOT_KEY.'_'.(string) config('sepidar.FiscalYearRef');
    }

    private function hashKey(): string
    {
        return self::HASH_KEY.'_'.(string) config('sepidar.FiscalYearRef');
    }

    /**
     * @param  array<int|string, mixed>  $quantities
     * @return array<int, float>
     */
    private function normalizeQuantities(array $quantities): array
    {
        $normalized = [];

        foreach ($quantities as $itemId => $quantity) {
            $normalized[(int) $itemId] = (float) $quantity;
        }

        return $normalized;
    }

    private function store(): Repository
    {
        try {
            $store = Cache::store('redis');
            $store->get(self::VERSION_KEY);

            return $store;
        } catch (Throwable) {
            return Cache::store();
        }
    }
}
