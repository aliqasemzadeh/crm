<?php

use App\Livewire\Forms\Hr\DayRecordReviewAttachmentForm;
use App\Models\Calender\Day;
use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use App\Services\Hr\AttendanceHoursCalculator;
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

    #[Computed]
    public function records()
    {
        $query = Record::where('user_id', auth()->id())
            ->with('device')
            ->orderBy('recorded_at');

        if ($this->dateStart) {
            $startGregorian = Jalalian::fromFormat('Y/m/d', $this->dateStart)->toCarbon()->startOfDay();
            $query->where('recorded_at', '>=', $startGregorian);
        }
        if ($this->dateEnd) {
            $endGregorian = Jalalian::fromFormat('Y/m/d', $this->dateEnd)->toCarbon()->endOfDay();
            $query->where('recorded_at', '<=', $endGregorian);
        }

        return $query->get();
    }

    #[Computed]
    public function dayRecords()
    {
        $query = DayRecord::query()
            ->where('user_id', auth()->id())
            ->whereIn('status', [DayRecord::STATUS_PENDING, DayRecord::STATUS_APPROVED, DayRecord::STATUS_REJECTED]);

        if ($this->dateStart) {
            $startGregorian = Jalalian::fromFormat('Y/m/d', $this->dateStart)->toCarbon()->startOfDay();
            $query->whereDate('date', '>=', $startGregorian);
        }
        if ($this->dateEnd) {
            $endGregorian = Jalalian::fromFormat('Y/m/d', $this->dateEnd)->toCarbon()->endOfDay();
            $query->whereDate('date', '<=', $endGregorian);
        }

        return $query->get()->keyBy(fn (DayRecord $r) => $r->date->toDateString());
    }

    #[Computed]
    public function dailyReport()
    {
        $records = $this->records;
        $dayRecords = $this->dayRecords;

        if ($records->isEmpty() && $dayRecords->isEmpty()) {
            return collect();
        }

        $dates = $records
            ->map(fn ($r) => $r->recorded_at->toDateString())
            ->merge($dayRecords->keys())
            ->unique()
            ->sort()
            ->values();

        $grouped = $records->groupBy(fn ($r) => $r->recorded_at->toDateString());

        return $dates->mapWithKeys(function ($date) use ($grouped, $dayRecords) {
            $dayPunchRecords = $grouped->get($date, collect());
            $dayRecord = $dayRecords->get($date);
            $carbon = \Carbon\Carbon::parse($date);
            $jalali = Jalalian::fromCarbon($carbon)->format('Y/m/d');
            $isHoliday = Day::isNonWorkingDay($carbon);
            $isOdd = $dayPunchRecords->isNotEmpty() && $dayPunchRecords->count() % 2 !== 0;

            $sorted = $dayPunchRecords->sortBy('recorded_at')->values();
            $hoursCalculator = app(AttendanceHoursCalculator::class);
            $totalMinutes = $hoursCalculator->workMinutes($dayPunchRecords);

            return [$date => (object) [
                'date' => $date,
                'jalali' => $jalali,
                'is_holiday' => $isHoliday,
                'is_odd' => $isOdd,
                'records' => $sorted,
                'day_record' => $dayRecord,
                'total_hours' => $hoursCalculator->format($totalMinutes),
                'total_minutes' => $totalMinutes,
            ]];
        });
    }

    #[Computed]
    public function totalHours()
    {
        return app(AttendanceHoursCalculator::class)->format((int) $this->dailyReport->sum('total_minutes'));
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
        unset($this->attachmentRecord, $this->records, $this->dailyReport, $this->totalHours);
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
        <x-jalali-date-range wire:model.start="dateStart" wire:model.end="dateEnd" />
    </flux:card>

    @if($this->dailyReport->isNotEmpty())
        <flux:card class="mb-4">
            <div class="flex justify-between items-center">
                <span class="font-bold">{{ __('app.total_hours') }}:</span>
                <flux:badge color="blue" size="lg">{{ $this->totalHours }}</flux:badge>
            </div>
        </flux:card>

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
                                <flux:button size="xs" variant="subtle" icon="paper-clip" wire:click="downloadAttachment({{ $day->day_record->id }})">{{ __('app.hr_day_record_attachment') }}</flux:button>
                            @endif
                        @endif
                    </div>
                    <flux:badge color="sky">{{ $day->total_hours }}</flux:badge>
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
                                                    <flux:button size="xs" variant="subtle" icon="paper-clip" wire:click="downloadRecordAttachment({{ $record->id }})">{{ __('app.download') }}</flux:button>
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

            <div>
                <flux:input
                    type="file"
                    wire:model="attachmentForm.attachment"
                    accept=".jpg,.jpeg,.png,.webp,.pdf"
                    :label="__('app.hr_record_attachment')"
                    :description="__('app.hr_record_attachment_required_hint')"
                    required
                />
                <div wire:loading wire:target="attachmentForm.attachment" class="mt-1 text-xs text-zinc-500">{{ __('app.uploading') }}</div>
                <flux:error name="attachmentForm.attachment" />
            </div>

            <flux:button type="submit" variant="primary" color="orange" class="w-full" wire:loading.attr="disabled" wire:target="attachmentForm.attachment,saveRecordAttachment">
                {{ __('app.save') }}
            </flux:button>
        </form>
    </flux:modal>
</div>
