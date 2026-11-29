@props([
    'repair',
])

@php
    $devicePhotos = $repair->getMedia('device_photos');
    $attachments = $repair->getMedia('attachments');
@endphp

@if ($devicePhotos->isNotEmpty() || $attachments->isNotEmpty())
    <div
        class="space-y-4"
        x-data="{
            previewUrl: null,
            previewOpen: false,
            photos: @js($devicePhotos->map(fn ($media) => [
                'id' => $media->id,
                'url' => $media->getUrl(),
                'thumb' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl(),
                'name' => $media->file_name,
            ])->values()),
            currentIndex: 0,
            openPreview(index) {
                this.currentIndex = index;
                this.previewUrl = this.photos[index]?.url ?? null;
                this.previewOpen = true;
            },
            openUrl(url) {
                this.previewUrl = url;
                this.currentIndex = this.photos.findIndex((p) => p.url === url);
                this.previewOpen = true;
            },
            next() {
                if (! this.photos.length) return;
                this.currentIndex = (this.currentIndex + 1) % this.photos.length;
                this.previewUrl = this.photos[this.currentIndex].url;
            },
            prev() {
                if (! this.photos.length) return;
                this.currentIndex = (this.currentIndex - 1 + this.photos.length) % this.photos.length;
                this.previewUrl = this.photos[this.currentIndex].url;
            },
            closePreview() {
                this.previewOpen = false;
                this.previewUrl = null;
            },
        }"
    >
        @if ($devicePhotos->isNotEmpty())
            <div class="rounded-md border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="sm" level="3" class="mb-3">{{ __('app.repair_device_photos') }}</flux:heading>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4">
                    @foreach ($devicePhotos as $index => $media)
                        <button
                            type="button"
                            wire:key="gallery-device-photo-{{ $media->id }}"
                            class="block overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700"
                            @click="openPreview({{ $index }})"
                        >
                            <img
                                src="{{ $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl() }}"
                                alt="{{ $media->file_name }}"
                                class="aspect-square w-full object-cover"
                            >
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($attachments->isNotEmpty())
            <div class="rounded-md border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="sm" level="3" class="mb-3">{{ __('app.repair_attachments') }}</flux:heading>
                <div class="flex flex-col gap-2">
                    @foreach ($attachments as $media)
                        @php
                            $isImage = str_starts_with($media->mime_type ?? '', 'image/');
                        @endphp
                        <div
                            wire:key="gallery-attachment-{{ $media->id }}"
                            class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                        >
                            @if ($isImage)
                                <button type="button" class="shrink-0" @click="openUrl(@js($media->getUrl()))">
                                    <img
                                        src="{{ $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl() }}"
                                        alt=""
                                        class="size-10 rounded object-cover"
                                    >
                                </button>
                            @elseif (str_starts_with($media->mime_type ?? '', 'audio/'))
                                <flux:icon name="microphone" variant="mini" class="text-violet-600" />
                            @else
                                <flux:icon name="document" variant="mini" class="text-zinc-500" />
                            @endif
                            <div class="min-w-0 flex-1">
                                @if ($isImage)
                                    <button type="button" class="truncate font-medium hover:underline" @click="openUrl(@js($media->getUrl()))">
                                        {{ $media->file_name }}
                                    </button>
                                @else
                                    <a href="{{ $media->getUrl() }}" target="_blank" class="truncate font-medium hover:underline">
                                        {{ $media->file_name }}
                                    </a>
                                @endif
                                <div class="text-xs text-zinc-500">{{ number_format($media->size / 1024, 1) }} KB</div>
                            </div>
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
                @keydown.arrow-right.window="previewOpen && next()"
                @keydown.arrow-left.window="previewOpen && prev()"
                @click.self="closePreview()"
            >
                <div class="relative max-h-[90vh] w-full max-w-4xl overflow-hidden rounded-xl bg-white p-3 shadow-xl dark:bg-zinc-900">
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
                        class="max-h-[75vh] w-full rounded-lg object-contain"
                    >

                    <div class="mt-3 flex items-center justify-between gap-2" x-show="photos.length > 1" style="display: none;">
                        <flux:button type="button" size="sm" variant="filled" icon="chevron-right" :loading="false" @click="prev()">
                            {{ __('app.previous') }}
                        </flux:button>
                        <flux:text class="text-xs text-zinc-500">
                            <span x-text="currentIndex + 1"></span> / <span x-text="photos.length"></span>
                        </flux:text>
                        <flux:button type="button" size="sm" variant="filled" icon:trailing="chevron-left" :loading="false" @click="next()">
                            {{ __('app.next') }}
                        </flux:button>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endif
