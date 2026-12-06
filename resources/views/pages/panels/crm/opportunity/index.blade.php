<?php

use App\Enums\CrmOpportunityStatusEnum;
use App\Models\Crm\Opportunity;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

return new #[Layout('layouts.panels.crm')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $creatorId = '';

    public string $creatorSearch = '';

    public function mount(): void
    {
        $this->authorize('crm_opportunity_index');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingCreatorId(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function opportunities()
    {
        return Opportunity::query()
            ->with([
                'customer:id,title',
                'creator:id,first_name,last_name',
                'contact:id,name,title',
            ])
            ->withCount([
                'activities',
                'activities as pending_activities_count' => fn ($query) => $query->whereNull('completed_at'),
            ])
            ->when($this->search !== '', function ($query) {
                $search = $this->search;

                $query->where(function ($q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                        ->orWhere('setad_need_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($customerQuery) use ($search) {
                            $customerQuery->where('title', 'like', "%{$search}%");
                        })
                        ->orWhereHas('creator', function ($creatorQuery) use ($search) {
                            $creatorQuery->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->creatorId !== '', fn ($query) => $query->where('created_by', $this->creatorId))
            ->orderByDesc('id')
            ->paginate(20);
    }

    #[Computed]
    public function creators()
    {
        return User::query()
            ->whereIn('id', Opportunity::query()->select('created_by')->whereNotNull('created_by'))
            ->when($this->creatorSearch !== '', function ($query) {
                $search = $this->creatorSearch;

                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%");
                });
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(30)
            ->get(['id', 'first_name', 'last_name']);
    }

    #[Computed]
    public function statusOptions(): array
    {
        return CrmOpportunityStatusEnum::options();
    }
};
?>

<div>
    <div class="relative mb-6 w-full">
        <div>
            <flux:heading size="xl" level="1">{{ __('app.crm_opportunities') }}</flux:heading>
            <flux:subheading size="lg" class="mb-6">{{ __('app.crm_opportunities_description') }}</flux:subheading>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <flux:card class="panel-filter-card mb-6">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                placeholder="{{ __('app.search_placeholder') }}"
            />

            <flux:select wire:model.live="status" searchable placeholder="{{ __('app.filter_status') }}">
                <flux:select.option value="">{{ __('app.all_statuses') }}</flux:select.option>
                @foreach ($this->statusOptions as $option)
                    <flux:select.option value="{{ $option['value'] }}">{{ $option['label'] }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select
                wire:model.live="creatorId"
                variant="combobox"
                :filter="false"
                placeholder="{{ __('app.creator') }}"
            >
                <x-slot name="input">
                    <flux:select.input wire:model.live="creatorSearch" placeholder="{{ __('app.search_placeholder') }}" />
                </x-slot>
                <flux:select.option value="">{{ __('app.all') }}</flux:select.option>
                @foreach ($this->creators as $creator)
                    <flux:select.option value="{{ $creator->id }}" wire:key="creator-{{ $creator->id }}">
                        {{ $creator->name }}
                    </flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </flux:card>

    <flux:table :paginate="$this->opportunities">
        <flux:table.columns>
            <flux:table.column>{{ __('app.id') }}</flux:table.column>
            <flux:table.column>{{ __('app.customer') }}</flux:table.column>
            <flux:table.column>{{ __('app.description') }}</flux:table.column>
            <flux:table.column>{{ __('app.status') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_opportunity_source') }}</flux:table.column>
            <flux:table.column>{{ __('app.creator') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_activities') }}</flux:table.column>
            <flux:table.column>{{ __('app.created_at') }}</flux:table.column>
            <flux:table.column>{{ __('app.options') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->opportunities as $opportunity)
                <flux:table.row :key="$opportunity->id">
                    <flux:table.cell>{{ $opportunity->id }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($opportunity->customer)
                            <a
                                href="{{ route('panels.crm.customer.view', $opportunity->customer_id) }}"
                                wire:navigate
                                class="text-sky-600 hover:underline"
                            >
                                {{ $opportunity->customer->displayTitle() }}
                            </a>
                        @else
                            —
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="max-w-[20rem]">
                        <div class="line-clamp-2" title="{{ $opportunity->description }}">
                            {{ $opportunity->description }}
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge color="{{ $opportunity->status->color() }}" size="sm">
                            {{ $opportunity->status->label() }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge color="{{ $opportunity->source->color() }}" size="sm">
                            {{ $opportunity->source->label() }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $opportunity->creator?->name ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-wrap items-center gap-1">
                            <flux:badge color="zinc" size="sm">{{ $opportunity->activities_count }}</flux:badge>
                            @if ($opportunity->pending_activities_count > 0)
                                <flux:badge color="amber" size="sm">
                                    {{ $opportunity->pending_activities_count }} {{ __('app.crm_activity_status_pending') }}
                                </flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ Jalalian::fromDateTime($opportunity->created_at)->format('Y/m/d H:i') }}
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
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="9" class="py-4 text-center">
                        {{ __('app.no_records_found') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
