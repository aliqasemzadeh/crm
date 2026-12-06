<?php

use App\Models\Crm\Customer;
use App\Models\Sepidar\GNR\Party;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public ?int $customerId = null;

    public string $partySearch = '';

    public ?int $selectedPartyId = null;

    #[On('panels.crm.customer.link-party.assign-data')]
    public function assignData(int $id): void
    {
        $customer = Customer::query()->findOrFail($id);

        $this->customerId = $customer->id;
        $this->selectedPartyId = $customer->party_id;
        $this->partySearch = '';
        unset($this->parties, $this->selectedParty, $this->customer, $this->phones);

        Flux::modal('panels.crm.customer.link-party.modal')->show();
    }

    public function updatedSelectedPartyId(): void
    {
        unset($this->selectedParty, $this->phones);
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
    public function parties()
    {
        $term = trim($this->partySearch);

        if (Str::length($term) < 2) {
            return collect();
        }

        return Party::query()
            ->select(['PartyId', 'Name', 'LastName', 'Name_En', 'LastName_En'])
            ->where(function ($q) use ($term) {
                $q->where('Name', 'like', '%'.$term.'%')
                    ->orWhere('LastName', 'like', '%'.$term.'%')
                    ->orWhere('Name_En', 'like', '%'.$term.'%')
                    ->orWhere('LastName_En', 'like', '%'.$term.'%')
                    ->orWhereRaw("(ISNULL([Name], '') + ' ' + ISNULL([LastName], '')) LIKE ?", ['%'.$term.'%']);
            })
            ->orderBy('PartyId')
            ->limit(25)
            ->get();
    }

    #[Computed]
    public function selectedParty(): ?Party
    {
        if ($this->selectedPartyId === null) {
            return null;
        }

        return Party::query()
            ->select(['PartyId', 'Name', 'LastName', 'Name_En', 'LastName_En'])
            ->find($this->selectedPartyId);
    }

    #[Computed]
    public function phones()
    {
        $linkedPartyId = $this->customer?->party_id;

        if (! $linkedPartyId) {
            return collect();
        }

        $party = Party::query()->find($linkedPartyId);

        if (! $party) {
            return collect();
        }

        return $party->phones()
            ->select(['PartyPhoneId', 'PartyRef', 'Phone', 'Type', 'IsMain'])
            ->orderByDesc('IsMain')
            ->orderBy('PartyPhoneId')
            ->get();
    }

    public function save(): void
    {
        $this->authorize('crm_customer_edit');

        if (! $this->customerId) {
            return;
        }

        $this->validate([
            'selectedPartyId' => ['required', 'integer'],
        ], [], [
            'selectedPartyId' => __('app.party'),
        ]);

        $partyExists = Party::query()->whereKey($this->selectedPartyId)->exists();

        if (! $partyExists) {
            Flux::toast(__('app.crm_party_not_found'), variant: 'danger');

            return;
        }

        Customer::query()->findOrFail($this->customerId)->update([
            'party_id' => $this->selectedPartyId,
        ]);

        unset($this->customer, $this->selectedParty, $this->phones);
        Cache::forget('crm.dashboard.customer_stats');
        $this->dispatch('panels.crm.customer.index.render');
        Flux::toast(__('app.crm_party_linked_successfully'));
    }

    public function unlink(): void
    {
        $this->authorize('crm_customer_edit');

        if (! $this->customerId) {
            return;
        }

        Customer::query()->findOrFail($this->customerId)->update([
            'party_id' => null,
        ]);

        $this->selectedPartyId = null;
        unset($this->selectedParty, $this->customer, $this->phones);
        Cache::forget('crm.dashboard.customer_stats');

        $this->dispatch('panels.crm.customer.index.render');
        Flux::toast(__('app.crm_party_unlinked_successfully'));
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

<flux:modal name="panels.crm.customer.link-party.modal" flyout position="right" class="md:w-[32rem]">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.crm_link_party') }}</flux:heading>
            <flux:subheading>{{ __('app.crm_link_party_description') }}</flux:subheading>
        </div>

        @if ($this->customer)
            <flux:text>
                {{ __('app.customer') }}:
                <span class="font-medium">{{ $this->customer->displayTitle() }}</span>
            </flux:text>
        @endif

        @if ($this->selectedParty)
            <flux:callout icon="link" color="teal">
                <flux:callout.heading>{{ __('app.crm_current_party') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ $this->partyDisplayName($this->selectedParty) }}
                    (#{{ $this->selectedParty->PartyId }})
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="space-y-2">
            <flux:text size="sm" weight="medium">{{ __('app.party') }}</flux:text>
            <flux:select
                wire:model.live="selectedPartyId"
                variant="combobox"
                :filter="false"
                empty="app.search_party_no_results"
                :placeholder="__('app.search_in_customers')"
            >
                <x-slot name="input">
                    <flux:select.input wire:model.live.debounce.400ms="partySearch" />
                </x-slot>

                @foreach ($this->parties as $party)
                    @php
                        $displayName = $this->partyDisplayName($party);
                    @endphp
                    <flux:select.option
                        value="{{ $party->PartyId }}"
                        display="{{ $displayName }}"
                        wire:key="crm-party-option-{{ $party->PartyId }}"
                    >
                        <div class="flex flex-col">
                            <span class="text-sm">{{ $displayName }}</span>
                            <span class="text-[10px] text-zinc-400">PartyId #{{ $party->PartyId }}</span>
                        </div>
                    </flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="selectedPartyId" />
        </div>

        <flux:button type="button" variant="primary" color="orange" class="w-full" wire:click="save">
            {{ __('app.save') }}
        </flux:button>

        @if ($this->customer?->party_id)
            <flux:button
                type="button"
                variant="primary"
                color="red"
                class="w-full"
                wire:click="unlink"
                wire:confirm="{{ __('app.are_you_sure') }}"
            >
                {{ __('app.crm_unlink_party') }}
            </flux:button>

            <flux:separator variant="subtle" />

            <div class="space-y-3">
                <div>
                    <flux:heading size="sm">{{ __('app.phones') }}</flux:heading>
                    <flux:subheading>{{ __('app.crm_party_phones_hint') }}</flux:subheading>
                </div>

                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('app.phone') }}</flux:table.column>
                        <flux:table.column>{{ __('app.type') }}</flux:table.column>
                        <flux:table.column>{{ __('app.crm_phone_is_main') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($this->phones as $phone)
                            <flux:table.row wire:key="crm-link-party-phone-{{ $phone->PartyPhoneId }}">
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
                                <flux:table.cell colspan="3" class="text-center py-3">
                                    {{ __('app.no_records_found') }}
                                </flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>
        @endif
    </div>
</flux:modal>
