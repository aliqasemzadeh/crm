@props(['fetcher'])

@if ($fetcher->isOutOfStock())
    <div class="flex flex-wrap items-center gap-1">
        <flux:badge color="rose" size="sm">{{ __('app.out_of_stock') }}</flux:badge>
        <span class="text-xs text-rose-600 dark:text-rose-400">{{ $fetcher->sourceOutOfStockLabel() }}</span>
    </div>
@elseif ($fetcher->message)
    <span class="text-xs text-red-600 dark:text-red-400">{{ $fetcher->message }}</span>
@endif
