<?php

use App\Models\Crm\Customer;
use App\Models\Sepidar\GNR\Party;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public ?int $customerId = null;

    #[On('panels.crm.customer.party-phones.assign-data')]
    public function assignData(int $id): void
    {
        $customer = Customer::query()->findOrFail($id);

        if (! $customer->party_id) {
            Flux::toast(__('app.crm_customer_not_linked_to_party'), variant: 'danger');

            return;
        }

        $this->customerId = $customer->id;
        unset($this->customer, $this->party, $this->phones);

        Flux::modal('panels.crm.customer.party-phones.modal')->show();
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
    public function party(): ?Party
    {
        $partyId = $this->customer?->party_id;

        if (! $partyId) {
            return null;
        }

        return Party::query()
            ->select(['PartyId', 'Name', 'LastName'])
            ->find($partyId);
    }

    #[Computed]
    public function phones()
    {
        if (! $this->party) {
            return collect();
        }

        return $this->party->phones()
            ->select(['PartyPhoneId', 'PartyRef', 'Phone', 'Type', 'IsMain'])
            ->orderByDesc('IsMain')
            ->orderBy('PartyPhoneId')
            ->get();
    }

    public function partyDisplayName(?Party $party): string
    {
        if (! $party) {
            return '';
        }

        return trim(trim((string) ($party->Name ?? '')).' '.trim((string) ($party->LastName ?? '')));
    }

    public function phoneTypeLabel(int $type): string
    {
        return match ($type) {
            1 => __('app.mobile'),
            2 => __('app.phone'),
            default => __('app.type'),
        };
    }
};
?>

<flux:modal name="panels.crm.customer.party-phones.modal" flyout position="right" class="md:w-[28rem]">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.phones') }}</flux:heading>
            <flux:subheading>
                {{ $this->customer?->displayTitle() }}
                @if ($this->party)
                    — {{ $this->partyDisplayName($this->party) }}
                @endif
            </flux:subheading>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('app.phone') }}</flux:table.column>
                <flux:table.column>{{ __('app.type') }}</flux:table.column>
                <flux:table.column>{{ __('app.crm_phone_is_main') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->phones as $phone)
                    <flux:table.row wire:key="crm-party-phone-{{ $phone->PartyPhoneId }}">
                        <flux:table.cell dir="ltr">{{ $phone->Phone }}</flux:table.cell>
                        <flux:table.cell>{{ $this->phoneTypeLabel((int) $phone->Type) }}</flux:table.cell>
                        <flux:table.cell>
                            @if ((int) $phone->IsMain === 1)
                                <flux:badge color="teal" size="sm">{{ __('app.yes') }}</flux:badge>
                            @else
                                <flux:badge color="zinc" size="sm">{{ __('app.no') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="3" class="text-center py-4">
                            {{ __('app.no_records_found') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
