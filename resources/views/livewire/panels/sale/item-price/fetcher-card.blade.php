<div class="mt-2 space-y-1">
    @foreach($this->fetchers as $itemFetcher)
        <div class="flex items-center justify-between gap-2 p-1 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg border {{ $itemFetcher->isOutOfStock() ? 'border-rose-300 dark:border-rose-700' : 'border-zinc-200 dark:border-zinc-700' }}" wire:key="fetcher-card-row-{{ $itemFetcher->id }}-{{ $itemFetcher->updated_at?->timestamp }}">
            <div class="min-w-0 flex-1 space-y-1 overflow-hidden">
                <div class="flex min-w-0 items-center gap-2 overflow-hidden">
                    <span class="text-[10px] font-medium text-zinc-500 truncate" title="{{ $itemFetcher->fetcher }}">{{ $itemFetcher->fetcher }}</span>
                    @if ($itemFetcher->base_domain)
                        <span class="truncate text-[10px] text-zinc-400" title="{{ $itemFetcher->base_domain }}">{{ $itemFetcher->base_domain }}</span>
                    @endif
                    <span class="text-xs font-bold text-zinc-700 dark:text-zinc-300">
                        {{ $itemFetcher->crmPriceRial() !== null ? number_format($itemFetcher->crmPriceRial()).' '.__('app.rial') : '-' }}
                    </span>
                </div>
                <x-sale.fetcher.status :fetcher="$itemFetcher" />
            </div>
            <div class="flex gap-1 shrink-0">
                <flux:tooltip content="{{ __('app.fetcher_open_source') }}">
                    <flux:button size="xs" variant="primary" color="zinc" icon="link" icon:variant="outline" href="{{ $itemFetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" />
                </flux:tooltip>
                @can('sales_item_fetchers')
                    <flux:tooltip content="{{ __('app.edit') }}">
                        <flux:button size="xs" variant="primary" color="orange" icon="pencil" icon:variant="outline" wire:click="$dispatch('panels.sale.item-price.fetchers.assign-data', { id: {{ (int) $itemId }} })" />
                    </flux:tooltip>
                @endcan
                <flux:tooltip content="{{ __('app.fetcher_retry') }}">
                    <flux:button size="xs" variant="primary" color="green" icon="play" icon:variant="outline" wire:click="run({{ $itemFetcher->id }})" wire:loading.attr="disabled" />
                </flux:tooltip>
                <x-ui.action-delete wire:click="delete({{ $itemFetcher->id }})" />
            </div>
        </div>
    @endforeach
</div>
