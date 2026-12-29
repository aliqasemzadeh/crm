<?php

namespace App\Models\Accounting\PriceNote;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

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

        return \App\Support\Money::tomanToRial($this->price);
    }

    public function floorRial(): int
    {
        return (int) round(\App\Support\Money::tomanToRial($this->floor_toman ?? 0));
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
