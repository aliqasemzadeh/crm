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
        @can('warehouse_dashboard_index')
            <flux:sidebar.item icon="layout-dashboard" href="{{ route('panels.warehouse.dashboard.index') }}" :current="request()->routeIs('panels.warehouse.dashboard.*')" wire:navigate>{{ __('app.dashboard') }}</flux:sidebar.item>
        @endcan
        @can('warehouse_item_index')
            <flux:sidebar.item icon="package" href="{{ route('panels.warehouse.item.index') }}" :current="request()->routeIs('panels.warehouse.item.*')" wire:navigate>{{ __('app.items') }}</flux:sidebar.item>
            <flux:sidebar.item icon="calendar" href="{{ route('panels.warehouse.history.index') }}" :current="request()->routeIs('panels.warehouse.history.*')" wire:navigate>{{ __('app.warehouse_history_nav') }}</flux:sidebar.item>
        @endcan
        @can('warehouse_invoice_delivery_index')
            <flux:sidebar.item icon="package-check" href="{{ route('panels.warehouse.invoice-delivery.index') }}" :current="request()->routeIs('panels.warehouse.invoice-delivery.*')" wire:navigate>{{ __('app.warehouse_invoice_delivery_nav') }}</flux:sidebar.item>
        @endcan
        @can('warehouse_inventory_delivery_index')
            <flux:sidebar.item icon="truck" href="{{ route('panels.warehouse.invoice.index') }}" :current="request()->routeIs('panels.warehouse.invoice.*')" wire:navigate>{{ __('app.warehouse_delivery_nav') }}</flux:sidebar.item>
        @endcan
        @can('warehouse_item_day_check')
            <flux:sidebar.item icon="clipboard-check" href="{{ route('panels.warehouse.check.index') }}" :current="request()->routeIs('panels.warehouse.check.*')" wire:navigate>{{ __('app.day_check.title') }}</flux:sidebar.item>
        @endcan
        @can('warehouse_warranty_shipment_index')
            <flux:sidebar.item icon="shield" href="{{ route('panels.warehouse.warranty-shipment.index') }}" :current="request()->routeIs('panels.warehouse.warranty-shipment.*')" wire:navigate>{{ __('app.warehouse_warranty_shipment_nav') }}</flux:sidebar.item>
        @endcan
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
