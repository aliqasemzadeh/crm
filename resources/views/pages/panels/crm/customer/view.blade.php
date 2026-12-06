<?php

use App\Models\Crm\Customer;
use App\Models\Crm\Opportunity;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Tags\Tag;

return new #[Layout('layouts.panels.crm')] class extends Component
{
    use WithPagination;

    public Customer $customer;

    public string $search = '';

    public string $tagInput = '';

    public function mount(Customer $customer): void
    {
        $this->authorize('crm_customer_view');
        $this->customer = $customer;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[On('panels.crm.customer.view.render')]
    public function refresh(): void
    {
        $this->customer->refresh();
        unset($this->opportunities, $this->customerTags, $this->availableTags);
    }

    #[Computed]
    public function opportunities()
    {
        return Opportunity::query()
            ->where('customer_id', $this->customer->id)
            ->with(['contact', 'creator:id,first_name,last_name', 'profitSetter:id,first_name,last_name'])
            ->withCount(['invoiceLinks', 'media'])
            ->when($this->search !== '', function ($query) {
                $search = $this->search;
                $query->where(function ($q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                        ->orWhere('setad_need_number', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id')
            ->paginate(15);
    }

    #[Computed]
    public function customerTags()
    {
        return $this->customer->tagsWithType('crm_customer');
    }

    #[Computed]
    public function availableTags()
    {
        return Tag::withType('crm_customer')
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    public function addTag(): void
    {
        $this->authorize('crm_customer_edit');

        $name = trim($this->tagInput);

        if ($name === '') {
            return;
        }

        $this->customer->attachTag($name, 'crm_customer');
        $this->tagInput = '';
        $this->customer->unsetRelation('tags');
        unset($this->customerTags, $this->availableTags);
        Flux::toast(__('app.crm_tag_added'));
    }

    public function attachExistingTag(string $name): void
    {
        $this->authorize('crm_customer_edit');

        $name = trim($name);
        if ($name === '') {
            return;
        }

        $this->customer->attachTag($name, 'crm_customer');
        $this->customer->unsetRelation('tags');
        unset($this->customerTags, $this->availableTags);
        Flux::toast(__('app.crm_tag_added'));
    }

    public function removeTag(string $name): void
    {
        $this->authorize('crm_customer_edit');

        $this->customer->detachTag($name, 'crm_customer');
        $this->customer->unsetRelation('tags');
        unset($this->customerTags, $this->availableTags);
        Flux::toast(__('app.crm_tag_removed'));
    }

    public function deleteOpportunity(int $id): void
    {
        $this->authorize('crm_opportunity_delete');

        Opportunity::query()
            ->where('customer_id', $this->customer->id)
            ->whereKey($id)
            ->firstOrFail()
            ->delete();

        unset($this->opportunities);
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.crm_opportunity')]));
    }
};
?>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ $customer->displayTitle() }}</flux:heading>
                <flux:subheading size="lg" class="mb-2">
                    <flux:badge color="{{ $customer->type->color() }}" size="sm">{{ $customer->type->label() }}</flux:badge>
                    @if ($customer->party_id)
                        <flux:badge color="teal" size="sm" class="ms-1">{{ __('app.crm_party_linked') }}</flux:badge>
                    @endif
                </flux:subheading>
            </div>
            <div class="flex flex-wrap gap-2">
                <flux:button
                    href="{{ route('panels.crm.customer.index') }}"
                    wire:navigate
                    variant="ghost"
                    icon="arrow-right"
                >
                    {{ __('app.back') }}
                </flux:button>
                @can('crm_opportunity_create')
                    <flux:button
                        variant="primary"
                        color="teal"
                        icon="plus"
                        wire:click="$dispatch('panels.crm.opportunity.create.assign-data', { customerId: {{ $customer->id }} })"
                    >
                        {{ __('app.create_crm_opportunity') }}
                    </flux:button>
                @endcan
            </div>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <livewire:crm.opportunity.create :key="'opp-create-'.$customer->id" />
    <livewire:crm.opportunity.edit :key="'opp-edit-'.$customer->id" />
    <livewire:crm.opportunity.files :key="'opp-files-'.$customer->id" />
    <livewire:crm.opportunity.invoices :key="'opp-invoices-'.$customer->id" />

    <div class="mb-6 space-y-3">
        <flux:heading size="sm">{{ __('app.crm_customer_tags') }}</flux:heading>
        <div class="flex flex-wrap gap-2">
            @forelse ($this->customerTags as $tag)
                <flux:badge color="violet" size="sm" wire:key="customer-tag-{{ $tag->id }}">
                    {{ $tag->name }}
                    @can('crm_customer_edit')
                        <button
                            type="button"
                            class="ms-1 opacity-70 hover:opacity-100"
                            wire:click="removeTag({{ \Illuminate\Support\Js::from($tag->name) }})"
                        >×</button>
                    @endcan
                </flux:badge>
            @empty
                <flux:text class="text-sm text-zinc-500">{{ __('app.crm_customer_tags_empty') }}</flux:text>
            @endforelse
        </div>

        @can('crm_customer_edit')
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
                <div class="grow">
                    <flux:input
                        wire:model="tagInput"
                        label="{{ __('app.crm_add_tag') }}"
                        placeholder="{{ __('app.crm_tag_placeholder') }}"
                        wire:keydown.enter.prevent="addTag"
                    />
                </div>
                <flux:button type="button" variant="primary" color="violet" wire:click="addTag">
                    {{ __('app.add') }}
                </flux:button>
            </div>

            @if ($this->availableTags->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    @foreach ($this->availableTags as $tag)
                        @if (! $this->customerTags->contains('id', $tag->id))
                            <flux:button
                                size="xs"
                                variant="ghost"
                                wire:key="available-tag-{{ $tag->id }}"
                                wire:click="attachExistingTag({{ \Illuminate\Support\Js::from($tag->name) }})"
                            >
                                + {{ $tag->name }}
                            </flux:button>
                        @endif
                    @endforeach
                </div>
            @endif
        @endcan
    </div>

    <flux:heading size="lg" class="mb-3">{{ __('app.crm_opportunities') }}</flux:heading>

    <flux:table :paginate="$this->opportunities">
        <flux:table.columns sticky class="bg-white dark:bg-zinc-900">
            <flux:table.column colspan="8" class="bg-white dark:bg-zinc-900">
                <div class="flex justify-end pe-2">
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
            <flux:table.column>{{ __('app.description') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_opportunity_source') }}</flux:table.column>
            <flux:table.column>{{ __('app.status') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_opportunity_price') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_opportunity_profit') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_opportunity_links') }}</flux:table.column>
            <flux:table.column>{{ __('app.options') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->opportunities as $opportunity)
                <flux:table.row :key="$opportunity->id">
                    <flux:table.cell>{{ $opportunity->id }}</flux:table.cell>
                    <flux:table.cell class="max-w-[18rem]">
                        <div class="truncate" title="{{ $opportunity->description }}">{{ $opportunity->description }}</div>
                        @if ($opportunity->setad_need_number)
                            <flux:text class="text-xs text-zinc-500">
                                {{ __('app.crm_setad_need_number') }}: {{ $opportunity->setad_need_number }}
                            </flux:text>
                        @endif
                        @if ($opportunity->contact)
                            <flux:text class="text-xs text-zinc-500">{{ $opportunity->contact->displayLabel() }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge color="{{ $opportunity->source->color() }}" size="sm">{{ $opportunity->source->label() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge color="{{ $opportunity->status->color() }}" size="sm">{{ $opportunity->status->label() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $opportunity->price !== null ? number_format($opportunity->price) : '—' }}
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($opportunity->canViewProfit())
                            {{ $opportunity->profit_amount !== null ? number_format($opportunity->profit_amount) : '—' }}
                        @else
                            <flux:badge color="zinc" size="sm">{{ __('app.crm_opportunity_profit_hidden_short') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap text-xs">
                        {{ __('app.files') }}: {{ $opportunity->media_count }}
                        ·
                        {{ __('app.invoices') }}: {{ $opportunity->invoice_links_count }}
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">
                        @can('crm_opportunity_view')
                            <flux:tooltip content="{{ __('app.view') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="sky"
                                    icon="eye"
                                    icon:variant="outline"
                                    href="{{ route('panels.crm.opportunity.view', $opportunity) }}"
                                    wire:navigate
                                />
                            </flux:tooltip>
                        @endcan
                        @can('crm_opportunity_edit')
                            <flux:tooltip content="{{ __('app.edit') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="orange"
                                    icon="pencil"
                                    icon:variant="outline"
                                    wire:click="$dispatch('panels.crm.opportunity.edit.assign-data', { id: {{ $opportunity->id }} })"
                                />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.crm_opportunity_files') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="cyan"
                                    icon="paper-clip"
                                    icon:variant="outline"
                                    wire:click="$dispatch('panels.crm.opportunity.files.assign-data', { id: {{ $opportunity->id }} })"
                                />
                            </flux:tooltip>
                            <flux:tooltip content="{{ __('app.crm_opportunity_invoices') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="indigo"
                                    icon="document-text"
                                    icon:variant="outline"
                                    wire:click="$dispatch('panels.crm.opportunity.invoices.assign-data', { id: {{ $opportunity->id }} })"
                                />
                            </flux:tooltip>
                        @endcan
                        @can('crm_opportunity_delete')
                            <flux:tooltip content="{{ __('app.delete') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="red"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="deleteOpportunity({{ $opportunity->id }})"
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
