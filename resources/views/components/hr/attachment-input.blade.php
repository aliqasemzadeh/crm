@props([
    'model',
    'label' => null,
    'description' => null,
    'required' => false,
    'error' => null,
])

@php
    $errorName = $error ?: $model;
    $cameraId = 'hr-attachment-camera-'.str_replace(['.', '[', ']'], '-', $model).'-'.uniqid();
@endphp

<div {{ $attributes->class('space-y-2') }} x-data>
    @if($label)
        <flux:label>
            {{ $label }}
            @unless($required)
                <span class="text-zinc-400">({{ __('app.optional') }})</span>
            @endunless
        </flux:label>
    @endif

    @if($description)
        <flux:text class="text-xs text-zinc-500">{{ $description }}</flux:text>
    @endif

    <div class="flex flex-col gap-2 sm:flex-row">
        <input
            id="{{ $cameraId }}"
            type="file"
            accept="image/*"
            capture="environment"
            wire:model="{{ $model }}"
            class="hidden"
            x-ref="camera"
        >

        <flux:button
            type="button"
            variant="primary"
            color="cyan"
            icon="camera"
            class="w-full sm:w-auto"
            x-on:click="$refs.camera.click()"
        >
            {{ __('app.hr_attachment_camera') }}
        </flux:button>

        <div class="min-w-0 flex-1">
            <flux:input
                type="file"
                wire:model="{{ $model }}"
                accept=".jpg,.jpeg,.png,.webp,.pdf"
                :required="$required"
            />
        </div>
    </div>

    <div wire:loading wire:target="{{ $model }}" class="text-xs text-zinc-500">{{ __('app.uploading') }}</div>
    <flux:error name="{{ $errorName }}" />
</div>
