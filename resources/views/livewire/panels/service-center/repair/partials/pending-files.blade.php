@if (count($attachments))
    <div class="space-y-3">
        <div>
            <flux:text class="mb-2 text-sm font-medium">{{ __('app.repair_attachments') }}</flux:text>
            <div class="flex flex-col gap-2">
                @foreach ($attachments as $index => $file)
                    @php
                        $isImage = str_starts_with($file->getMimeType() ?? '', 'image/');
                        $previewSrc = $isImage ? $file->temporaryUrl() : null;
                    @endphp
                    <flux:file-item
                        wire:key="pending-attachment-{{ $index }}-{{ method_exists($file, 'getFilename') ? $file->getFilename() : $index }}"
                        :heading="$file->getClientOriginalName()"
                        :image="$previewSrc"
                        :size="$file->getSize()"
                    >
                        <x-slot name="actions">
                            <flux:file-item.remove wire:click="removePendingAttachment({{ $index }})" />
                        </x-slot>
                    </flux:file-item>
                @endforeach
            </div>
        </div>
    </div>
@endif

<flux:error name="attachments.*" />
