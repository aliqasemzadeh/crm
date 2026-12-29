<?php

use App\Livewire\Forms\Hr\DayRecordReviewAttachmentForm;
use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use App\Services\Hr\AttendanceCalculator;
use App\Services\Hr\AttendanceRangeReport;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.hr')] class extends Component
{
    use WithFileUploads;

    public ?string $dateStart = null;
    public ?string $dateEnd = null;
    public ?int $attachmentRecordId = null;
    public DayRecordReviewAttachmentForm $attachmentForm;

    public function mount(): void
    {
        if (! $this->dateStart && ! $this->dateEnd) {
            $now = Jalalian::now();
            $this->dateStart = $now->getFirstDayOfMonth()->format('Y/m/d');
            $this->dateEnd = $now->getEndDayOfMonth()->format('Y/m/d');
        }
    }

    #[Computed]
    public function rangeReport(): AttendanceRangeReport
    {
        $from = $this->dateStart
            ? Jalalian::fromFormat('Y/m/d', $this->dateStart)->toCarbon()
            : Jalalian::now()->getFirstDayOfMonth()->toCarbon();
        $to = $this->dateEnd
            ? Jalalian::fromFormat('Y/m/d', $this->dateEnd)->toCarbon()
            : Jalalian::now()->getEndDayOfMonth()->toCarbon();

        return app(AttendanceCalculator::class)->rangeForUser((int) auth()->id(), $from, $to, live: true);
    }

    #[Computed]
    public function dailyReport()
    {
        return $this->rangeReport->daysAsObjects();
    }

    #[Computed]
    public function totalHours()
    {
        return AttendanceCalculator::format($this->rangeReport->presenceMinutes);
    }

    public function pdfUrl(): string
    {
        $jalali = $this->dateStart
            ? Jalalian::fromFormat('Y/m/d', $this->dateStart)
            : Jalalian::now();

        return route('panels.hr.history.pdf', [
            'year' => $jalali->getYear(),
            'month' => $jalali->getMonth(),
        ]);
    }

    public function downloadAttachment(int $id)
    {
        $dayRecord = DayRecord::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        abort_unless(
            $dayRecord->hasAttachment() && Storage::disk('local')->exists($dayRecord->attachment_path),
            404
        );

        return Storage::disk('local')->download(
            $dayRecord->attachment_path,
            $dayRecord->attachment_name ?: basename($dayRecord->attachment_path)
        );
    }

    public function openRecordAttachmentModal(int $id): void
    {
        $record = Record::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        abort_unless($record->requiresAttachment() && $record->isPending(), 403);

        $this->attachmentRecordId = $record->id;
        $this->attachmentForm->resetForm();
        unset($this->attachmentRecord);
        Flux::modal('panels.hr.history.attachment.modal')->show();
    }

    public function saveRecordAttachment(): void
    {
        $record = Record::query()
            ->where('user_id', auth()->id())
            ->findOrFail($this->attachmentRecordId);

        abort_unless($record->requiresAttachment() && $record->isPending(), 403);

        $this->attachmentForm->validate();

        [$path, $name] = $this->attachmentForm->store((int) $record->user_id, 'hr/records');

        if ($record->attachment_path && Storage::disk('local')->exists($record->attachment_path)) {
            Storage::disk('local')->delete($record->attachment_path);
        }

        $record->update([
            'attachment_path' => $path,
            'attachment_name' => $name,
        ]);

        $this->attachmentForm->resetForm();
        $this->attachmentRecordId = null;
        unset($this->attachmentRecord, $this->rangeReport, $this->dailyReport, $this->totalHours);
        Flux::modal('panels.hr.history.attachment.modal')->close();
        Flux::toast(__('app.hr_record_attachment_uploaded'));
    }

    public function downloadRecordAttachment(int $id)
    {
        $record = Record::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        abort_unless(
            $record->hasAttachment() && Storage::disk('local')->exists($record->attachment_path),
            404
        );

        return Storage::disk('local')->download(
            $record->attachment_path,
            $record->attachment_name ?: basename($record->attachment_path)
        );
    }

    #[Computed]
    public function attachmentRecord(): ?Record
    {
        if (! $this->attachmentRecordId) {
            return null;
        }

        return Record::query()
            ->where('user_id', auth()->id())
            ->find($this->attachmentRecordId);
    }
};

?>

<x-slot name="title">
    {{ __('app.attendance_history') }}
</x-slot>
<div>
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('app.attendance_history') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('app.attendance_history_description') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    <flux:card class="mb-6">
        <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
            <div class="flex-1">
                <x-jalali-date-range wire:model.start="dateStart" wire:model.end="dateEnd" />
            </div>
            <flux:button variant="primary" color="sky" icon="file-down" icon:variant="outline" href="{{ $this->pdfUrl() }}">
                {{ __('app.hr_monthly_pdf') }}
            </flux:button>
        </div>
    </flux:card>

    @if($this->dailyReport->isNotEmpty())
        <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <flux:card class="p-4">
                <div class="text-sm text-zinc-500">{{ __('app.hr_presence_total') }}</div>
                <flux:badge color="blue" size="lg" class="mt-2">{{ $this->totalHours }}</flux:badge>
            </flux:card>
            <flux:card class="p-4">
                <div class="text-sm text-zinc-500">{{ __('app.hr_work_deficit') }}</div>
                <flux:badge color="red" size="lg" class="mt-2">{{ \App\Services\Hr\AttendanceCalculator::format($this->rangeReport->deficitMinutes) }}</flux:badge>
            </flux:card>
            <flux:card class="p-4">
                <div class="text-sm text-zinc-500">{{ __('app.hr_hourly_leave') }}</div>
                <flux:badge color="amber" size="lg" class="mt-2">{{ \App\Services\Hr\AttendanceCalculator::format($this->rangeReport->hourlyLeaveMinutes) }}</flux:badge>
            </flux:card>
            <flux:card class="p-4">
                <div class="text-sm text-zinc-500">{{ __('app.hr_hourly_mission') }}</div>
                <flux:badge color="sky" size="lg" class="mt-2">{{ \App\Services\Hr\AttendanceCalculator::format($this->rangeReport->hourlyMissionMinutes) }}</flux:badge>
            </flux:card>
            <flux:card class="p-4">
                <div class="text-sm text-zinc-500">{{ __('app.hr_daily_leave') }}</div>
                <flux:badge color="amber" size="lg" class="mt-2">{{ \App\Services\Hr\AttendanceCalculator::format($this->rangeReport->dailyLeaveMinutes) }}</flux:badge>
            </flux:card>
            <flux:card class="p-4">
                <div class="text-sm text-zinc-500">{{ __('app.hr_daily_mission') }}</div>
                <flux:badge color="cyan" size="lg" class="mt-2">{{ \App\Services\Hr\AttendanceCalculator::format($this->rangeReport->dailyMissionMinutes) }}</flux:badge>
            </flux:card>
        </div>

        @foreach($this->dailyReport as $day)
            <flux:card class="mb-3">
                <div class="flex items-center justify-between mb-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $day->jalali }}</span>
                        @if($day->is_holiday)
                            <flux:badge color="red" size="sm">{{ __('app.holiday') }}</flux:badge>
                        @endif
                        @if($day->is_odd)
                            <flux:badge color="orange" size="sm">{{ __('app.odd_records_warning') }}</flux:badge>
                        @endif
                        @if($day->day_record)
                            @if($day->day_record->type === 'leave')
                                <flux:badge color="amber" size="sm">{{ __('app.hr_day_record_type_leave') }}</flux:badge>
                            @else
                                <flux:badge color="sky" size="sm">{{ __('app.hr_day_record_type_mission') }}</flux:badge>
                            @endif
                            @if($day->day_record->status === 'pending')
                                <flux:badge color="orange" size="sm">{{ __('app.pending_approval') }}</flux:badge>
                            @elseif($day->day_record->status === 'rejected')
                                <flux:badge color="red" size="sm">{{ __('app.rejected') }}</flux:badge>
                            @else
                                <flux:badge color="green" size="sm">{{ __('app.approved') }}</flux:badge>
                            @endif
                            @if($day->day_record->hasAttachment())
                                <flux:tooltip content="{{ __('app.download') }}">
                                    <flux:button size="xs" variant="primary" color="teal" icon="download" icon:variant="outline" wire:click="downloadAttachment({{ $day->day_record->id }})" />
                                </flux:tooltip>
                            @endif
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-1">
                        <flux:badge color="sky">{{ $day->total_hours }}</flux:badge>
                        @if($day->deficit_minutes > 0)
                            <flux:badge color="red" size="sm">-{{ $day->deficit }}</flux:badge>
                        @endif
                    </div>
                </div>
                @if($day->day_record && filled($day->day_record->admin_note))
                    <p class="text-sm text-zinc-600 mb-2">{{ __('app.admin_note') }}: {{ $day->day_record->admin_note }}</p>
                @endif
                @if($day->day_record && $day->records->isEmpty())
                    <p class="text-sm text-zinc-500 mb-2">{{ __('app.hr_day_record_no_punch') }}</p>
                @endif
                @if($day->records->isNotEmpty())
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('app.type') }}</flux:table.column>
                            <flux:table.column>{{ __('app.attendance_category') }}</flux:table.column>
                            <flux:table.column>{{ __('app.time') }}</flux:table.column>
                            <flux:table.column>{{ __('app.status') }}</flux:table.column>
                            <flux:table.column>{{ __('app.attachment') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach($day->records as $record)
                                <flux:table.row :key="$record->id">
                                    <flux:table.cell>
                                        <div class="flex flex-wrap items-center gap-1">
                                            @if($record->type === 'clock_in')
                                                <flux:badge color="green">{{ __('app.clock_in') }}</flux:badge>
                                            @else
                                                <flux:badge color="red">{{ __('app.clock_out') }}</flux:badge>
                                            @endif
                                            @if($record->is_manual)
                                                <flux:badge color="zinc" size="sm">{{ __('app.manual_record') }}</flux:badge>
                                            @endif
                                        </div>
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        @if(($record->category ?? 'work') === 'leave')
                                            <flux:badge color="amber" size="sm">{{ __('app.attendance_category_leave') }}</flux:badge>
                                        @elseif(($record->category ?? 'work') === 'mission')
                                            <flux:badge color="sky" size="sm">{{ __('app.attendance_category_mission') }}</flux:badge>
                                        @else
                                            <flux:badge color="zinc" size="sm">{{ __('app.attendance_category_work') }}</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell>{{ \Morilog\Jalali\Jalalian::fromDateTime($record->recorded_at)->format('H:i:s') }}</flux:table.cell>
                                    <flux:table.cell>
                                        @if($record->status === 'approved')
                                            <flux:badge color="green" size="sm">{{ __('app.approved') }}</flux:badge>
                                        @elseif($record->status === 'rejected')
                                            <flux:badge color="red" size="sm">{{ __('app.rejected') }}</flux:badge>
                                        @else
                                            <flux:badge color="orange" size="sm">{{ __('app.pending_approval') }}</flux:badge>
                                        @endif
                                        @if(filled($record->admin_note))
                                            <div class="text-xs text-zinc-500 mt-1">{{ $record->admin_note }}</div>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        @if($record->requiresAttachment())
                                            <div class="flex flex-wrap items-center gap-1">
                                                @if($record->hasAttachment())
                                                    <flux:tooltip content="{{ __('app.download') }}">
                                                        <flux:button size="xs" variant="primary" color="teal" icon="download" icon:variant="outline" wire:click="downloadRecordAttachment({{ $record->id }})" />
                                                    </flux:tooltip>
                                                @else
                                                    <flux:badge color="red" size="sm">{{ __('app.hr_no_attachment') }}</flux:badge>
                                                @endif
                                                @if($record->isPending())
                                                    <flux:tooltip content="{{ __('app.hr_record_upload_attachment') }}">
                                                        <flux:button size="xs" variant="primary" color="amber" icon="upload" icon:variant="outline" wire:click="openRecordAttachmentModal({{ $record->id }})" />
                                                    </flux:tooltip>
                                                @endif
                                            </div>
                                        @else
                                            —
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </flux:card>
        @endforeach
    @else
        <p class="text-sm text-zinc-500">{{ __('app.no_records_today') }}</p>
    @endif

    <flux:modal name="panels.hr.history.attachment.modal" flyout position="right" class="md:w-96">
        <form wire:submit="saveRecordAttachment" class="space-y-4">
            <flux:heading size="lg">{{ __('app.hr_record_upload_attachment') }}</flux:heading>
            <flux:text>{{ __('app.hr_record_attach_before_approval') }}</flux:text>

            @if($this->attachmentRecord)
                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge color="sky" size="sm">{{ \Morilog\Jalali\Jalalian::fromDateTime($this->attachmentRecord->recorded_at)->format('Y/m/d H:i') }}</flux:badge>
                    @if($this->attachmentRecord->type === 'clock_in')
                        <flux:badge color="green" size="sm">{{ __('app.clock_in') }}</flux:badge>
                    @else
                        <flux:badge color="red" size="sm">{{ __('app.clock_out') }}</flux:badge>
                    @endif
                    @if($this->attachmentRecord->is_manual)
                        <flux:badge color="zinc" size="sm">{{ __('app.manual_record') }}</flux:badge>
                    @endif
                </div>
            @endif

            <x-hr.attachment-input
                model="attachmentForm.attachment"
                :label="__('app.hr_record_attachment')"
                :description="__('app.hr_record_attachment_required_hint')"
                :required="true"
                error="attachmentForm.attachment"
            />

            <flux:button type="submit" variant="primary" color="orange" class="w-full" wire:loading.attr="disabled" wire:target="attachmentForm.attachment,saveRecordAttachment">
                {{ __('app.save') }}
            </flux:button>
        </form>
    </flux:modal>
</div>
