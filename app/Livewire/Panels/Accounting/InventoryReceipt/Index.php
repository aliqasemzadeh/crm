<?php

namespace App\Livewire\Panels\Accounting\InventoryReceipt;

use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\Local\DocumentUsdtPrice;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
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

    public function syncUsdtPrice(int $receiptId, SyncItemUsdtPricesService $service): void
    {
        $this->authorize('accounting_profit_index');

        $exists = DocumentUsdtPrice::query()
            ->where('document_type', DocumentUsdtPrice::TYPE_INVENTORY_RECEIPT)
            ->where('sepidar_document_id', $receiptId)
            ->exists();

        if ($exists) {
            Flux::toast(__('app.usdt_price_already_exists'));

            return;
        }

        $result = $service->syncInventoryReceiptById($receiptId);

        unset($this->receipts);

        if (! $result['found']) {
            Flux::toast(__('app.not_found'), variant: 'danger');

            return;
        }

        if (! $result['document']) {
            $message = __('app.usdt_price_sync_failed');

            if (($result['skip_reasons']['missing_rate'] ?? 0) > 0) {
                $message = __('app.usdt_price_missing_rate');
            } elseif (($result['skip_reasons']['missing_date'] ?? 0) > 0) {
                $message = __('app.usdt_price_missing_date');
            } elseif (($result['skip_reasons']['zero_amount'] ?? 0) > 0) {
                $message = __('app.usdt_price_zero_amount');
            }

            Flux::toast($message, variant: 'danger');

            return;
        }

        Flux::toast(__('app.usdt_price_updated'));
    }

    #[Computed]
    public function receiptStats()
    {
        $fiscalYearRef = config('sepidar.FiscalYearRef');
        $cacheKey = "inventory_receipt_stats_fiscal_year_{$fiscalYearRef}_vat";

        return Cache::rememberForever($cacheKey, function () use ($fiscalYearRef) {
            $receipts = InventoryReceipt::where('FiscalYearRef', $fiscalYearRef)
                ->with(['items.item'])
                ->select('InventoryReceiptID', 'TotalPrice', 'Date')
                ->get();

            $monthlyStats = array_fill(1, 12, 0);

            foreach ($receipts as $receipt) {
                if ($receipt->Date) {
                    $jalaliDate = Jalalian::fromDateTime($receipt->Date);
                    $month = $jalaliDate->getMonth();
                    $monthlyStats[$month] += $receipt->crmTotalPrice();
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
        Cache::forget("inventory_receipt_stats_fiscal_year_{$fiscalYearRef}_vat");
    }

    #[Computed]
    public function receipts()
    {
        $paginator = InventoryReceipt::query()
            ->with(['dl', 'items.item'])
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
