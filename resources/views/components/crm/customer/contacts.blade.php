<?php

use App\Models\Crm\Customer;
use App\Models\Crm\CustomerContact;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public ?int $customerId = null;

    public string $contactName = '';

    public string $contactTitle = '';

    public string $contactPhone = '';

    public ?int $editingContactId = null;

    #[On('panels.crm.customer.contacts.assign-data')]
    public function assignData(int $id): void
    {
        Customer::query()->findOrFail($id);

        $this->customerId = $id;
        $this->resetContactForm();
        unset($this->contacts, $this->customer);

        Flux::modal('panels.crm.customer.contacts.modal')->show();
    }

    #[Computed]
    public function customer(): ?Customer
    {
        if (! $this->customerId) {
            return null;
        }

        return Customer::query()->find($this->customerId);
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

    public function saveContact(): void
    {
        $this->authorize('crm_customer_edit');

        if (! $this->customerId) {
            return;
        }

        $validated = $this->validate([
            'contactName' => ['required', 'string', 'max:255'],
            'contactTitle' => ['nullable', 'string', 'max:255'],
            'contactPhone' => ['required', 'string', 'max:50'],
        ], [], [
            'contactName' => __('app.name'),
            'contactTitle' => __('app.crm_contact_title'),
            'contactPhone' => __('app.crm_contact_phone'),
        ]);

        $payload = [
            'name' => trim($validated['contactName']),
            'title' => filled($validated['contactTitle'] ?? null) ? trim($validated['contactTitle']) : null,
            'phone' => trim($validated['contactPhone']),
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
        $this->contactPhone = (string) $contact->phone;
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
        $this->contactPhone = '';
        $this->resetValidation(['contactName', 'contactTitle', 'contactPhone']);
    }
};
?>

<flux:modal name="panels.crm.customer.contacts.modal" flyout position="right" class="md:w-[32rem]">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.crm_contacts') }}</flux:heading>
            <flux:subheading>
                @if ($this->customer)
                    {{ $this->customer->displayTitle() }} —
                @endif
                {{ __('app.crm_contacts_description') }}
            </flux:subheading>
        </div>

        <div class="space-y-3">
            <flux:input wire:model="contactName" label="{{ __('app.name') }}" placeholder="{{ __('app.crm_contact_name_placeholder') }}" />
            <flux:error name="contactName" />

            <flux:input wire:model="contactTitle" label="{{ __('app.crm_contact_title') }}" placeholder="{{ __('app.crm_contact_title_placeholder') }}" />
            <flux:error name="contactTitle" />

            <flux:input wire:model="contactPhone" label="{{ __('app.crm_contact_phone') }}" placeholder="{{ __('app.crm_contact_phone_placeholder') }}" />
            <flux:error name="contactPhone" />

            <div class="flex gap-2">
                <flux:button type="button" variant="primary" color="orange" class="w-full" wire:click="saveContact">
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
                <flux:table.column>{{ __('app.crm_contact_phone') }}</flux:table.column>
                <flux:table.column>{{ __('app.options') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->contacts as $contact)
                    <flux:table.row wire:key="crm-contact-{{ $contact->id }}">
                        <flux:table.cell>{{ $contact->name }}</flux:table.cell>
                        <flux:table.cell>{{ $contact->title ?: '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $contact->phone }}</flux:table.cell>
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
                        <flux:table.cell colspan="4" class="text-center py-3">
                            {{ __('app.no_records_found') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
