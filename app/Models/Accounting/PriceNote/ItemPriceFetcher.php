<?php

namespace App\Models\Accounting\PriceNote;

use App\Support\FetcherPriceCheck;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ItemPriceFetcher extends Model
{
    use SoftDeletes;

    public function attempts(): HasMany
    {
        return $this->hasMany(ItemPriceFetchAttempt::class)->latest('id');
    }

    public function scopeDue(Builder $query): Builder
    {
        // Leave one scheduler interval for the queue before the daily deadline.
        $now = now();

        return $query->where(function (Builder $query) use ($now): void {
            $query->whereNull('last_attempt_at')
                ->orWhere('last_attempt_at', '<=', $now->copy()->subHours(23)->subMinutes(45))
                ->orWhere(fn (Builder $query) => $query->whereNotNull('message')
                    ->where('last_attempt_at', '<=', $now->copy()->subHour()));
        });
    }

    public function crmPriceRial(): ?float
    {
        if ($this->price === null || $this->price === '') {
            return null;
        }

        return Money::tomanToRial($this->price);
    }

    public function isOutOfStock(): bool
    {
        return FetcherPriceCheck::isOutOfStock($this->message, $this->last_test);
    }

    public function sourceOutOfStockLabel(): string
    {
        return __('app.fetcher_source_out_of_stock', [
            'domain' => $this->base_domain ?: $this->fetcher,
        ]);
    }

    public function floorRial(): int
    {
        return (int) round(Money::tomanToRial($this->floor_toman ?? 0));
    }

    /**
     * @return Collection<int, self>
     */
    public function sameSourceRows(): Collection
    {
        $rows = static::query()
            ->where('fetcher', $this->fetcher)
            ->orderBy('id')
            ->get();

        $domain = $this->base_domain;

        if ($domain === null) {
            return $rows->where('id', $this->id)->values();
        }

        return $rows
            ->filter(fn (self $row): bool => $row->base_domain === $domain)
            ->values();
    }

    public function applyOutputUnitToSameSource(string $unit): int
    {
        $rows = $this->sameSourceRows();
        $ids = $rows->modelKeys();

        if ($ids === []) {
            return 0;
        }

        static::query()->whereIn('id', $ids)->update([
            'output_unit' => $unit,
            'updated_at' => now(),
        ]);

        foreach ($rows->pluck('item_id')->unique()->filter() as $itemId) {
            Cache::forget('item-fetchers-'.$itemId);
        }

        $this->output_unit = $unit;

        return count($ids);
    }

    public static function inheritedOutputUnit(?string $fetcher, ?string $link): string
    {
        if (! filled($fetcher) || ! filled($link)) {
            return 'auto';
        }

        $unit = (new self([
            'fetcher' => $fetcher,
            'link' => $link,
        ]))->sameSourceRows()
            ->pluck('output_unit')
            ->filter(fn ($value): bool => in_array($value, ['rial', 'toman'], true))
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first();

        return is_string($unit) ? $unit : 'auto';
    }

    protected function baseDomain(): Attribute
    {
        return Attribute::get(function (): ?string {
            $host = parse_url((string) $this->link, PHP_URL_HOST);

            if (! is_string($host) || $host === '') {
                return null;
            }

            $host = strtolower($host);

            return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        })->shouldCache();
    }

    protected $casts = [
        'last_test' => 'array',
        'last_attempt_at' => 'datetime',
        'last_success_at' => 'datetime',
        'last_price_change_at' => 'datetime',
        'last_alert_at' => 'datetime',
    ];

    protected $fillable = [
        'floor_toman',
        'output_unit',
        'last_test',
        'item_id',
        'fetcher',
        'link',
        'price',
        'message',
    ];
}
