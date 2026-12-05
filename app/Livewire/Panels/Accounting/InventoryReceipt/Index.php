<?php

namespace App\Livewire\Panels\Accounting\InventoryReceipt;

use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\Local\DocumentUsdtPrice;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

class Index extends Component
{
    use WithPagination;

    public string $sortBy = 'Date';
    public string $sortDirection = 'desc';
    public string $search = '';

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
    }

    #[Computed]
    public function receiptStats()
    {
        $fiscalYearRef = config('sepidar.FiscalYearRef');
        $cacheKey = "inventory_receipt_stats_fiscal_year_{$fiscalYearRef}";

        return Cache::rememberForever($cacheKey, function () use ($fiscalYearRef) {
            $receipts = InventoryReceipt::where('FiscalYearRef', $fiscalYearRef)
                ->select('TotalPrice', 'Date')
                ->get();

            $monthlyStats = array_fill(1, 12, 0);

            foreach ($receipts as $receipt) {
                if ($receipt->Date) {
                    $jalaliDate = Jalalian::fromDateTime($receipt->Date);
                    $month = $jalaliDate->getMonth();
                    $monthlyStats[$month] += $receipt->TotalPrice;
                }
            }

            return [
                'monthly' => $monthlyStats,
                'total' => array_sum($monthlyStats)
            ];
        });
    }

    public static function clearCache()
    {
        $fiscalYearRef = config('sepidar.FiscalYearRef');
        Cache::forget("inventory_receipt_stats_fiscal_year_{$fiscalYearRef}");
    }

    #[Computed]
    public function receipts()
    {
        $paginator = InventoryReceipt::query()
            ->with('dl')
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('Number', 'like', '%'.$this->search.'%');
                });
            })
            ->tap(function ($query) {
                if ($this->sortBy) {
                    $query->orderBy($this->sortBy, $this->sortDirection);
                }
            })
            ->paginate(50);

        $receiptIds = $paginator->getCollection()->pluck('InventoryReceiptID');

        $usdtPrices = DocumentUsdtPrice::query()
            ->where('document_type', DocumentUsdtPrice::TYPE_INVENTORY_RECEIPT)
            ->whereIn('sepidar_document_id', $receiptIds)
            ->get()
            ->keyBy('sepidar_document_id');

        $paginator->getCollection()->each(function (InventoryReceipt $receipt) use ($usdtPrices): void {
            $receipt->setRelation('documentUsdtPrice', $usdtPrices->get($receipt->InventoryReceiptID));
        });

        return $paginator;
    }
    #[Layout('layouts.panels.accounting')]
    public function render()
    {
        return view('livewire.panels.accounting.inventory-receipt.index');
    }
}
