<?php

use App\Models\Crm\Customer;
use App\Models\Crm\CustomerContact;
use App\Models\Crm\OpportunityActivity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.crm')] class extends Component
{
    use WithPagination;

    public const CUSTOMER_STATS_CACHE_KEY = 'crm.dashboard.customer_stats';

    /** mine|all */
    public string $reminderScope = 'mine';

    public function mount(): void
    {
        $this->authorize('crm_access_dashboard_index');
    }

    public function updatingReminderScope(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function customerStats(): array
    {
        return Cache::remember(self::CUSTOMER_STATS_CACHE_KEY, 60, function () {
            return [
                'total' => Customer::query()->count(),
                'linked' => Customer::query()->whereNotNull('party_id')->count(),
                'contacts' => CustomerContact::query()->count(),
            ];
        });
    }

    #[Computed]
    public function reminders()
    {
        return OpportunityActivity::query()
            ->pendingReminders()
            ->with([
                'creator:id,first_name,last_name',
                'opportunity:id,customer_id,description',
                'opportunity.customer:id,title',
            ])
            ->whereHas('opportunity')
            ->when($this->reminderScope === 'mine', fn ($q) => $q->mine(Auth::id()))
            ->orderBy('due_at')
            ->orderBy('id')
            ->paginate(15);
    }
};
?>

<div>
    <div class="mb-6">
        <flux:heading size="xl">{{ __('app.dashboard') }}</flux:heading>
        <flux:subheading size="lg">{{ __('app.crm_dashboard_description') }}</flux:subheading>
    </div>

    <div class="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <flux:card class="space-y-2">
            <flux:text class="text-sm text-zinc-500">{{ __('app.crm_customers') }}</flux:text>
            <flux:heading size="xl">{{ number_format($this->customerStats['total']) }}</flux:heading>
            @can('crm_customer_index')
                <flux:button
                    href="{{ route('panels.crm.customer.index') }}"
                    wire:navigate
                    size="sm"
                    variant="primary"
                    color="teal"
                    icon="users"
                    class="mt-2"
                >
                    {{ __('app.crm_customers_manage') }}
                </flux:button>
            @endcan
        </flux:card>

        <flux:card class="space-y-2">
            <flux:text class="text-sm text-zinc-500">{{ __('app.crm_party_linked') }}</flux:text>
            <flux:heading size="xl">{{ number_format($this->customerStats['linked']) }}</flux:heading>
            <flux:text class="text-xs text-zinc-500">{{ __('app.crm_dashboard_linked_hint') }}</flux:text>
        </flux:card>

        <flux:card class="space-y-2">
            <flux:text class="text-sm text-zinc-500">{{ __('app.crm_contacts') }}</flux:text>
            <flux:heading size="xl">{{ number_format($this->customerStats['contacts']) }}</flux:heading>
            <flux:text class="text-xs text-zinc-500">{{ __('app.crm_dashboard_contacts_hint') }}</flux:text>
        </flux:card>
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="lg">{{ __('app.crm_dashboard_reminders') }}</flux:heading>
            <flux:subheading>{{ __('app.crm_dashboard_reminders_description') }}</flux:subheading>
        </div>
        <flux:select wire:model.live="reminderScope" class="min-w-[12rem]">
            <flux:select.option value="mine">{{ __('app.crm_reminder_scope_mine') }}</flux:select.option>
            <flux:select.option value="all">{{ __('app.crm_reminder_scope_all') }}</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->reminders">
        <flux:table.columns>
            <flux:table.column>{{ __('app.crm_activity_due_at') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_activity_body') }}</flux:table.column>
            <flux:table.column>{{ __('app.customer') }}</flux:table.column>
            <flux:table.column>{{ __('app.crm_opportunity') }}</flux:table.column>
            <flux:table.column>{{ __('app.creator') }}</flux:table.column>
            <flux:table.column>{{ __('app.options') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->reminders as $activity)
                <flux:table.row :key="$activity->id">
                    <flux:table.cell>
                        <span @class([
                            'font-medium text-red-600 dark:text-red-400' => $activity->isOverdue(),
                            'font-medium text-amber-600 dark:text-amber-400' => ! $activity->isOverdue() && $activity->due_at?->isToday(),
                        ])>
                            {{ Jalalian::fromDateTime($activity->due_at)->format('Y/m/d') }}
                        </span>
                        @if ($activity->isOverdue())
                            <flux:badge color="red" size="sm" class="ms-1">{{ __('app.crm_activity_status_overdue') }}</flux:badge>
                        @elseif ($activity->due_at?->isToday())
                            <flux:badge color="amber" size="sm" class="ms-1">{{ __('app.today') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="max-w-[22rem]">
                        <div class="line-clamp-2 whitespace-pre-wrap">{{ $activity->body }}</div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($activity->opportunity?->customer)
                            <a
                                href="{{ route('panels.crm.customer.view', $activity->opportunity->customer_id) }}"
                                wire:navigate
                                class="text-sky-600 hover:underline"
                            >
                                {{ $activity->opportunity->customer->displayTitle() }}
                            </a>
                        @else
                            —
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="max-w-[14rem]">
                        <div class="truncate" title="{{ $activity->opportunity?->description }}">
                            {{ $activity->opportunity?->description ?: '—' }}
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $activity->creator?->name ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        @can('crm_opportunity_view')
                            <flux:tooltip content="{{ __('app.view') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="sky"
                                    icon="eye"
                                    icon:variant="outline"
                                    href="{{ route('panels.crm.opportunity.view', $activity->opportunity_id) }}"
                                    wire:navigate
                                />
                            </flux:tooltip>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center py-4">
                        {{ __('app.crm_dashboard_reminders_empty') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
