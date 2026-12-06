<?php

use App\Enums\CrmCustomerTypeEnum;
use App\Livewire\Forms\Crm\CustomerForm;
use App\Models\Crm\Customer;
use App\Models\Crm\CustomerContact;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public CustomerForm $form;

    public ?int $customerId = null;

    public string $contactName = '';

    public string $contactTitle = '';

    public ?int $editingContactId = null;

    #[On('panels.crm.customer.edit.assign-data')]
    public function assignData(int $id): void
    {
        $customer = Customer::query()->findOrFail($id);

        $this->customerId = $customer->id;
        $this->form->title = $customer->title;
        $this->form->type = $customer->type->value;
        $this->resetContactForm();

        Flux::modal('panels.crm.customer.edit.modal')->show();
    }

    #[Computed]
    public function typeOptions(): array
    {
        return CrmCustomerTypeEnum::options();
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
        $this->authorize('crm_customer_edit');

        if (! $this->customerId) {
            return;
        }

        $validated = $this->form->validate();

        Customer::query()->findOrFail($this->customerId)->update([
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : null,
            'type' => $validated['type'],
        ]);

        Cache::forget('crm.dashboard.customer_stats');
        $this->dispatch('panels.crm.customer.index.render');
        Flux::modal('panels.crm.customer.edit.modal')->close();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.customer')]));
    }

    public function saveContact(): void
    {
        $this->authorize('crm_customer_edit');

        if (! $this->customerId) {
            return;
        }

        $validated = $this->validate([
            'contactName' => ['required', 'string', 'max:255'],
            'contactTitle' => ['nullable', 'string', 'max:255'],
        ], [], [
            'contactName' => __('app.name'),
            'contactTitle' => __('app.crm_contact_title'),
        ]);

        $payload = [
            'name' => trim($validated['contactName']),
            'title' => filled($validated['contactTitle'] ?? null) ? trim($validated['contactTitle']) : null,
        ];

        if ($this->editingContactId) {
            CustomerContact::query()
                ->where('customer_id', $this->customerId)
                ->whereKey($this->editingContactId)
                ->firstOrFail()
                ->update($payload);
        } else {
            CustomerContact::query()->create([
                'customer_id' => $this->customerId,
                ...$payload,
            ]);
        }

        $this->resetContactForm();
        unset($this->contacts);
        Cache::forget('crm.dashboard.customer_stats');

        $this->dispatch('panels.crm.customer.index.render');
        Flux::toast(__('app.saved_successfully', ['name' => __('app.crm_contact')]));
    }

    public function editContact(int $id): void
    {
        $this->authorize('crm_customer_edit');

        $contact = CustomerContact::query()
            ->where('customer_id', $this->customerId)
            ->whereKey($id)
            ->firstOrFail();

        $this->editingContactId = $contact->id;
        $this->contactName = $contact->name;
        $this->contactTitle = (string) ($contact->title ?? '');
    }

    public function cancelContactEdit(): void
    {
        $this->resetContactForm();
    }

    public function deleteContact(int $id): void
    {
        $this->authorize('crm_customer_edit');

        CustomerContact::query()
            ->where('customer_id', $this->customerId)
            ->whereKey($id)
            ->firstOrFail()
            ->delete();

        if ($this->editingContactId === $id) {
            $this->resetContactForm();
        }

        unset($this->contacts);
        Cache::forget('crm.dashboard.customer_stats');
        $this->dispatch('panels.crm.customer.index.render');
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.crm_contact')]));
    }

    private function resetContactForm(): void
    {
        $this->editingContactId = null;
        $this->contactName = '';
        $this->contactTitle = '';
        $this->resetValidation(['contactName', 'contactTitle']);
    }
};
?>

<flux:modal name="panels.crm.customer.edit.modal" flyout position="right" class="md:w-[32rem]">
    <div class="space-y-6">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('app.edit_crm_customer') }}</flux:heading>
                <flux:subheading>{{ __('app.edit_crm_customer_description') }}</flux:subheading>
            </div>

            <flux:input
                wire:model="form.title"
                label="{{ __('app.title') }}"
                description="{{ __('app.crm_customer_title_optional') }}"
            />
            <flux:error name="form.title" />

            <flux:select wire:model="form.type" searchable label="{{ __('app.type') }}">
                @foreach ($this->typeOptions as $option)
                    <flux:select.option value="{{ $option['value'] }}">{{ $option['label'] }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="form.type" />

            <flux:button type="submit" variant="primary" color="orange" class="w-full">
                {{ __('app.save') }}
            </flux:button>
        </form>

        <flux:separator variant="subtle" />

        <div class="space-y-4">
            <div>
                <flux:heading size="sm">{{ __('app.crm_contacts') }}</flux:heading>
                <flux:subheading>{{ __('app.crm_contacts_description') }}</flux:subheading>
            </div>

            <div class="space-y-3">
                <flux:input wire:model="contactName" label="{{ __('app.name') }}" placeholder="{{ __('app.crm_contact_name_placeholder') }}" />
                <flux:error name="contactName" />

                <flux:input wire:model="contactTitle" label="{{ __('app.crm_contact_title') }}" placeholder="{{ __('app.crm_contact_title_placeholder') }}" />
                <flux:error name="contactTitle" />

                <div class="flex gap-2">
                    <flux:button type="button" variant="primary" color="teal" class="w-full" wire:click="saveContact">
                        {{ $editingContactId ? __('app.save') : __('app.add') }}
                    </flux:button>
                    @if ($editingContactId)
                        <flux:button type="button" variant="ghost" class="w-full" wire:click="cancelContactEdit">
                            {{ __('app.cancel') }}
                        </flux:button>
                    @endif
                </div>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('app.name') }}</flux:table.column>
                    <flux:table.column>{{ __('app.crm_contact_title') }}</flux:table.column>
                    <flux:table.column>{{ __('app.options') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->contacts as $contact)
                        <flux:table.row wire:key="crm-contact-{{ $contact->id }}">
                            <flux:table.cell>{{ $contact->name }}</flux:table.cell>
                            <flux:table.cell>{{ $contact->title ?: '—' }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap">
                                <flux:tooltip content="{{ __('app.edit') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="orange"
                                        icon="pencil"
                                        icon:variant="outline"
                                        wire:click="editContact({{ $contact->id }})"
                                    />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.delete') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="red"
                                        icon="trash"
                                        icon:variant="outline"
                                        wire:click="deleteContact({{ $contact->id }})"
                                        wire:confirm="{{ __('app.are_you_sure') }}"
                                    />
                                </flux:tooltip>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="3" class="text-center py-3">
                                {{ __('app.no_records_found') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </div>
</flux:modal>
