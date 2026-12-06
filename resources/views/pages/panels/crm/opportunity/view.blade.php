<?php

use App\Models\Crm\Opportunity;
use App\Models\Crm\OpportunityActivity;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

return new #[Layout('layouts.panels.crm')] class extends Component
{
    use WithPagination;

    public Opportunity $opportunity;

    public function mount(Opportunity $opportunity): void
    {
        $this->authorize('crm_opportunity_view');
        $this->opportunity = $opportunity->load(['customer', 'contact', 'creator:id,first_name,last_name']);
    }

    #[On('panels.crm.opportunity.view.render')]
    public function refresh(): void
    {
        $this->opportunity->refresh();
        unset($this->activities);
    }

    #[Computed]
    public function activities()
    {
        return OpportunityActivity::query()
            ->where('opportunity_id', $this->opportunity->id)
            ->with(['creator:id,first_name,last_name'])
            ->orderByRaw('case when completed_at is null and due_at is not null then 0 else 1 end')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->paginate(20);
    }

    public function markPending(int $id): void
    {
        $this->authorize('crm_opportunity_edit');

        $activity = OpportunityActivity::query()
            ->where('opportunity_id', $this->opportunity->id)
            ->whereKey($id)
            ->firstOrFail();

        $activity->update([
            'completed_at' => null,
            'completion_note' => null,
        ]);

        unset($this->activities);
        Flux::toast(__('app.crm_activity_reopened'));
    }

    public function deleteActivity(int $id): void
    {
        $this->authorize('crm_opportunity_edit');

        OpportunityActivity::query()
            ->where('opportunity_id', $this->opportunity->id)
            ->whereKey($id)
            ->firstOrFail()
            ->delete();

        unset($this->activities);
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.crm_activity')]));
    }
};
?>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-2">
                <flux:heading size="xl" level="1">{{ __('app.crm_opportunity') }} #{{ $opportunity->id }}</flux:heading>
                <div class="flex flex-wrap gap-2">
                    <flux:badge color="{{ $opportunity->status->color() }}" size="sm">{{ $opportunity->status->label() }}</flux:badge>
                    <flux:badge color="{{ $opportunity->source->color() }}" size="sm">{{ $opportunity->source->label() }}</flux:badge>
                </div>
                <flux:subheading>
                    {{ __('app.customer') }}:
                    <a href="{{ route('panels.crm.customer.view', $opportunity->customer_id) }}" wire:navigate class="text-sky-600 hover:underline">
                        {{ $opportunity->customer?->displayTitle() }}
                    </a>
                </flux:subheading>
            </div>
            <div class="flex flex-wrap gap-2">
                <flux:button
                    href="{{ route('panels.crm.customer.view', $opportunity->customer_id) }}"
                    wire:navigate
                    variant="ghost"
                    icon="arrow-right"
                >
                    {{ __('app.back') }}
                </flux:button>
                @can('crm_opportunity_edit')
                    <flux:button
                        variant="primary"
                        color="teal"
                        icon="plus"
                        wire:click="$dispatch('panels.crm.opportunity.activity-create.assign-data', { opportunityId: {{ $opportunity->id }} })"
                    >
                        {{ __('app.create_crm_activity') }}
                    </flux:button>
                @endcan
            </div>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <livewire:crm.opportunity.activity-create :key="'activity-create-'.$opportunity->id" />
    <livewire:crm.opportunity.activity-edit :key="'activity-edit-'.$opportunity->id" />
    <livewire:crm.opportunity.activity-complete :key="'activity-complete-'.$opportunity->id" />

    <flux:card class="mb-6 space-y-3">
        <flux:heading size="sm">{{ __('app.description') }}</flux:heading>
        <flux:text class="whitespace-pre-wrap">{{ $opportunity->description }}</flux:text>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <flux:text class="text-xs text-zinc-500">{{ __('app.crm_opportunity_price') }}</flux:text>
                <flux:heading size="sm">{{ $opportunity->price !== null ? number_format($opportunity->price) : '—' }}</flux:heading>
            </div>
            <div>
                <flux:text class="text-xs text-zinc-500">{{ __('app.crm_opportunity_profit') }}</flux:text>
                <flux:heading size="sm">
                    @if ($opportunity->canViewProfit())
                        {{ $opportunity->profit_amount !== null ? number_format($opportunity->profit_amount) : '—' }}
                    @else
                        {{ __('app.crm_opportunity_profit_hidden_short') }}
                    @endif
                </flux:heading>
            </div>
            <div>
                <flux:text class="text-xs text-zinc-500">{{ __('app.crm_setad_need_number') }}</flux:text>
                <flux:heading size="sm">{{ $opportunity->setad_need_number ?: '—' }}</flux:heading>
            </div>
            <div>
                <flux:text class="text-xs text-zinc-500">{{ __('app.creator') }}</flux:text>
                <flux:heading size="sm">{{ $opportunity->creator?->name ?: '—' }}</flux:heading>
            </div>
        </div>
    </flux:card>

    <flux:heading size="lg" class="mb-3">{{ __('app.crm_activities') }}</flux:heading>

    <flux:table :paginate="$this->activities">
        <flux:table.columns>
            <flux:table.column>{{ __('app.crm_activity_body') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_activity_due_at') }}</flux:table.column>
            <flux:table.column>{{ __('app.status') }}</flux:table.column>
            <flux:table.column>{{ __('app.creator') }}</flux:table.column>
            <flux:table.column>{{ __('app.options') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->activities as $activity)
                <flux:table.row :key="$activity->id">
                    <flux:table.cell class="max-w-[28rem]">
                        <div class="whitespace-pre-wrap">{{ $activity->body }}</div>
                        @if ($activity->completion_note)
                            <div class="mt-2 rounded-md border border-emerald-200 bg-emerald-50 p-2 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100">
                                <span class="font-medium">{{ __('app.crm_activity_completion_note') }}:</span>
                                <div class="whitespace-pre-wrap">{{ $activity->completion_note }}</div>
                            </div>
                        @endif
                        <flux:text class="text-xs text-zinc-500">
                            {{ Jalalian::fromDateTime($activity->created_at)->format('Y/m/d H:i') }}
                        </flux:text>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($activity->due_at)
                            <span @class([
                                'font-medium text-red-600 dark:text-red-400' => $activity->isOverdue(),
                                'font-medium text-amber-600 dark:text-amber-400' => ! $activity->isOverdue() && $activity->isDueToday(),
                            ]) dir="ltr">
                                {{ $activity->dueAtJalaliLabel() }}
                            </span>
                        @else
                            —
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($activity->isCompleted())
                            <flux:badge color="emerald" size="sm">{{ __('app.crm_activity_status_done') }}</flux:badge>
                        @elseif ($activity->isOverdue())
                            <flux:badge color="red" size="sm">{{ __('app.crm_activity_status_overdue') }}</flux:badge>
                        @elseif ($activity->due_at)
                            <flux:badge color="amber" size="sm">{{ __('app.crm_activity_status_pending') }}</flux:badge>
                        @else
                            <flux:badge color="zinc" size="sm">{{ __('app.crm_activity_status_note') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $activity->creator?->name ?: '—' }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">
                        @can('crm_opportunity_edit')
                            <flux:tooltip content="{{ __('app.edit') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="orange"
                                    icon="pencil"
                                    icon:variant="outline"
                                    wire:click="$dispatch('panels.crm.opportunity.activity-edit.assign-data', { id: {{ $activity->id }} })"
                                />
                            </flux:tooltip>
                            @if ($activity->isCompleted())
                                <flux:tooltip content="{{ __('app.crm_activity_reopen') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="amber"
                                        icon="arrow-uturn-left"
                                        icon:variant="outline"
                                        wire:click="markPending({{ $activity->id }})"
                                    />
                                </flux:tooltip>
                            @else
                                <flux:tooltip content="{{ __('app.crm_activity_complete') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="emerald"
                                        icon="check"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.crm.opportunity.activity-complete.assign-data', { id: {{ $activity->id }} })"
                                    />
                                </flux:tooltip>
                            @endif
                            <flux:tooltip content="{{ __('app.delete') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="red"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="deleteActivity({{ $activity->id }})"
                                    wire:confirm="{{ __('app.are_you_sure') }}"
                                />
                            </flux:tooltip>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center py-4">
                        {{ __('app.no_records_found') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
