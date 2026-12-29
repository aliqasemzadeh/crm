<?php

namespace App\Models\Sepidar\INV;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryDelivery extends Model
{
    public $table = 'INV.InventoryDelivery';

    public $connection = 'sqlsrv';

    public $primaryKey = 'InventoryDeliveryID';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'InventoryDeliveryID',
        'IsReturn',
        'Type',
        'StockRef',
        'ReceiverDLRef',
        'Number',
        'Date',
        'TotalPrice',
        'AccountingVoucherRef',
        'FiscalYearRef',
        'DestinationStockRef',
        'CreatorForm',
        'Creator',
        'CreationDate',
        'LastModifier',
        'LastModificationDate',
        'Version',
        'Description',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(InventoryDeliveryItem::class, 'InventoryDeliveryRef', 'InventoryDeliveryID');
    }

    public function crmTotalPrice(): float
    {
        $items = $this->relationLoaded('items')
            ? $this->items
            : $this->items()->with('item')->get();

        if ($items->isEmpty()) {
            return (float) ($this->TotalPrice ?? 0);
        }

        return (float) $items->sum(function (InventoryDeliveryItem $item) {
            $item->loadMissing('item');

            return $item->crmPrice();
        });
    }

    public function scopeStandalone(Builder $query): Builder
    {
        return $query
            ->whereDoesntHave('items', fn (Builder $q) => $q->whereNotNull('BaseInvoiceItem'))
            ->whereHas('items');
    }
}
