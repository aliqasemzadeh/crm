@props(['tooltip' => null])

<flux:tooltip content="{{ $tooltip ?? __('app.get_price') }}">
    <flux:button
        size="xs"
        variant="primary"
        color="yellow"
        icon="list"
        icon:variant="outline"
        {{ $attributes }}
    />
</flux:tooltip>
