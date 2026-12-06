<?php

use App\Models\Crm\Opportunity;
use App\Models\Crm\OpportunityInvoice;
use App\Models\Sepidar\SLS\Invoice;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public ?int $opportunityId = null;

    public string $invoiceNumber = '';

    #[On('panels.crm.opportunity.invoices.assign-data')]
    public function assignData(int $id): void
    {
        Opportunity::query()->findOrFail($id);

        $this->authorize('crm_opportunity_edit');

        $this->opportunityId = $id;
        $this->invoiceNumber = '';
        unset($this->links, $this->opportunity);

        Flux::modal('panels.crm.opportunity.invoices.modal')->show();
    }

    #[Computed]
    public function opportunity(): ?Opportunity
    {
        if (! $this->opportunityId) {
            return null;
        }

        return Opportunity::query()->find($this->opportunityId);
    }

    #[Computed]
    public function links()
    {
        if (! $this->opportunityId) {
            return collect();
        }

        return OpportunityInvoice::query()
            ->where('opportunity_id', $this->opportunityId)
            ->orderByDesc('id')
            ->get();
    }

    public function attach(): void
    {
        $this->authorize('crm_opportunity_edit');

        if (! $this->opportunityId) {
            return;
        }

        $validated = $this->validate([
            'invoiceNumber' => ['required', 'string', 'max:50'],
        ], [], [
            'invoiceNumber' => __('app.invoice_number'),
        ]);

        $number = trim($validated['invoiceNumber']);

        $invoice = Invoice::query()
            ->select(['InvoiceId', 'Number'])
            ->where('Number', $number)
            ->first();

        if (! $invoice) {
            Flux::toast(__('app.crm_opportunity_invoice_not_found'), variant: 'danger');

            return;
        }

        $exists = OpportunityInvoice::query()
            ->where('opportunity_id', $this->opportunityId)
            ->where('invoice_id', $invoice->InvoiceId)
            ->exists();

        if ($exists) {
            Flux::toast(__('app.crm_opportunity_invoice_already_linked'), variant: 'danger');

            return;
        }

        OpportunityInvoice::query()->create([
            'opportunity_id' => $this->opportunityId,
            'invoice_id' => (int) $invoice->InvoiceId,
            'invoice_number' => (string) $invoice->Number,
        ]);

        $this->invoiceNumber = '';
        unset($this->links);
        $this->dispatch('panels.crm.customer.view.render');
        Flux::toast(__('app.crm_opportunity_invoice_linked'));
    }

    public function detach(int $linkId): void
    {
        $this->authorize('crm_opportunity_edit');

        OpportunityInvoice::query()
            ->where('opportunity_id', $this->opportunityId)
            ->whereKey($linkId)
            ->firstOrFail()
            ->delete();

        unset($this->links);
        $this->dispatch('panels.crm.customer.view.render');
        Flux::toast(__('app.crm_opportunity_invoice_unlinked'));
    }
};
?>

<flux:modal name="panels.crm.opportunity.invoices.modal" flyout position="right" class="md:w-[32rem]">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.crm_opportunity_invoices') }}</flux:heading>
            <flux:subheading>{{ __('app.crm_opportunity_invoices_description') }}</flux:subheading>
        </div>

        <div class="space-y-3">
            <flux:input
                wire:model="invoiceNumber"
                label="{{ __('app.invoice_number') }}"
                placeholder="{{ __('app.crm_opportunity_invoice_number_placeholder') }}"
                dir="ltr"
            />
            <flux:error name="invoiceNumber" />

            <flux:button type="button" variant="primary" color="teal" class="w-full" wire:click="attach">
                {{ __('app.add') }}
            </flux:button>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('app.invoice_number') }}</flux:table.column>
                <flux:table.column>{{ __('app.options') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->links as $link)
                    <flux:table.row wire:key="opp-invoice-{{ $link->id }}">
                        <flux:table.cell>
                            @can('sales_invoice_view')
                                <a
                                    href="{{ route('panels.sale.invoice.view', $link->invoice_id) }}"
                                    wire:navigate
                                    class="text-sky-600 hover:underline"
                                    dir="ltr"
                                >
                                    {{ $link->invoice_number }}
                                </a>
                            @else
                                <span dir="ltr">{{ $link->invoice_number }}</span>
                            @endcan
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:tooltip content="{{ __('app.delete') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="red"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="detach({{ $link->id }})"
                                    wire:confirm="{{ __('app.are_you_sure') }}"
                                />
                            </flux:tooltip>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="2" class="text-center py-3">
                            {{ __('app.no_records_found') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
