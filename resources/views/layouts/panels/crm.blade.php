<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark" dir="{{ __('app.direction') }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen bg-white dark:bg-zinc-800 antialiased">
<flux:sidebar sticky collapsible="mobile" class="panel-shell-sidebar dark:bg-zinc-900 dark:border-zinc-700">
    @include('partials.sidebar-header')

    <flux:sidebar.search placeholder="Search..." />

    <flux:sidebar.nav>
        <flux:sidebar.item icon="layout-dashboard" href="{{ route('panels.crm.dashboard.index') }}" :current="request()->routeIs('panels.crm.dashboard.*')" wire:navigate>{{ __('app.dashboard') }}</flux:sidebar.item>
        @can('crm_opportunity_index')
            <flux:sidebar.item icon="briefcase" href="{{ route('panels.crm.opportunity.index') }}" :current="request()->routeIs('panels.crm.opportunity.*')" wire:navigate>{{ __('app.crm_opportunities') }}</flux:sidebar.item>
        @endcan
        <flux:sidebar.item icon="users" href="{{ route('panels.crm.customer.index') }}" :current="request()->routeIs('panels.crm.customer.*')" wire:navigate>{{ __('app.crm_customers') }}</flux:sidebar.item>

        <flux:sidebar.group expandable heading="{{ __('app.voip') }}" class="grid" :expanded="request()->routeIs('panels.crm.call-analysis.*') || request()->routeIs('panels.crm.report.*')">
            <flux:sidebar.item icon="phone-call" href="{{ route('panels.crm.call-analysis.index') }}" :current="request()->routeIs('panels.crm.call-analysis.*')" wire:navigate>{{ __('app.call_analysis') }}</flux:sidebar.item>
            <flux:sidebar.item icon="file-text" href="{{ route('panels.crm.report.index') }}" :current="request()->routeIs('panels.crm.report.*')" wire:navigate>{{ __('app.call_report_title') }}</flux:sidebar.item>
        </flux:sidebar.group>

        <flux:sidebar.group expandable heading="{{ __('app.site_customer_relation') }}" class="grid" :expanded="request()->routeIs('panels.crm.follow-up.*') || request()->routeIs('panels.crm.return.*') || request()->routeIs('panels.crm.cash-back-rule.*') || request()->routeIs('panels.crm.cash-back-generator.*')">
            {{-- Temporarily disabled: SQL Server 2100 parameter limit on customer whereNotIn --}}
            {{-- <flux:sidebar.item icon="phone-call" href="{{ route('panels.crm.follow-up.index') }}" :current="request()->routeIs('panels.crm.follow-up.*')" wire:navigate>{{ __('app.follow_ups') }}</flux:sidebar.item> --}}
            <flux:sidebar.item icon="user-search" href="{{ route('panels.crm.return.index') }}" :current="request()->routeIs('panels.crm.return.*')" wire:navigate>{{ __('app.customer_search') }}</flux:sidebar.item>
            <flux:sidebar.item icon="badge-percent" href="{{ route('panels.crm.cash-back-rule.index') }}" :current="request()->routeIs('panels.crm.cash-back-rule.*')" wire:navigate>{{ __('app.cash_back_rules') }}</flux:sidebar.item>
            <flux:sidebar.item icon="gift" href="{{ route('panels.crm.cash-back-generator.index') }}" :current="request()->routeIs('panels.crm.cash-back-generator.*')" wire:navigate>{{ __('app.cash_back_generator') }}</flux:sidebar.item>
        </flux:sidebar.group>
    </flux:sidebar.nav>

    <flux:sidebar.spacer />

    @include('partials.panels')

    @include('partials.user-dropdown')
    @include('partials.theme-icon')
</flux:sidebar>

<flux:header class="panel-shell-header block! dark:bg-zinc-900 dark:border-zinc-700">
    @include('partials.user-navbar')
</flux:header>

<flux:main>
    {{ $slot }}
</flux:main>

@role('administrator')
<div class="fixed bottom-4 left-4 z-50">
    <flux:tooltip content="{{ __('app.route_logs.title') }}">
        <flux:button icon="history" variant="ghost" x-on:click="$dispatch('modal-show', { name: 'user-route-logs' })" />
    </flux:tooltip>
</div>
<livewire:user-route-logs />
@endrole

@include('partials.foot')
</body>
</html>
