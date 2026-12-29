@props(['tooltip' => null])

<flux:tooltip content="{{ $tooltip ?? __('app.view') }}">
    <flux:button
        size="xs"
        variant="primary"
        color="sky"
        icon="eye"
        icon:variant="outline"
        {{ $attributes }}
    />
</flux:tooltip>
