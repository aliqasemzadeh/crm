<?php

use App\Livewire\Forms\Crm\OpportunityActivityForm;
use App\Models\Crm\OpportunityActivity;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;
use Morilog\Jalali\Jalalian;

new class extends Component
{
    public OpportunityActivityForm $form;

    public ?int $activityId = null;

    #[On('panels.crm.opportunity.activity-edit.assign-data')]
    public function assignData(int $id): void
    {
        $activity = OpportunityActivity::query()->findOrFail($id);

        $this->authorize('crm_opportunity_edit');

        $this->activityId = $activity->id;
        $this->form->body = $activity->body;
        $this->form->due_at = $activity->due_at
            ? Jalalian::fromDateTime($activity->due_at)->format('Y/m/d')
            : '';
        $this->form->due_time = $activity->hasDueTime()
            ? $activity->due_at->format('H:i')
            : '';

        Flux::modal('panels.crm.opportunity.activity-edit.modal')->show();
    }

    public function save(): void
    {
        $this->authorize('crm_opportunity_edit');

        if (! $this->activityId) {
            return;
        }

        $validated = $this->form->validate();

        OpportunityActivity::query()->findOrFail($this->activityId)->update([
            'body' => trim($validated['body']),
            'due_at' => $this->form->dueAtCarbon(),
        ]);

        $this->dispatch('panels.crm.opportunity.view.render');
        Flux::modal('panels.crm.opportunity.activity-edit.modal')->close();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.crm_activity')]));
    }
};
?>

<flux:modal name="panels.crm.opportunity.activity-edit.modal" flyout position="right" class="md:w-[28rem]">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.edit_crm_activity') }}</flux:heading>
            <flux:subheading>{{ __('app.edit_crm_activity_description') }}</flux:subheading>
        </div>

        <flux:textarea
            wire:model="form.body"
            label="{{ __('app.crm_activity_body') }}"
            rows="5"
            placeholder="{{ __('app.crm_activity_body_placeholder') }}"
        />
        <flux:error name="form.body" />

        <x-date-select wire:model="form.due_at" :label="__('app.crm_activity_due_at')" :description="__('app.crm_activity_due_at_hint')" />
        <flux:error name="form.due_at" />

        <flux:time-picker
            wire:model="form.due_time"
            time-format="24-hour"
            interval="15"
            min="07:00"
            max="22:00"
            clearable
            label="{{ __('app.crm_activity_due_time') }}"
            description="{{ __('app.crm_activity_due_time_hint') }}"
            placeholder="{{ __('app.crm_activity_due_time_placeholder') }}"
        />
        <flux:error name="form.due_time" />

        <flux:button type="submit" variant="primary" color="orange" class="w-full">
            {{ __('app.save') }}
        </flux:button>
    </form>
</flux:modal>
