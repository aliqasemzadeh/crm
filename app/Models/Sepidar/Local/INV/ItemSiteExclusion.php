<?php

namespace App\Models\Sepidar\Local\INV;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class ItemSiteExclusion extends Model
{
    public const CACHE_KEY = 'item_site_exclusion_refs_v1';

    protected $connection = 'mysql';

    protected $fillable = [
        'item_ref',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'item_ref' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return list<int>
     */
    public static function cachedItemRefs(): array
    {
        /** @var list<int> $refs */
        $refs = Cache::remember(self::CACHE_KEY, now()->addHours(6), function (): array {
            return self::query()
                ->orderBy('item_ref')
                ->pluck('item_ref')
                ->map(fn ($id) => (int) $id)
                ->all();
        });

        return $refs;
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function exclude(int $itemRef, ?int $userId = null): void
    {
        self::query()->updateOrCreate(
            ['item_ref' => $itemRef],
            ['created_by' => $userId]
        );

        self::clearCache();
    }

    /**
     * @param  list<int>  $itemRefs
     */
    public static function excludeMany(array $itemRefs, ?int $userId = null): int
    {
        $itemRefs = collect($itemRefs)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($itemRefs->isEmpty()) {
            return 0;
        }

        $alreadyExcluded = self::query()
            ->whereIn('item_ref', $itemRefs)
            ->pluck('item_ref')
            ->map(fn ($id) => (int) $id);

        $toAdd = $itemRefs->diff($alreadyExcluded)->values();

        if ($toAdd->isEmpty()) {
            return 0;
        }

        $now = now();

        self::query()->insert(
            $toAdd->map(fn (int $itemRef) => [
                'item_ref' => $itemRef,
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all()
        );

        self::clearCache();

        return $toAdd->count();
    }

    public static function restoreItem(int $itemRef): void
    {
        self::query()->where('item_ref', $itemRef)->delete();

        self::clearCache();
    }

    /**
     * @param  list<int>  $itemRefs
     */
    public static function restoreMany(array $itemRefs): int
    {
        $itemRefs = collect($itemRefs)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($itemRefs === []) {
            return 0;
        }

        $deleted = self::query()->whereIn('item_ref', $itemRefs)->delete();

        if ($deleted > 0) {
            self::clearCache();
        }

        return $deleted;
    }

    public static function isExcluded(int $itemRef): bool
    {
        return in_array($itemRef, self::cachedItemRefs(), true);
    }
}
