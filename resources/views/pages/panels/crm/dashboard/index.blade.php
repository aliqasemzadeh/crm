<?php

use App\Models\Crm\Customer;
use App\Models\Crm\CustomerContact;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.panels.crm')] class extends Component
{
    public const CUSTOMER_STATS_CACHE_KEY = 'crm.dashboard.customer_stats';

    public function mount(): void
    {
        $this->authorize('crm_access_dashboard_index');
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
};
?>

<div>
    <div class="mb-6">
        <flux:heading size="xl">{{ __('app.dashboard') }}</flux:heading>
        <flux:subheading size="lg">{{ __('app.crm_dashboard_description') }}</flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
</div>
