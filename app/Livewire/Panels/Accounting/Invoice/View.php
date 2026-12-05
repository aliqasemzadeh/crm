<?php

namespace App\Livewire\Panels\Accounting\Invoice;

use App\Jobs\Sepidar\Notification\Invoice\SendSmsOnInvoiceJob;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Models\Sepidar\Local\SLS\InvoiceProfit;
use App\Models\Sepidar\SLS\Invoice;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;

class View extends Component
{
    public ?Invoice $invoice = null;

    /** @var array<int, array<string, mixed>> */
    public array $profitsByItemId = [];

    /** @var array<int, array<string, mixed>> */
    public array $statsByItemRef = [];

    #[On('panels.accounting.invoice.view.assign-data')]
    public function assignData($InvoiceId): void
    {
        $invoiceId = (int) $InvoiceId;
        $service = app(SyncItemUsdtPricesService::class);

        $this->invoice = Invoice::with(['items', 'items.item', 'creator', 'modifier', 'customer'])->findOrFail($invoiceId);

        $hasItemUsdt = ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVOICE_ITEM)
            ->whereIn('sepidar_item_id', $this->invoice->items->pluck('InvoiceItemID'))
            ->exists();

        if (! $hasItemUsdt) {
            $service->syncInvoiceById($invoiceId);
        } else {
            // Always refresh buy/sell USDT from latest warehouse receipt ItemUsdtPrice.
            $service->syncInvoiceProfitsForInvoice($invoiceId);
        }

        $this->loadProfitMaps($invoiceId);

        Flux::modal('panels.accounting.invoice.view.modal')->show();
    }

    protected function loadProfitMaps(int $invoiceId): void
    {
        $this->profitsByItemId = InvoiceProfit::query()
            ->where('invoice_ref', $invoiceId)
            ->get()
            ->mapWithKeys(fn (InvoiceProfit $row) => [
                (int) $row->invoice_item_ref => [
                    'buy_fee_irr' => $row->buy_fee_irr !== null ? (float) $row->buy_fee_irr : null,
                    'buy_price_irr' => $row->buy_price_irr !== null ? (float) $row->buy_price_irr : null,
                    'sell_price_irr' => $row->sell_price_irr !== null ? (float) $row->sell_price_irr : null,
                    'profit_irr' => $row->profit_irr !== null ? (float) $row->profit_irr : null,
                    'buy_price_usdt' => $row->buy_price_usdt !== null ? (float) $row->buy_price_usdt : null,
                    'sell_price_usdt' => $row->sell_price_usdt !== null ? (float) $row->sell_price_usdt : null,
                    'profit_usdt' => $row->profit_usdt !== null ? (float) $row->profit_usdt : null,
                    'buy_rate_irr' => $row->buy_rate_irr !== null ? (int) $row->buy_rate_irr : null,
                    'sell_rate_irr' => $row->sell_rate_irr !== null ? (int) $row->sell_rate_irr : null,
                ],
            ])
            ->all();

        $itemRefs = $this->invoice?->items->pluck('ItemRef')->filter()->map(fn ($id) => (int) $id)->unique()->values() ?? collect();

        $this->statsByItemRef = ItemUsdtPriceStat::query()
            ->whereIn('item_id', $itemRefs)
            ->get()
            ->mapWithKeys(fn (ItemUsdtPriceStat $row) => [
                (int) $row->item_id => [
                    'purchase_last_usdt' => $row->purchase_last_usdt !== null ? (float) $row->purchase_last_usdt : null,
                    'purchase_avg_usdt' => $row->purchase_avg_usdt !== null ? (float) $row->purchase_avg_usdt : null,
                    'sale_last_usdt' => $row->sale_last_usdt !== null ? (float) $row->sale_last_usdt : null,
                ],
            ])
            ->all();
    }

    public function sendToCustomer(): void
    {
        if (! isset($this->invoice)) {
            return;
        }
        SendSmsOnInvoiceJob::dispatch($this->invoice->InvoiceId);
        Flux::toast(__('app.invoice_sms_sent'));
    }

    public function render()
    {
        return view('livewire.panels.accounting.invoice.view');
    }
}
