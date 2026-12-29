<?php

namespace App\Models\Sepidar\INV;

use App\Models\Sepidar\FMK\User;
use App\Models\Sepidar\GNR\Grouping;
use App\Models\Sepidar\Local\INV\ItemSiteExclusion;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Models\Sepidar\SLS\InvoiceItem;
use App\Models\SetareganCo\Product;
use App\Models\SetareganCo\ProductPrice;
use App\Support\ItemVat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;

class Item extends Model
{
    public $table = 'INV.Item';

    public $connection = 'sqlsrv';

    public $primaryKey = 'ItemID';

    public $timestamps = false;

    protected $fillable = ['IranCode'];

    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeWhereInStock(Builder $query, string $fiscalYearRef): Builder
    {
        $sql = '(SELECT COALESCE(SUM(CAST(s.[Quantity] AS DECIMAL(18,4))), 0) FROM [INV].[ItemStockSummary] s WHERE s.[ItemRef] = [INV].[Item].[ItemID] AND s.[FiscalYearRef] = ?)';

        return $query->whereRaw("{$sql} > 0", [$fiscalYearRef]);
    }

    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeWithoutSiteCode(Builder $query): Builder
    {
        return $query->where(function (Builder $inner): void {
            $inner->whereNull('IranCode')
                ->orWhereRaw("LTRIM(RTRIM([IranCode])) = ''");
        });
    }

    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeWithSiteCode(Builder $query): Builder
    {
        return $query->whereNotNull('IranCode')
            ->whereRaw("LTRIM(RTRIM([IranCode])) <> ''");
    }

    public function hasSiteCode(): bool
    {
        return filled(trim((string) ($this->IranCode ?? '')));
    }

    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeNotSiteExcluded(Builder $query): Builder
    {
        $ids = ItemSiteExclusion::cachedItemRefs();

        if ($ids === []) {
            return $query;
        }

        foreach (array_chunk($ids, 1000) as $chunk) {
            $query->whereNotIn('ItemID', $chunk);
        }

        return $query;
    }

    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeSiteExcluded(Builder $query): Builder
    {
        $ids = ItemSiteExclusion::cachedItemRefs();

        if ($ids === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $inner) use ($ids): void {
            foreach (array_chunk($ids, 1000) as $index => $chunk) {
                if ($index === 0) {
                    $inner->whereIn('ItemID', $chunk);

                    continue;
                }

                $inner->orWhereIn('ItemID', $chunk);
            }
        });
    }

    public function isSiteExcluded(): bool
    {
        return ItemSiteExclusion::isExcluded((int) $this->ItemID);
    }

    public function grouping(): BelongsTo
    {
        return $this->belongsTo(Grouping::class, 'CodingGroupRef', 'GroupingID');
    }

    public function image(): HasOne
    {
        return $this->hasOne(ItemImage::class, 'ItemRef', 'ItemID');
    }

    public function stockSummaries(): HasMany
    {
        return $this->hasMany(ItemStockSummary::class, 'ItemRef', 'ItemID');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'Creator', 'UserID');
    }

    public function product(): HasOne
    {
        return $this->hasOne(Product::class, 'Id', 'IranCode');
    }

    public function productPrices(): HasMany
    {
        return $this->hasMany(ProductPrice::class, 'ProductId', 'IranCode');
    }

    public function inventoryReceiptItems(): HasMany
    {
        return $this->hasMany(InventoryReceiptItem::class, 'ItemRef', 'ItemID');
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'ItemRef', 'ItemID');
    }

    public function usdtPriceStat(): HasOne
    {
        return $this->hasOne(ItemUsdtPriceStat::class, 'item_id', 'ItemID');
    }

    public function hasPurchaseVat(): bool
    {
        return ItemVat::isPurchaseTaxable($this);
    }

    public function getLastPurchaseFee(): float
    {
        return Cache::remember("item_{$this->ItemID}_last_purchase_fee", now()->addHours(1), function () {
            return (float) ($this->inventoryReceiptItems()
                ->whereHas('receipt')
                ->latest('InventoryReceiptItemID')
                ->value('Fee') ?? 0);
        });
    }

    public function getLastPurchasePrice()
    {
        return Cache::remember("item_{$this->ItemID}_last_purchase_price_vat", now()->addHours(1), function () {
            $line = $this->inventoryReceiptItems()
                ->whereHas('receipt')
                ->latest('InventoryReceiptItemID')
                ->first(['InventoryReceiptItemID', 'ItemRef', 'Fee', 'Price', 'Quantity', 'Tax']);

            if ($line === null) {
                return 0.0;
            }

            return ItemVat::receiptCrmFee($line);
        });
    }

    public function getLastSalePrice()
    {
        return Cache::remember("item_{$this->ItemID}_last_sale_price", now()->addHours(1), function () {
            return $this->invoiceItems()->latest('InvoiceItemId')->value('Fee') ?? 0;
        });
    }

    public function stockQuantity(?string $fiscalYearRef = null): float
    {
        $fiscalYearRef ??= (string) config('sepidar.FiscalYearRef');

        return (float) ItemStockSummary::query()
            ->where('ItemRef', $this->ItemID)
            ->where('FiscalYearRef', $fiscalYearRef)
            ->sum('Quantity');
    }

    public function siteUrl(): ?string
    {
        if (! $this->IranCode) {
            return null;
        }

        return 'https://setaregan.co/Product/'.$this->IranCode;
    }

    /**
     * Site MinPrice stored in toman; return rial for UI consistency with Sepidar fees.
     */
    public function siteMinPriceRial(): ?int
    {
        $minPrice = $this->cachedSiteProduct()?->MinPrice;

        if ($minPrice === null || $minPrice === '') {
            return null;
        }

        return (int) $minPrice * 10;
    }

    public function cachedSiteProduct(): ?object
    {
        $iranCode = trim((string) ($this->IranCode ?? ''));

        if ($iranCode === '') {
            return null;
        }

        $data = Cache::remember(
            "item_{$this->ItemID}_site_product",
            now()->addMinutes(15),
            function (): array {
                $product = $this->product()->first(['Id', 'MinPrice', 'Weight', 'PageLink']);

                if ($product === null) {
                    return ['missing' => true];
                }

                return [
                    'missing' => false,
                    'MinPrice' => $product->MinPrice,
                    'Weight' => $product->Weight,
                    'PageLink' => $product->PageLink,
                ];
            }
        );

        if (! is_array($data) || ($data['missing'] ?? true) === true) {
            return null;
        }

        return (object) $data;
    }

    public function forgetCachedSiteProduct(): void
    {
        Cache::forget("item_{$this->ItemID}_site_product");
    }

    public function mainGroupingTitle(): ?string
    {
        if (! $this->grouping) {
            return null;
        }

        return $this->grouping->rootAncestor()->Title ?? $this->grouping->Title;
    }
}
