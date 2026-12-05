<?php

namespace App\Livewire\Panels\Accounting\Invoice;

use App\Jobs\Sepidar\Notification\Invoice\SendSmsOnInvoiceJob;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\SLS\Invoice;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;

class View extends Component
{
    public ?Invoice $invoice = null;

    /** @var array<int, float> */
    public array $sellUsdtByItemId = [];

    #[On('panels.accounting.invoice.view.assign-data')]
    public function assignData($InvoiceId): void
    {
        $this->invoice = Invoice::with(['items', 'items.item', 'creator', 'modifier', 'customer'])->findOrFail($InvoiceId);

        $itemIds = $this->invoice->items->pluck('InvoiceItemID')->filter()->values();

        $this->sellUsdtByItemId = ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVOICE_ITEM)
            ->whereIn('sepidar_item_id', $itemIds)
            ->get(['sepidar_item_id', 'price_usdt'])
            ->mapWithKeys(fn (ItemUsdtPrice $row) => [(int) $row->sepidar_item_id => (float) $row->price_usdt])
            ->all();

        Flux::modal('panels.accounting.invoice.view.modal')->show();
    }

    public function sendToCustomer(): void
    {
        if (!isset($this->invoice)) {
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
