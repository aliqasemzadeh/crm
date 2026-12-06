<?php

use App\Enums\CrmOpportunitySourceEnum;
use App\Enums\CrmOpportunityStatusEnum;
use App\Livewire\Forms\Crm\OpportunityForm;
use App\Models\Crm\Customer;
use App\Models\Crm\CustomerContact;
use App\Models\Crm\Opportunity;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public OpportunityForm $form;

    public ?int $customerId = null;

    #[On('panels.crm.opportunity.create.assign-data')]
    public function assignData(int $customerId): void
    {
        Customer::query()->findOrFail($customerId);

        $this->customerId = $customerId;
        $this->form->resetDefaults();
        unset($this->contacts);

        Flux::modal('panels.crm.opportunity.create.modal')->show();
    }

    #[Computed]
    public function statusOptions(): array
    {
        return CrmOpportunityStatusEnum::options();
    }

    #[Computed]
    public function sourceOptions(): array
    {
        return CrmOpportunitySourceEnum::options();
    }

    #[Computed]
    public function contacts()
    {
        if (! $this->customerId) {
            return collect();
        }

        return CustomerContact::query()
            ->where('customer_id', $this->customerId)
            ->orderBy('id')
            ->get();
    }

    public function save(): void
    {
        $this->authorize('crm_opportunity_create');

        if (! $this->customerId) {
            return;
        }

        $this->form->normalizeAmounts();
        $validated = $this->form->validate();

        if (! empty($validated['contact_id'])) {
            CustomerContact::query()
                ->where('customer_id', $this->customerId)
                ->whereKey($validated['contact_id'])
                ->firstOrFail();
        }

        Opportunity::query()->create([
            'customer_id' => $this->customerId,
            'contact_id' => $validated['contact_id'] ?: null,
            'description' => trim($validated['description']),
            'source' => $validated['source'],
            'setad_need_number' => filled($validated['setad_need_number'] ?? null) ? trim($validated['setad_need_number']) : null,
            'status' => $validated['status'],
            'price' => $validated['price'],
            'profit_amount' => $validated['profit_amount'],
        ]);

        $this->form->resetDefaults();
        $this->dispatch('panels.crm.customer.view.render');
        Flux::modal('panels.crm.opportunity.create.modal')->close();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.crm_opportunity')]));
    }
};
?>

<flux:modal name="panels.crm.opportunity.create.modal" flyout position="right" class="md:w-[32rem]">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.create_crm_opportunity') }}</flux:heading>
            <flux:subheading>{{ __('app.create_crm_opportunity_description') }}</flux:subheading>
        </div>

        <flux:textarea wire:model="form.description" label="{{ __('app.description') }}" rows="4" />
        <flux:error name="form.description" />

        <flux:select wire:model.live="form.source" searchable label="{{ __('app.crm_opportunity_source') }}">
            @foreach ($this->sourceOptions as $option)
                <flux:select.option value="{{ $option['value'] }}">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:error name="form.source" />

        @if ($form->source === 'setad')
            <flux:input wire:model="form.setad_need_number" label="{{ __('app.crm_setad_need_number') }}" />
            <flux:error name="form.setad_need_number" />
        @endif

        <flux:select wire:model="form.status" searchable label="{{ __('app.status') }}">
            @foreach ($this->statusOptions as $option)
                <flux:select.option value="{{ $option['value'] }}">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:error name="form.status" />

        <flux:select wire:model="form.contact_id" searchable clearable label="{{ __('app.crm_contact') }}">
            <flux:select.option value="">{{ __('app.none') }}</flux:select.option>
            @foreach ($this->contacts as $contact)
                <flux:select.option value="{{ $contact->id }}">{{ $contact->displayLabel() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:error name="form.contact_id" />

        <flux:input
            type="text"
            inputmode="numeric"
            wire:model="form.price"
            label="{{ __('app.crm_opportunity_price') }}"
            mask:dynamic="$money($input, '.', ',', 0)"
        />
        <flux:error name="form.price" />

        <flux:input
            type="text"
            inputmode="numeric"
            wire:model="form.profit_amount"
            label="{{ __('app.crm_opportunity_profit') }}"
            description="{{ __('app.crm_opportunity_profit_hint') }}"
            mask:dynamic="$money($input, '.', ',', 0)"
        />
        <flux:error name="form.profit_amount" />

        <flux:button type="submit" variant="primary" color="orange" class="w-full">
            {{ __('app.save') }}
        </flux:button>
    </form>
</flux:modal>
