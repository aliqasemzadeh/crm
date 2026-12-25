<?php

namespace App\Models\Accounting\PriceNote;

use Illuminate\Database\Eloquent\Builder;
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

    public function needsStaleAlert(): bool
    {
        $now = now();
        $baseline = $this->last_success_at ?? $this->created_at;

        return $this->message !== null && $baseline !== null
            && $this->last_attempt_at?->gt($baseline->copy()->addHours(48))
            && ($this->last_alert_at === null || $this->last_alert_at->lte($now->subHours(24)));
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
