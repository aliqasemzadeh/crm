@props(['tooltip' => null])

<flux:tooltip content="{{ $tooltip ?? __('app.edit') }}">
    <flux:button
        size="xs"
        variant="primary"
        color="orange"
        icon="pencil"
        icon:variant="outline"
        {{ $attributes }}
    />
</flux:tooltip>
