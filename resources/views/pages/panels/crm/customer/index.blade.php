<?php

use App\Models\Crm\Customer;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

return new #[Layout('layouts.panels.crm')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        $this->authorize('crm_customer_index');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[On('panels.crm.customer.index.render')]
    public function refresh(): void
    {
        unset($this->customers);
    }

    #[Computed]
    public function customers()
    {
        return Customer::query()
            ->with(['creator:id,first_name,last_name', 'lastEditor:id,first_name,last_name'])
            ->withCount('contacts')
            ->when($this->search !== '', function ($query) {
                $search = $this->search;

                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhereHas('contacts', function ($contactQuery) use ($search) {
                            $contactQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('title', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(20);
    }

    public function delete(int $id): void
    {
        $this->authorize('crm_customer_delete');

        Customer::query()->findOrFail($id)->delete();

        Cache::forget('crm.dashboard.customer_stats');
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.customer')]));
        unset($this->customers);
    }
};
?>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.crm_customers') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('app.crm_customers_description') }}</flux:subheading>
            </div>
            @can('crm_customer_create')
                <flux:modal.trigger name="panels.crm.customer.create.modal">
                    <flux:button variant="primary" color="teal" icon="users">{{ __('app.create_crm_customer') }}</flux:button>
                </flux:modal.trigger>
            @endcan
        </div>
        <flux:separator variant="subtle" />
    </div>

    <livewire:crm.customer.create :key="'crm-customer-create'" />
    <livewire:crm.customer.edit :key="'crm-customer-edit'" />
    <livewire:crm.customer.contacts :key="'crm-customer-contacts'" />
    <livewire:crm.customer.link-party :key="'crm-customer-link-party'" />

    <flux:table :paginate="$this->customers">
        <flux:table.columns sticky class="bg-white dark:bg-zinc-900">
            <flux:table.column colspan="8" class="bg-white dark:bg-zinc-900">
                <div class="flex flex-col gap-1 pe-2 items-end">
                    <flux:input
                        size="sm"
                        placeholder="{{ __('app.search_placeholder') }}"
                        wire:model.live="search"
                    />
                </div>
            </flux:table.column>
        </flux:table.columns>
        <flux:table.columns>
            <flux:table.column>{{ __('app.id') }}</flux:table.column>
            <flux:table.column>{{ __('app.title') }}</flux:table.column>
            <flux:table.column>{{ __('app.type') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_contacts') }}</flux:table.column>
            <flux:table.column>{{ __('app.party') }}</flux:table.column>
            <flux:table.column>{{ __('app.creator') }}</flux:table.column>
            <flux:table.column>{{ __('app.last_modifier') }}</flux:table.column>
            <flux:table.column>{{ __('app.options') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->customers as $customer)
                <flux:table.row :key="$customer->id">
                    <flux:table.cell>{{ $customer->id }}</flux:table.cell>
                    <flux:table.cell>{{ $customer->displayTitle() }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge color="{{ $customer->type->color() }}" size="sm">
                            {{ $customer->type->label() }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $customer->contacts_count }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($customer->party_id)
                            <flux:badge color="teal" size="sm">{{ __('app.crm_party_linked') }}</flux:badge>
                        @else
                            <flux:badge color="zinc" size="sm">{{ __('app.crm_party_not_linked') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $customer->creator?->name ?: '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $customer->lastEditor?->name ?: '—' }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">
                        @can('crm_customer_view')
                            <flux:tooltip content="{{ __('app.view') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="sky"
                                    icon="eye"
                                    icon:variant="outline"
                                    href="{{ route('panels.crm.customer.view', $customer) }}"
                                    wire:navigate
                                />
                            </flux:tooltip>
                        @endcan
                        @can('crm_customer_edit')
                            <flux:tooltip content="{{ __('app.edit') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="orange"
                                    icon="pencil"
                                    icon:variant="outline"
                                    wire:click="$dispatch('panels.crm.customer.edit.assign-data', { id: {{ $customer->id }} })"
                                />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.crm_contacts') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="teal"
                                    icon="user-group"
                                    icon:variant="outline"
                                    wire:click="$dispatch('panels.crm.customer.contacts.assign-data', { id: {{ $customer->id }} })"
                                />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.crm_link_party') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="indigo"
                                    icon="link"
                                    icon:variant="outline"
                                    wire:click="$dispatch('panels.crm.customer.link-party.assign-data', { id: {{ $customer->id }} })"
                                />
                            </flux:tooltip>
                        @endcan
                        @can('crm_customer_delete')
                            <flux:tooltip content="{{ __('app.delete') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="red"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="delete({{ $customer->id }})"
                                    wire:confirm="{{ __('app.are_you_sure') }}"
                                />
                            </flux:tooltip>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="text-center py-4">
                        {{ __('app.no_records_found') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
