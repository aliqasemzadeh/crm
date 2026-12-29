<div class="mt-2 space-y-1">
    @foreach($this->fetchers as $itemFetcher)
        <div class="flex items-center justify-between gap-2 p-1 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg border {{ $itemFetcher->isOutOfStock() ? 'border-rose-300 dark:border-rose-700' : 'border-zinc-200 dark:border-zinc-700' }}" wire:key="fetcher-card-row-{{ $itemFetcher->id }}">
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
                <flux:button size="xs" variant="ghost" href="{{ $itemFetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" class="!p-1">
                    <flux:icon.link class="w-3 h-3" />
                </flux:button>
                <flux:button size="xs" variant="ghost" wire:click="run({{ $itemFetcher->id }})" wire:loading.attr="disabled" class="!p-1">
                    <flux:icon.play class="w-3 h-3 text-green-600" />
                </flux:button>
                <flux:button size="xs" variant="ghost" wire:click="delete({{ $itemFetcher->id }})" wire:confirm="{{ __('app.are_you_sure') }}" class="!p-1">
                    <flux:icon.trash class="w-3 h-3 text-red-600" />
                </flux:button>
            </div>
        </div>
    @endforeach
</div>
