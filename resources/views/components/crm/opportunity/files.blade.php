<?php

use App\Models\Crm\Opportunity;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public ?int $opportunityId = null;

    /** @var array<int, mixed> */
    public array $uploads = [];

    #[On('panels.crm.opportunity.files.assign-data')]
    public function assignData(int $id): void
    {
        Opportunity::query()->findOrFail($id);

        $this->authorize('crm_opportunity_edit');

        $this->opportunityId = $id;
        $this->uploads = [];
        unset($this->opportunity, $this->attachments);

        Flux::modal('panels.crm.opportunity.files.modal')->show();
    }

    #[Computed]
    public function opportunity(): ?Opportunity
    {
        if (! $this->opportunityId) {
            return null;
        }

        return Opportunity::query()->find($this->opportunityId);
    }

    #[Computed]
    public function attachments()
    {
        return $this->opportunity?->getMedia('attachments') ?? collect();
    }

    public function saveUploads(): void
    {
        $this->authorize('crm_opportunity_edit');

        if (! $this->opportunityId) {
            return;
        }

        $this->validate([
            'uploads' => ['required', 'array', 'min:1'],
            'uploads.*' => ['file', 'max:20480'],
        ], [], [
            'uploads' => __('app.crm_opportunity_files'),
            'uploads.*' => __('app.file'),
        ]);

        $opportunity = Opportunity::query()->findOrFail($this->opportunityId);

        foreach ($this->uploads as $file) {
            $opportunity
                ->addMedia($file)
                ->usingFileName($file->getClientOriginalName())
                ->toMediaCollection('attachments');
        }

        $this->uploads = [];
        unset($this->attachments, $this->opportunity);
        $this->dispatch('panels.crm.customer.view.render');
        Flux::toast(__('app.saved_successfully', ['name' => __('app.crm_opportunity_files')]));
    }

    public function removeUpload(int $index): void
    {
        if (! isset($this->uploads[$index])) {
            return;
        }

        $files = $this->uploads;
        unset($files[$index]);
        $this->uploads = array_values($files);
    }

    public function deleteMedia(int $mediaId): void
    {
        $this->authorize('crm_opportunity_edit');

        $opportunity = Opportunity::query()->findOrFail($this->opportunityId);
        $media = $opportunity->getMedia('attachments')->firstWhere('id', $mediaId);

        if (! $media) {
            return;
        }

        $media->delete();
        unset($this->attachments, $this->opportunity);
        $this->dispatch('panels.crm.customer.view.render');
        Flux::toast(__('app.deleted_successfully', ['name' => __('app.file')]));
    }
};
?>

<flux:modal name="panels.crm.opportunity.files.modal" flyout position="right" class="md:w-[32rem]">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.crm_opportunity_files') }}</flux:heading>
            <flux:subheading>{{ __('app.crm_opportunity_files_description') }}</flux:subheading>
        </div>

        <flux:file-upload wire:model="uploads" multiple>
            <flux:file-upload.dropzone
                heading="{{ __('app.drop_files_or_click_to_browse') }}"
                text="{{ __('app.crm_opportunity_files_hint') }}"
            />
        </flux:file-upload>
        <flux:error name="uploads" />
        <flux:error name="uploads.*" />

        @if (count($uploads) > 0)
            <div class="space-y-2">
                @foreach ($uploads as $index => $file)
                    <flux:file-item
                        :heading="$file->getClientOriginalName()"
                        :size="$file->getSize()"
                        wire:key="opp-upload-{{ $index }}"
                    >
                        <x-slot name="actions">
                            <flux:file-item.remove wire:click="removeUpload({{ $index }})" />
                        </x-slot>
                    </flux:file-item>
                @endforeach

                <flux:button type="button" variant="primary" color="orange" class="w-full" wire:click="saveUploads">
                    {{ __('app.save') }}
                </flux:button>
            </div>
        @endif

        <flux:separator variant="subtle" />

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('app.file') }}</flux:table.column>
                <flux:table.column>{{ __('app.options') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->attachments as $media)
                    <flux:table.row wire:key="opp-media-{{ $media->id }}">
                        <flux:table.cell>
                            <a href="{{ $media->getUrl() }}" target="_blank" class="text-sky-600 hover:underline">
                                {{ $media->file_name }}
                            </a>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:tooltip content="{{ __('app.delete') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="red"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="deleteMedia({{ $media->id }})"
                                    wire:confirm="{{ __('app.are_you_sure') }}"
                                />
                            </flux:tooltip>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="2" class="text-center py-3">
                            {{ __('app.no_records_found') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
