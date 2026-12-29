@props(['tooltip' => null])

<flux:tooltip content="{{ $tooltip ?? __('app.print') }}">
    <flux:button
        size="xs"
        variant="primary"
        color="zinc"
        icon="printer"
        icon:variant="outline"
        {{ $attributes }}
    />
</flux:tooltip>
