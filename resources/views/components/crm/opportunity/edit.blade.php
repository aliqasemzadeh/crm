<?php

use App\Enums\CrmOpportunitySourceEnum;
use App\Enums\CrmOpportunityStatusEnum;
use App\Livewire\Forms\Crm\OpportunityForm;
use App\Models\Crm\CustomerContact;
use App\Models\Crm\Opportunity;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public OpportunityForm $form;

    public ?int $opportunityId = null;

    public ?int $customerId = null;

    public bool $canManageProfit = false;

    public bool $creatingContact = false;

    public string $newContactName = '';

    public string $newContactTitle = '';

    public string $newContactPhone = '';

    #[On('panels.crm.opportunity.edit.assign-data')]
    public function assignData(int $id): void
    {
        $opportunity = Opportunity::query()->findOrFail($id);

        $this->authorize('crm_opportunity_edit');

        $this->opportunityId = $opportunity->id;
        $this->customerId = $opportunity->customer_id;
        $this->canManageProfit = $opportunity->canViewProfit() || $opportunity->profit_set_by === null;

        $this->form->description = $opportunity->description;
        $this->form->source = $opportunity->source->value;
        $this->form->setad_need_number = $opportunity->setad_need_number;
        $this->form->status = $opportunity->status->value;
        $this->form->price = $opportunity->price !== null ? number_format($opportunity->price) : null;
        $this->form->profit_amount = $this->canManageProfit && $opportunity->profit_amount !== null
            ? number_format($opportunity->profit_amount)
            : null;
        $this->form->contact_id = $opportunity->contact_id;

        $this->resetNewContactForm();
        unset($this->contacts);

        Flux::modal('panels.crm.opportunity.edit.modal')->show();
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

    public function startCreatingContact(): void
    {
        $this->creatingContact = true;
        $this->form->contact_id = null;
        $this->resetValidation(['newContactName', 'newContactTitle', 'newContactPhone']);
    }

    public function cancelCreatingContact(): void
    {
        $this->resetNewContactForm();
    }

    public function save(): void
    {
        $this->authorize('crm_opportunity_edit');

        if (! $this->opportunityId) {
            return;
        }

        $opportunity = Opportunity::query()->findOrFail($this->opportunityId);

        $this->form->normalizeAmounts();
        $validated = $this->form->validate();

        $contactId = null;

        if ($this->creatingContact) {
            $contactValidated = $this->validate([
                'newContactName' => ['required', 'string', 'max:255'],
                'newContactTitle' => ['nullable', 'string', 'max:255'],
                'newContactPhone' => ['required', 'string', 'max:50'],
            ], [], [
                'newContactName' => __('app.name'),
                'newContactTitle' => __('app.crm_contact_title'),
                'newContactPhone' => __('app.crm_contact_phone'),
            ]);

            $contact = CustomerContact::query()->create([
                'customer_id' => $opportunity->customer_id,
                'name' => trim($contactValidated['newContactName']),
                'title' => filled($contactValidated['newContactTitle'] ?? null) ? trim($contactValidated['newContactTitle']) : null,
                'phone' => trim($contactValidated['newContactPhone']),
            ]);

            Cache::forget('crm.dashboard.customer_stats');
            $contactId = $contact->id;
        } elseif (! empty($validated['contact_id'])) {
            CustomerContact::query()
                ->where('customer_id', $opportunity->customer_id)
                ->whereKey($validated['contact_id'])
                ->firstOrFail();

            $contactId = (int) $validated['contact_id'];
        }

        $payload = [
            'contact_id' => $contactId,
            'description' => trim($validated['description']),
            'source' => $validated['source'],
            'setad_need_number' => filled($validated['setad_need_number'] ?? null) ? trim($validated['setad_need_number']) : null,
            'status' => $validated['status'],
            'price' => $validated['price'],
        ];

        if ($opportunity->canViewProfit() || $opportunity->profit_set_by === null) {
            $payload['profit_amount'] = $validated['profit_amount'];
        }

        $opportunity->update($payload);

        $this->resetNewContactForm();
        $this->dispatch('panels.crm.customer.view.render');
        Flux::modal('panels.crm.opportunity.edit.modal')->close();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.crm_opportunity')]));
    }

    private function resetNewContactForm(): void
    {
        $this->creatingContact = false;
        $this->newContactName = '';
        $this->newContactTitle = '';
        $this->newContactPhone = '';
        $this->resetValidation(['newContactName', 'newContactTitle', 'newContactPhone']);
    }
};
?>

<flux:modal name="panels.crm.opportunity.edit.modal" flyout position="right" class="md:w-[32rem]">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.edit_crm_opportunity') }}</flux:heading>
            <flux:subheading>{{ __('app.edit_crm_opportunity_description') }}</flux:subheading>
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

        <div class="space-y-3">
            @if ($creatingContact)
                <div class="flex items-center justify-between gap-2">
                    <flux:heading size="sm">{{ __('app.crm_contact_new') }}</flux:heading>
                    <flux:button type="button" size="sm" variant="ghost" wire:click="cancelCreatingContact">
                        {{ __('app.crm_contact_select_existing') }}
                    </flux:button>
                </div>

                <flux:input wire:model="newContactName" label="{{ __('app.name') }}" placeholder="{{ __('app.crm_contact_name_placeholder') }}" />
                <flux:error name="newContactName" />

                <flux:input wire:model="newContactTitle" label="{{ __('app.crm_contact_title') }}" placeholder="{{ __('app.crm_contact_title_placeholder') }}" />
                <flux:error name="newContactTitle" />

                <flux:input wire:model="newContactPhone" label="{{ __('app.crm_contact_phone') }}" placeholder="{{ __('app.crm_contact_phone_placeholder') }}" />
                <flux:error name="newContactPhone" />
            @else
                <div class="flex items-end gap-2">
                    <div class="min-w-0 flex-1">
                        <flux:select wire:model="form.contact_id" searchable clearable label="{{ __('app.crm_contact') }}">
                            <flux:select.option value="">{{ __('app.none') }}</flux:select.option>
                            @foreach ($this->contacts as $contact)
                                <flux:select.option value="{{ $contact->id }}">{{ $contact->displayLabel() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:tooltip content="{{ __('app.crm_contact_new') }}">
                        <flux:button
                            type="button"
                            size="sm"
                            variant="primary"
                            color="teal"
                            icon="plus"
                            icon:variant="outline"
                            wire:click="startCreatingContact"
                        />
                    </flux:tooltip>
                </div>
                <flux:error name="form.contact_id" />
            @endif
        </div>

        <flux:input
            type="text"
            inputmode="numeric"
            wire:model="form.price"
            label="{{ __('app.crm_opportunity_price') }}"
            mask:dynamic="$money($input, '.', ',', 0)"
        />
        <flux:error name="form.price" />

        @if ($canManageProfit)
            <flux:input
                type="text"
                inputmode="numeric"
                wire:model="form.profit_amount"
                label="{{ __('app.crm_opportunity_profit') }}"
                mask:dynamic="$money($input, '.', ',', 0)"
            />
            <flux:error name="form.profit_amount" />
        @else
            <flux:callout icon="lock-closed" color="zinc">
                <flux:callout.text>{{ __('app.crm_opportunity_profit_hidden') }}</flux:callout.text>
            </flux:callout>
        @endif

        <flux:button type="submit" variant="primary" color="orange" class="w-full">
            {{ __('app.save') }}
        </flux:button>
    </form>
</flux:modal>
