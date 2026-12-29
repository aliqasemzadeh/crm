@props(['fetcher', 'item' => null])

<div class="flex items-center gap-1">
    @can('sales_item_view')
        <flux:tooltip content="{{ __('app.view') }}">
            <flux:button size="xs" variant="primary" color="sky" icon="eye" icon:variant="outline" href="{{ route('panels.sale.item.view', $fetcher->item_id) }}" wire:navigate />
        </flux:tooltip>
        <flux:tooltip content="{{ __('app.item_sales_stats') }}">
            <flux:button size="xs" variant="primary" color="violet" icon="chart-column" icon:variant="outline" href="{{ route('panels.sale.item.stats', $fetcher->item_id) }}" wire:navigate />
        </flux:tooltip>
    @endcan
    <flux:tooltip content="{{ __('app.fetcher_open_source') }}">
        <flux:button size="xs" variant="primary" color="zinc" icon="link" icon:variant="outline" href="{{ $fetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" />
    </flux:tooltip>
    @if ($item?->siteUrl())
        <flux:tooltip content="{{ __('app.open_setaregan_site') }}">
            <flux:button size="xs" variant="primary" color="rose" icon="external-link" icon:variant="outline" href="{{ $item->siteUrl() }}" target="_blank" rel="noopener noreferrer" />
        </flux:tooltip>
    @endif
    @can('sales_item_site_edit')
        <flux:tooltip content="{{ __('app.website_edit') }}">
            <flux:button size="xs" variant="primary" color="fuchsia" icon="globe-alt" icon:variant="outline" wire:click="$dispatch('panels.sale.item-price.edit-site.assign-data', { id: {{ (int) $fetcher->item_id }} })" />
        </flux:tooltip>
    @endcan
    @can('sales_item_fetchers')
        <flux:tooltip content="{{ __('app.fetcher_manage_item') }}">
            <flux:button size="xs" variant="primary" color="amber" icon="list-bullet" icon:variant="outline" wire:click="$dispatch('panels.sale.item-price.fetchers.assign-data', { id: {{ (int) $fetcher->item_id }} })" />
        </flux:tooltip>
    @endcan
    <flux:tooltip content="{{ __('app.fetcher_set_unit') }}">
        <flux:button size="xs" variant="primary" color="orange" icon="cog" icon:variant="outline" wire:click="editUnit({{ $fetcher->id }})" />
    </flux:tooltip>
    <flux:tooltip content="{{ __('app.fetcher_retry') }}">
        <flux:button size="xs" variant="primary" color="green" icon="play" icon:variant="outline" wire:click="retry({{ $fetcher->id }})" wire:loading.attr="disabled" />
    </flux:tooltip>
</div>
