@props(['tooltip' => null])

<flux:tooltip content="{{ $tooltip ?? __('app.delete') }}">
    <flux:button
        size="xs"
        variant="primary"
        color="red"
        icon="trash"
        icon:variant="outline"
        wire:confirm="{{ __('app.are_you_sure') }}"
        {{ $attributes }}
    />
</flux:tooltip>
