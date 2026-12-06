<?php

use App\Models\Crm\OpportunityActivity;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;
use Morilog\Jalali\Jalalian;

new class extends Component
{
    public ?int $activityId = null;

    public string $activityPreview = '';

    public string $completionNote = '';

    public bool $needsFollowUp = false;

    public string $followUpDueAt = '';

    public string $followUpDueTime = '';

    public string $followUpBody = '';

    #[On('panels.crm.opportunity.activity-complete.assign-data')]
    public function assignData(int $id): void
    {
        $activity = OpportunityActivity::query()->findOrFail($id);

        $this->authorize('crm_opportunity_edit');

        if ($activity->isCompleted()) {
            Flux::toast(__('app.crm_activity_already_completed'), variant: 'danger');

            return;
        }

        $this->activityId = $activity->id;
        $this->activityPreview = $activity->body;
        $this->completionNote = '';
        $this->needsFollowUp = false;
        $this->followUpDueAt = '';
        $this->followUpDueTime = '';
        $this->followUpBody = '';
        $this->resetValidation();

        Flux::modal('panels.crm.opportunity.activity-complete.modal')->show();
    }

    public function save(): void
    {
        $this->authorize('crm_opportunity_edit');

        if (! $this->activityId) {
            return;
        }

        $rules = [
            'completionNote' => ['required', 'string', 'min:3'],
            'needsFollowUp' => ['boolean'],
            'followUpDueAt' => ['nullable', 'string'],
            'followUpDueTime' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $time = trim((string) $value);

                    if ($time === '') {
                        return;
                    }

                    if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $matches) !== 1) {
                        $fail(__('validation.date', ['attribute' => __('app.crm_activity_due_time')]));

                        return;
                    }

                    $minutes = ((int) $matches[1] * 60) + (int) $matches[2];

                    if ($minutes < 7 * 60 || $minutes > 22 * 60) {
                        $fail(__('app.crm_activity_due_time_range'));
                    }
                },
            ],
            'followUpBody' => ['nullable', 'string', 'max:5000'],
        ];

        if ($this->needsFollowUp) {
            $rules['followUpDueAt'] = [
                'required',
                'string',
                'regex:/^\d{4}\/\d{2}\/\d{2}$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    try {
                        Jalalian::fromFormat('Y/m/d', (string) $value);
                    } catch (\Throwable) {
                        $fail(__('validation.date', ['attribute' => __('app.crm_activity_due_at')]));
                    }
                },
            ];
            $rules['followUpBody'] = ['nullable', 'string', 'min:3', 'max:5000'];
        }

        $validated = $this->validate($rules, [], [
            'completionNote' => __('app.crm_activity_completion_note'),
            'followUpDueAt' => __('app.crm_activity_due_at'),
            'followUpDueTime' => __('app.crm_activity_due_time'),
            'followUpBody' => __('app.crm_activity_follow_up_body'),
        ]);

        $activity = OpportunityActivity::query()->findOrFail($this->activityId);

        $activity->update([
            'completion_note' => trim($validated['completionNote']),
            'completed_at' => now(),
        ]);

        if ($this->needsFollowUp) {
            $followUpBody = trim((string) ($validated['followUpBody'] ?? ''));
            $dueLabel = $validated['followUpDueAt'];
            $time = trim((string) ($validated['followUpDueTime'] ?? ''));

            if ($time !== '') {
                $dueLabel .= ' '.$time;
            }

            if ($followUpBody === '') {
                $followUpBody = __('app.crm_activity_follow_up_default_body', [
                    'date' => $dueLabel,
                ]);
            }

            $dueAt = Jalalian::fromFormat('Y/m/d', $validated['followUpDueAt'])->toCarbon()->startOfDay();

            if ($time !== '' && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $matches) === 1) {
                $dueAt->setTime((int) $matches[1], (int) $matches[2], 0);
            }

            OpportunityActivity::query()->create([
                'opportunity_id' => $activity->opportunity_id,
                'body' => $followUpBody,
                'due_at' => $dueAt,
            ]);
        }

        $this->dispatch('panels.crm.opportunity.view.render');
        Flux::modal('panels.crm.opportunity.activity-complete.modal')->close();
        Flux::toast(
            $this->needsFollowUp
                ? __('app.crm_activity_completed_with_follow_up')
                : __('app.crm_activity_completed')
        );
    }
};
?>

<flux:modal name="panels.crm.opportunity.activity-complete.modal" flyout position="right" class="md:w-[28rem]">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.crm_activity_complete') }}</flux:heading>
            <flux:subheading>{{ __('app.crm_activity_complete_description') }}</flux:subheading>
        </div>

        @if ($activityPreview !== '')
            <flux:callout icon="clipboard-document-list" color="zinc">
                <flux:callout.heading>{{ __('app.crm_activity_body') }}</flux:callout.heading>
                <flux:callout.text class="whitespace-pre-wrap">{{ $activityPreview }}</flux:callout.text>
            </flux:callout>
        @endif

        <flux:textarea
            wire:model="completionNote"
            label="{{ __('app.crm_activity_completion_note') }}"
            description="{{ __('app.crm_activity_completion_note_hint') }}"
            rows="4"
            placeholder="{{ __('app.crm_activity_completion_note_placeholder') }}"
        />
        <flux:error name="completionNote" />

        <flux:field variant="inline">
            <flux:label>{{ __('app.crm_activity_needs_follow_up') }}</flux:label>
            <flux:switch wire:model.live="needsFollowUp" />
            <flux:error name="needsFollowUp" />
        </flux:field>

        @if ($needsFollowUp)
            <x-date-select
                wire:model="followUpDueAt"
                :label="__('app.crm_activity_follow_up_due_at')"
                :required="true"
            />
            <flux:error name="followUpDueAt" />

            <flux:time-picker
                wire:model="followUpDueTime"
                time-format="24-hour"
                interval="15"
                min="07:00"
                max="22:00"
                clearable
                label="{{ __('app.crm_activity_due_time') }}"
                description="{{ __('app.crm_activity_due_time_hint') }}"
                placeholder="{{ __('app.crm_activity_due_time_placeholder') }}"
            />
            <flux:error name="followUpDueTime" />

            <flux:textarea
                wire:model="followUpBody"
                label="{{ __('app.crm_activity_follow_up_body') }}"
                description="{{ __('app.crm_activity_follow_up_body_hint') }}"
                rows="3"
                placeholder="{{ __('app.crm_activity_follow_up_body_placeholder') }}"
            />
            <flux:error name="followUpBody" />
        @endif

        <flux:button type="submit" variant="primary" color="emerald" class="w-full">
            {{ __('app.save') }}
        </flux:button>
    </form>
</flux:modal>
