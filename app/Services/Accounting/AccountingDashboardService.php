<?php

namespace App\Services\Accounting;

use App\Models\Sepidar\FMK\FiscalYear;
use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\INV\ItemStockSummary;
use App\Models\Sepidar\RPA\BankAccount;
use App\Models\Sepidar\RPA\PaymentCheque;
use App\Models\Sepidar\RPA\ReceiptCheque;
use App\Models\Sepidar\SLS\Invoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Morilog\Jalali\Jalalian;

class AccountingDashboardService
{
    public static function statsCacheKey(int|string $fiscalYearRef, int $month): string
    {
        return "accounting_dashboard_stats_fiscal_year_{$fiscalYearRef}_month_{$month}_vat";
    }

    public static function yearChartsCacheKey(int|string $fiscalYearRef): string
    {
        return "accounting_dashboard_year_charts_{$fiscalYearRef}_vat";
    }

    public static function clearCache(int|string|null $fiscalYearRef = null): void
    {
        $yearIds = $fiscalYearRef !== null
            ? [(int) $fiscalYearRef]
            : Cache::remember('sepidar_fiscal_year_ids', now()->addDay(), function () {
                return FiscalYear::query()->pluck('FiscalYearID')->all();
            });

        foreach ($yearIds as $yearId) {
            for ($month = 1; $month <= 12; $month++) {
                Cache::forget(self::statsCacheKey($yearId, $month));
            }

            Cache::forget("accounting_dashboard_stats_fiscal_year_{$yearId}");
            Cache::forget(self::yearChartsCacheKey($yearId));
        }
    }

    /**
     * @return array{
     *     totalSales: float,
     *     salesChangePercent: float|null,
     *     totalPurchases: float,
     *     purchaseChangePercent: float|null,
     *     inventoryBalance: float,
     *     creditorTotal: float,
     *     debtorTotal: float,
     *     receivableCheques: float,
     *     transferredCheques: float,
     *     payableCheques: float,
     *     periodBalance: float,
     *     engagedCapital: float,
     *     previousMonthSales: float,
     *     previousMonthPurchases: float
     * }
     */
    public function stats(int|string $fiscalYearRef, int $month): array
    {
        $month = max(1, min(12, $month));

        return Cache::rememberForever(self::statsCacheKey($fiscalYearRef, $month), function () use ($fiscalYearRef, $month) {
            [$start, $end] = $this->monthBounds($fiscalYearRef, $month);
            [$prevFy, $prevMonth] = $this->previousPeriod($fiscalYearRef, $month);
            [$prevStart, $prevEnd] = $this->monthBounds($prevFy, $prevMonth);

            $totalSales = $this->sumSales($fiscalYearRef, $start, $end);
            $previousMonthSales = $this->sumSales($prevFy, $prevStart, $prevEnd);
            $totalPurchases = $this->sumPurchases($fiscalYearRef, $start, $end);
            $previousMonthPurchases = $this->sumPurchases($prevFy, $prevStart, $prevEnd);

            $inventoryBalance = $this->inventoryBalance($fiscalYearRef);
            $partySplits = $this->partyBalanceSplits($fiscalYearRef, $end);
            $receivableCheques = (float) ReceiptCheque::query()->whereIn('State', [1, 5])->sum('Amount');
            $transferredCheques = (float) ReceiptCheque::query()->where('State', 2)->sum('Amount');
            $payableCheques = (float) PaymentCheque::query()->whereIn('State', [1, 2])->sum('Amount');
            $bankBalance = (float) BankAccount::query()->sum('Balance');

            $debtorTotal = $partySplits['debtor_total'];
            $creditorTotal = $partySplits['creditor_total'];

            return [
                'totalSales' => $totalSales,
                'salesChangePercent' => $this->percentChange($totalSales, $previousMonthSales),
                'totalPurchases' => $totalPurchases,
                'purchaseChangePercent' => $this->percentChange($totalPurchases, $previousMonthPurchases),
                'inventoryBalance' => $inventoryBalance,
                'creditorTotal' => $creditorTotal,
                'debtorTotal' => $debtorTotal,
                'receivableCheques' => $receivableCheques,
                'transferredCheques' => $transferredCheques,
                'payableCheques' => $payableCheques,
                'periodBalance' => $totalSales - $totalPurchases,
                'engagedCapital' => $inventoryBalance + $bankBalance + $debtorTotal + $receivableCheques - $creditorTotal - $payableCheques,
                'previousMonthSales' => $previousMonthSales,
                'previousMonthPurchases' => $previousMonthPurchases,
            ];
        });
    }

    /**
     * @return array{
     *     salesChart: list<array{month: string, sales: float}>,
     *     salesPurchasesChart: list<array{month: string, sales: float, purchases: float}>,
     *     debtorCreditorChart: list<array{month: string, debtor: float, creditor: float}>,
     *     minDebtorBalance: float
     * }
     */
    public function yearCharts(int|string $fiscalYearRef): array
    {
        return Cache::rememberForever(self::yearChartsCacheKey($fiscalYearRef), function () use ($fiscalYearRef) {
            $monthlySales = array_fill(1, 12, 0.0);
            $monthlyPurchases = array_fill(1, 12, 0.0);

            $invoices = Invoice::query()
                ->where('FiscalYearRef', $fiscalYearRef)
                ->where('State', '<>', 2)
                ->select(['Price', 'Date'])
                ->get();

            foreach ($invoices as $invoice) {
                if (! $invoice->Date) {
                    continue;
                }

                $month = Jalalian::fromDateTime($invoice->Date)->getMonth();
                $monthlySales[$month] += (float) $invoice->Price;
            }

            $receipts = InventoryReceipt::query()
                ->with(['items.item'])
                ->where('FiscalYearRef', $fiscalYearRef)
                ->get(['InventoryReceiptID', 'TotalPrice', 'Date']);

            foreach ($receipts as $receipt) {
                if (! $receipt->Date) {
                    continue;
                }

                $month = Jalalian::fromDateTime($receipt->Date)->getMonth();
                $monthlyPurchases[$month] += $receipt->crmTotalPrice();
            }

            $salesChart = [];
            $salesPurchasesChart = [];
            $debtorCreditorChart = [];
            $debtorValues = [];

            for ($i = 1; $i <= 12; $i++) {
                $monthLabel = __('app.jalali_months.'.$i);
                $sales = $monthlySales[$i];
                $purchases = $monthlyPurchases[$i];

                $salesChart[] = [
                    'month' => $monthLabel,
                    'sales' => $sales,
                ];

                $salesPurchasesChart[] = [
                    'month' => $monthLabel,
                    'sales' => $sales,
                    'purchases' => $purchases,
                ];

                [, $monthEnd] = $this->monthBounds($fiscalYearRef, $i);
                $splits = $this->partyBalanceSplits($fiscalYearRef, $monthEnd);
                $debtor = $splits['debtor_total'];
                $creditor = $splits['creditor_total'];
                $debtorValues[] = $debtor;

                $debtorCreditorChart[] = [
                    'month' => $monthLabel,
                    'debtor' => $debtor,
                    'creditor' => $creditor,
                ];
            }

            return [
                'salesChart' => $salesChart,
                'salesPurchasesChart' => $salesPurchasesChart,
                'debtorCreditorChart' => $debtorCreditorChart,
                'minDebtorBalance' => $debtorValues === [] ? 0.0 : min($debtorValues),
            ];
        });
    }

    private function sumSales(int|string $fiscalYearRef, ?Carbon $start, ?Carbon $end): float
    {
        if (! $start || ! $end) {
            return 0.0;
        }

        return (float) Invoice::query()
            ->where('FiscalYearRef', $fiscalYearRef)
            ->where('State', '<>', 2)
            ->whereBetween('Date', [$start, $end])
            ->sum('Price');
    }

    private function sumPurchases(int|string $fiscalYearRef, ?Carbon $start, ?Carbon $end): float
    {
        if (! $start || ! $end) {
            return 0.0;
        }

        return (float) InventoryReceipt::query()
            ->with(['items.item'])
            ->where('FiscalYearRef', $fiscalYearRef)
            ->whereBetween('Date', [$start, $end])
            ->get(['InventoryReceiptID', 'TotalPrice'])
            ->sum(fn (InventoryReceipt $receipt) => $receipt->crmTotalPrice());
    }

    private function inventoryBalance(int|string $fiscalYearRef): float
    {
        $items = ItemStockSummary::query()
            ->where('FiscalYearRef', $fiscalYearRef)
            ->where('Quantity', '>', 0)
            ->whereHas('item', function ($query) {
                $query->where('CodingGroupRef', '!=', 584);
            })
            ->get();

        $itemIds = $items->pluck('ItemRef')->unique();

        if ($itemIds->isEmpty()) {
            return 0.0;
        }

        $latestFees = \App\Support\ItemVat::applyMap(
            InventoryReceiptItem::query()
                ->whereIn('ItemRef', $itemIds)
                ->whereIn('InventoryReceiptItemID', function ($query) {
                    $query->selectRaw('MAX(InventoryReceiptItemID)')
                        ->from('INV.InventoryReceiptItem')
                        ->groupBy('ItemRef');
                })
                ->pluck('Fee', 'ItemRef')
                ->all()
        );

        $balance = 0.0;

        foreach ($items as $item) {
            $fee = (float) ($latestFees[$item->ItemRef] ?? 0);
            $balance += $fee * (float) $item->Quantity;
        }

        return $balance;
    }

    /**
     * @return array{debtor_total: float, creditor_total: float}
     */
    private function partyBalanceSplits(int|string $fiscalYearRef, ?Carbon $asOf): array
    {
        if (! $asOf) {
            return ['debtor_total' => 0.0, 'creditor_total' => 0.0];
        }

        $glRows = DB::connection('sqlsrv')->table('ACC.VoucherItem')
            ->join('ACC.Voucher', 'ACC.VoucherItem.VoucherRef', '=', 'ACC.Voucher.VoucherId')
            ->where('ACC.Voucher.FiscalYearRef', $fiscalYearRef)
            ->where('ACC.Voucher.Date', '<=', $asOf)
            ->whereNotNull('ACC.VoucherItem.DLRef')
            ->groupBy('ACC.VoucherItem.DLRef')
            ->selectRaw('ACC.VoucherItem.DLRef as DLRef, SUM(ACC.VoucherItem.Debit) as debit, SUM(ACC.VoucherItem.Credit) as credit')
            ->get()
            ->keyBy('DLRef');

        $receiptCheques = DB::connection('sqlsrv')->table('RPA.ReceiptCheque')
            ->whereIn('State', [1, 5])
            ->whereNotNull('DlRef')
            ->groupBy('DlRef')
            ->selectRaw('DlRef, SUM(Amount) as amount')
            ->pluck('amount', 'DlRef');

        $paymentCheques = DB::connection('sqlsrv')->table('RPA.PaymentCheque')
            ->whereIn('State', [1, 2])
            ->whereNotNull('DlRef')
            ->groupBy('DlRef')
            ->selectRaw('DlRef, SUM(Amount) as amount')
            ->pluck('amount', 'DlRef');

        $dlRefs = $glRows->keys()
            ->merge($receiptCheques->keys())
            ->merge($paymentCheques->keys())
            ->unique();

        $debtorTotal = 0.0;
        $creditorTotal = 0.0;

        foreach ($dlRefs as $dlRef) {
            $gl = $glRows->get($dlRef);
            $debit = (float) ($gl->debit ?? 0);
            $credit = (float) ($gl->credit ?? 0);
            $uncashedReceipts = (float) ($receiptCheques[$dlRef] ?? 0);
            $uncashedPayments = (float) ($paymentCheques[$dlRef] ?? 0);
            $final = ($debit + $uncashedPayments) - ($credit + $uncashedReceipts);

            if ($final > 0) {
                $debtorTotal += $final;
            } elseif ($final < 0) {
                $creditorTotal += abs($final);
            }
        }

        return [
            'debtor_total' => $debtorTotal,
            'creditor_total' => $creditorTotal,
        ];
    }

    private function percentChange(float $current, float $previous): ?float
    {
        if (abs($previous) < 0.00001) {
            return null;
        }

        return (($current - $previous) / abs($previous)) * 100;
    }

    /**
     * @return array{0: Carbon|null, 1: Carbon|null}
     */
    private function monthBounds(int|string $fiscalYearRef, int $month): array
    {
        $fiscalYear = FiscalYear::query()->find($fiscalYearRef);

        if (! $fiscalYear) {
            return [null, null];
        }

        $jalaliYear = (int) $fiscalYear->Title;

        if ($jalaliYear < 1300 || $month < 1 || $month > 12) {
            return [null, null];
        }

        $start = (new Jalalian($jalaliYear, $month, 1))->toCarbon()->startOfDay();
        $days = (new Jalalian($jalaliYear, $month, 1))->getMonthDays();
        $end = (new Jalalian($jalaliYear, $month, $days))->toCarbon()->endOfDay();

        if ($fiscalYear->StartDate) {
            $fyStart = Carbon::parse($fiscalYear->StartDate)->startOfDay();
            if ($start->lt($fyStart)) {
                $start = $fyStart;
            }
        }

        if ($fiscalYear->EndDate) {
            $fyEnd = Carbon::parse($fiscalYear->EndDate)->endOfDay();
            if ($end->gt($fyEnd)) {
                $end = $fyEnd;
            }
        }

        if ($start->gt($end)) {
            return [null, null];
        }

        return [$start, $end];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function previousPeriod(int|string $fiscalYearRef, int $month): array
    {
        if ($month > 1) {
            return [(int) $fiscalYearRef, $month - 1];
        }

        $previousYear = FiscalYear::query()
            ->where('FiscalYearID', '<', $fiscalYearRef)
            ->orderByDesc('FiscalYearID')
            ->first();

        return [$previousYear ? (int) $previousYear->FiscalYearID : (int) $fiscalYearRef - 1, 12];
    }
}
