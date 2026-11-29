@props([
    'existing' => null,
])

<div
    class="space-y-3"
    x-data="{
        previewUrl: null,
        previewOpen: false,
        openPreview(url) {
            this.previewUrl = url;
            this.previewOpen = true;
        },
        closePreview() {
            this.previewOpen = false;
            this.previewUrl = null;
        },
    }"
>
    <flux:heading size="sm">{{ __('app.repair_device_photos') }}</flux:heading>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
        <div class="min-w-0 flex-1">
            <flux:field>
                <flux:file-upload wire:model="devicePhotos" multiple accept="image/*">
                    <flux:file-upload.dropzone
                        heading="{{ __('app.drop_files_or_click_to_browse') }}"
                        text="{{ __('app.repair_device_photos_hint') }}"
                        inline
                    />
                </flux:file-upload>
                <flux:error name="devicePhotos" />
                <flux:error name="devicePhotos.*" />
            </flux:field>
        </div>

        <div
            class="shrink-0"
            x-data="typeof window.repairCameraCapture === 'function' ? window.repairCameraCapture('devicePhotos') : { isOpen: false, error: null, open() {}, close() {}, capture() {} }"
        >
            <flux:tooltip content="{{ __('app.repair_camera') }}">
                <flux:button
                    type="button"
                    size="sm"
                    variant="primary"
                    color="cyan"
                    icon="camera"
                    :loading="false"
                    class="w-full sm:w-auto"
                    @click="open()"
                >
                    {{ __('app.repair_camera') }}
                </flux:button>
            </flux:tooltip>

            <template x-teleport="body">
                <div
                    x-show="isOpen"
                    x-cloak
                    style="display: none;"
                    class="fixed inset-0 z-[90] flex items-center justify-center bg-black/60 p-4"
                    @keydown.escape.window="isOpen && close()"
                >
                    <div class="flex w-full max-w-2xl flex-col gap-3 rounded-xl bg-white p-4 shadow-xl dark:bg-zinc-900" @click.stop>
                        <div class="flex items-center justify-between gap-2">
                            <flux:heading size="sm">{{ __('app.repair_camera') }}</flux:heading>
                            <flux:button type="button" size="xs" variant="ghost" icon="x-mark" :loading="false" @click="close()">
                                {{ __('app.close') }}
                            </flux:button>
                        </div>

                        <div
                            x-show="error"
                            x-cloak
                            style="display: none;"
                            class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300"
                            x-text="error"
                        ></div>

                        <div class="aspect-video overflow-hidden rounded-lg bg-zinc-950">
                            <video x-ref="video" playsinline autoplay muted class="h-full w-full object-contain"></video>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <flux:button
                                type="button"
                                class="w-full"
                                variant="primary"
                                color="teal"
                                icon="camera"
                                :loading="false"
                                @click="capture()"
                                x-bind:disabled="!!error"
                            >
                                {{ __('app.repair_capture_photo') }}
                            </flux:button>
                            <flux:button type="button" class="w-full" variant="filled" :loading="false" @click="close()">
                                {{ __('app.close') }}
                            </flux:button>
                        </div>

                        <flux:text class="text-xs text-zinc-500">{{ __('app.repair_camera_help') }}</flux:text>
                    </div>
                </div>
            </template>
        </div>
    </div>

    @if (count($devicePhotos))
        <div class="flex flex-col gap-2">
            @foreach ($devicePhotos as $index => $photo)
                @php
                    $isPreviewable = method_exists($photo, 'isPreviewable') ? $photo->isPreviewable() : true;
                    $previewSrc = $isPreviewable ? $photo->temporaryUrl() : null;
                @endphp
                <flux:file-item
                    :heading="$photo->getClientOriginalName()"
                    :image="$previewSrc"
                    :size="$photo->getSize()"
                    wire:key="pending-device-photo-{{ $index }}-{{ method_exists($photo, 'getFilename') ? $photo->getFilename() : $index }}"
                >
                    <x-slot name="actions">
                        @if ($previewSrc)
                            <flux:tooltip content="{{ __('app.view') }}">
                                <flux:button
                                    type="button"
                                    size="xs"
                                    variant="subtle"
                                    icon="eye"
                                    :loading="false"
                                    @click="openPreview(@js($previewSrc))"
                                />
                            </flux:tooltip>
                        @endif
                        <flux:file-item.remove wire:click="removePendingDevicePhoto({{ $index }})" />
                    </x-slot>
                </flux:file-item>
            @endforeach
        </div>
    @endif

    @if ($existing && $existing->count())
        <div class="space-y-2">
            <flux:text class="text-sm font-medium">{{ __('app.repair_saved_device_photos') }}</flux:text>
            <div class="flex flex-wrap gap-2">
                @foreach ($existing as $media)
                    @php
                        $fullUrl = $media->getUrl();
                        $thumbUrl = $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $fullUrl;
                    @endphp
                    <div
                        wire:key="existing-device-photo-{{ $media->id }}"
                        class="relative size-20 overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700"
                    >
                        <button
                            type="button"
                            class="block size-full"
                            @click="openPreview(@js($fullUrl))"
                        >
                            <img src="{{ $thumbUrl }}" alt="" class="size-full object-cover">
                        </button>
                        <button
                            type="button"
                            class="absolute end-1 top-1 rounded-full bg-zinc-900/70 p-0.5 text-white"
                            wire:click="removeExistingMedia({{ $media->id }})"
                            wire:confirm="{{ __('app.are_you_sure') }}"
                        >
                            <flux:icon name="x-mark" variant="micro" />
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <template x-teleport="body">
        <div
            x-show="previewOpen"
            x-cloak
            style="display: none;"
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/70 p-4"
            @keydown.escape.window="previewOpen && closePreview()"
            @click.self="closePreview()"
        >
            <div class="relative max-h-[90vh] max-w-4xl overflow-hidden rounded-xl bg-white p-3 shadow-xl dark:bg-zinc-900">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <flux:heading size="sm">{{ __('app.repair_device_photos') }}</flux:heading>
                    <flux:button type="button" size="xs" variant="ghost" icon="x-mark" :loading="false" @click="closePreview()">
                        {{ __('app.close') }}
                    </flux:button>
                </div>
                <img
                    x-show="previewUrl"
                    :src="previewUrl"
                    alt=""
                    class="max-h-[80vh] w-full rounded-lg object-contain"
                >
            </div>
        </div>
    </template>
</div>
