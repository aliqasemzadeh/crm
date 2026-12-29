<?php

use App\Livewire\Forms\Hr\DayRecordReviewAttachmentForm;
use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use App\Models\User;
use App\Services\Hr\AttendanceCalculator;
use App\Services\Hr\AttendanceRangeReport;
use App\Services\Hr\DayRecordBaleNotifier;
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

    public ?int $userId = null;
    public ?string $dateStart = null;
    public ?string $dateEnd = null;
    public string $userSearch = '';
    public ?int $attachmentDayRecordId = null;
    public ?int $attachmentRecordId = null;
    public DayRecordReviewAttachmentForm $attachmentForm;
    public ?string $previewUrl = null;
    public ?string $previewName = null;
    public bool $previewIsImage = false;
    public bool $previewIsPdf = false;
    public ?int $previewRecordId = null;
    public ?int $previewDayRecordId = null;

    protected function queryString(): array
    {
        $now = Jalalian::now();
        $monthStart = $now->getFirstDayOfMonth()->format('Y/m/d');
        $monthEnd = $now->getEndDayOfMonth()->format('Y/m/d');

        return [
            'userId' => ['except' => null],
            'dateStart' => ['except' => $monthStart],
            'dateEnd' => ['except' => $monthEnd],
        ];
    }

    public function mount(): void
    {
        $this->authorize('hr_check_index');

        if (! request()->hasAny(['dateStart', 'dateEnd'])) {
            $now = Jalalian::now();
            $this->dateStart = $now->getFirstDayOfMonth()->format('Y/m/d');
            $this->dateEnd = $now->getEndDayOfMonth()->format('Y/m/d');
        }
    }

    /**
     * همه کاربران (از جمله مدیر سیستم) قابل بررسی هستند.
     */
    protected function usersQuery()
    {
        return User::query();
    }

    #[Computed]
    public function pendingRecords()
    {
        return Record::query()
            ->with(['user', 'device'])
            ->where('status', Record::STATUS_PENDING)
            ->orderBy('recorded_at')
            ->limit(200)
            ->get();
    }

    #[Computed]
    public function pendingDayRecords()
    {
        return DayRecord::query()
            ->with('user')
            ->where('status', DayRecord::STATUS_PENDING)
            ->orderBy('date')
            ->limit(200)
            ->get();
    }

    protected function refreshReview(): void
    {
        unset(
            $this->records,
            $this->dayRecords,
            $this->rangeReport,
            $this->dailyReport,
            $this->totalHours,
            $this->workDeficit,
            $this->monthDeficit,
            $this->pendingRecords,
            $this->pendingDayRecords,
            $this->previewCanReview,
        );
    }

    #[Computed]
    public function selectedUser(): ?User
    {
        if (! $this->userId) {
            return null;
        }

        return $this->usersQuery()->find($this->userId);
    }

    #[Computed]
    public function users()
    {
        $users = $this->usersQuery()
            ->when($this->userSearch !== '', function ($q) {
                $like = "%{$this->userSearch}%";
                $q->where(fn ($inner) => $inner
                    ->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('mobile', 'like', $like));
            })
            ->orderBy('first_name')
            ->limit(20)
            ->get();

        if ($this->userId && ! $users->contains('id', $this->userId)) {
            $selected = $this->usersQuery()->find($this->userId);
            if ($selected) {
                $users->prepend($selected);
            }
        }

        return $users;
    }

    #[Computed]
    public function activePreset(): ?string
    {
        $now = Jalalian::now();
        $today = $now->format('Y/m/d');

        return match (true) {
            $this->dateStart === $today && $this->dateEnd === $today => 'today',
            $this->dateStart === $now->getFirstDayOfWeek()->format('Y/m/d')
                && $this->dateEnd === $now->getEndDayOfWeek()->format('Y/m/d') => 'week',
            $this->dateStart === $now->getFirstDayOfMonth()->format('Y/m/d')
                && $this->dateEnd === $now->getEndDayOfMonth()->format('Y/m/d') => 'month',
            default => null,
        };
    }

    #[Computed]
    public function records()
    {
        if (! $this->userId || ! $this->selectedUser) {
            return collect();
        }

        $query = Record::where('user_id', $this->userId)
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
        if (! $this->userId || ! $this->selectedUser) {
            return collect();
        }

        $query = DayRecord::query()
            ->where('user_id', $this->userId)
            ->whereIn('status', [
                DayRecord::STATUS_PENDING,
                DayRecord::STATUS_APPROVED,
                DayRecord::STATUS_REJECTED,
            ]);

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
    public function rangeReport(): AttendanceRangeReport
    {
        if (! $this->userId || ! $this->selectedUser) {
            return app(AttendanceCalculator::class)->rangeForUser(0, now(), now()->subDay());
        }

        $from = $this->dateStart
            ? Jalalian::fromFormat('Y/m/d', $this->dateStart)->toCarbon()
            : Jalalian::now()->getFirstDayOfMonth()->toCarbon();
        $to = $this->dateEnd
            ? Jalalian::fromFormat('Y/m/d', $this->dateEnd)->toCarbon()
            : Jalalian::now()->getEndDayOfMonth()->toCarbon();

        return app(AttendanceCalculator::class)->rangeForUser($this->userId, $from, $to, live: true);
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

    #[Computed]
    public function workDeficit(): string
    {
        return AttendanceCalculator::format($this->rangeReport->deficitMinutes);
    }

    #[Computed]
    public function monthDeficit(): string
    {
        if (! $this->userId || ! $this->selectedUser) {
            return '0:00';
        }

        return AttendanceCalculator::format(
            app(AttendanceCalculator::class)->rangeForUser($this->userId, live: true)->deficitMinutes
        );
    }

    public function pdfUrl(): ?string
    {
        if (! $this->userId) {
            return null;
        }

        $jalali = $this->dateStart
            ? Jalalian::fromFormat('Y/m/d', $this->dateStart)
            : Jalalian::now();

        return route('panels.hr.check.pdf', [
            'user' => $this->userId,
            'year' => $jalali->getYear(),
            'month' => $jalali->getMonth(),
        ]);
    }

    public function approveDayRecord(int $id, DayRecordBaleNotifier $notifier): void
    {
        $this->authorize('hr_check_days');

        $dayRecord = DayRecord::query()
            ->where('status', DayRecord::STATUS_PENDING)
            ->findOrFail($id);

        if (! $this->dayRecordHasStoredAttachment($dayRecord)) {
            $this->openAttachmentModal($dayRecord->id);
            Flux::toast(__('app.hr_day_record_attach_before_approval'), variant: 'danger');

            return;
        }

        $dayRecord->update([
            'status' => DayRecord::STATUS_APPROVED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        $notifier->notifyApproved($dayRecord);

        $this->refreshReview();
        $this->closePreview();
        Flux::toast(__('app.hr_day_record_approved'));
    }

    public function rejectDayRecord(int $id, DayRecordBaleNotifier $notifier): void
    {
        $this->authorize('hr_check_days');

        $dayRecord = DayRecord::query()
            ->where('status', DayRecord::STATUS_PENDING)
            ->findOrFail($id);

        $dayRecord->update([
            'status' => DayRecord::STATUS_REJECTED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        $notifier->notifyRejected($dayRecord);

        $this->refreshReview();
        $this->closePreview();
        Flux::toast(__('app.hr_day_record_rejected'), variant: 'warning');
    }

    public function approveRecord(int $id): void
    {
        $this->authorize('hr_check_days');

        $record = Record::query()
            ->where('status', Record::STATUS_PENDING)
            ->findOrFail($id);

        if ($record->requiresAttachment() && ! $this->recordHasStoredAttachment($record)) {
            $this->openRecordAttachmentModal($record->id);
            Flux::toast(__('app.hr_record_attach_before_approval'), variant: 'danger');

            return;
        }

        $record->update([
            'status' => Record::STATUS_APPROVED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        $this->refreshReview();
        $this->closePreview();
        Flux::toast(__('app.hr_record_approved'));
    }

    public function rejectRecord(int $id): void
    {
        $this->authorize('hr_check_days');

        $record = Record::query()
            ->where('status', Record::STATUS_PENDING)
            ->findOrFail($id);

        $record->update([
            'status' => Record::STATUS_REJECTED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        $this->refreshReview();
        $this->closePreview();
        Flux::toast(__('app.hr_record_rejected'), variant: 'warning');
    }

    public function deleteRecord(int $id): void
    {
        $this->authorize('hr_check_index');
        $this->authorize('hr_check_record_delete');

        $record = Record::query()->findOrFail($id);
        $record->delete();

        $this->refreshReview();
        Flux::toast(__('app.hr_record_deleted'));
    }

    public function openAttachmentModal(int $id): void
    {
        $this->authorize('hr_check_days');

        $dayRecord = DayRecord::query()
            ->where('status', DayRecord::STATUS_PENDING)
            ->findOrFail($id);

        $this->attachmentDayRecordId = $dayRecord->id;
        $this->attachmentRecordId = null;
        $this->attachmentForm->resetForm();
        unset($this->attachmentDayRecord, $this->attachmentRecord);
        Flux::modal('panels.hr.check.attachment.modal')->show();
    }

    public function openRecordAttachmentModal(int $id): void
    {
        $this->authorize('hr_check_days');

        $record = Record::query()
            ->where('status', Record::STATUS_PENDING)
            ->findOrFail($id);

        abort_unless($record->requiresAttachment(), 403);

        $this->attachmentRecordId = $record->id;
        $this->attachmentDayRecordId = null;
        $this->attachmentForm->resetForm();
        unset($this->attachmentDayRecord, $this->attachmentRecord);
        Flux::modal('panels.hr.check.attachment.modal')->show();
    }

    public function saveAttachment(): void
    {
        $this->authorize('hr_check_days');
        $this->attachmentForm->validate();

        if ($this->attachmentRecordId) {
            $record = Record::query()
                ->where('status', Record::STATUS_PENDING)
                ->findOrFail($this->attachmentRecordId);

            abort_unless($record->requiresAttachment(), 403);

            [$path, $name] = $this->attachmentForm->store((int) $record->user_id, 'hr/records');

            if ($record->attachment_path && Storage::disk('local')->exists($record->attachment_path)) {
                Storage::disk('local')->delete($record->attachment_path);
            }

            $record->update([
                'attachment_path' => $path,
                'attachment_name' => $name,
            ]);

            $toast = __('app.hr_record_attachment_uploaded');
        } else {
            $dayRecord = DayRecord::query()
                ->where('status', DayRecord::STATUS_PENDING)
                ->findOrFail($this->attachmentDayRecordId);

            [$path, $name] = $this->attachmentForm->store((int) $dayRecord->user_id);

            if ($dayRecord->attachment_path && Storage::disk('local')->exists($dayRecord->attachment_path)) {
                Storage::disk('local')->delete($dayRecord->attachment_path);
            }

            $dayRecord->update([
                'attachment_path' => $path,
                'attachment_name' => $name,
            ]);

            $toast = __('app.hr_day_record_attachment_uploaded');
        }

        $this->attachmentForm->resetForm();
        $this->attachmentDayRecordId = null;
        $this->attachmentRecordId = null;
        unset($this->attachmentDayRecord, $this->attachmentRecord);
        $this->refreshReview();
        Flux::modal('panels.hr.check.attachment.modal')->close();
        Flux::toast($toast);
    }

    #[Computed]
    public function attachmentDayRecord(): ?DayRecord
    {
        if (! $this->attachmentDayRecordId) {
            return null;
        }

        return DayRecord::query()->with('user')->find($this->attachmentDayRecordId);
    }

    #[Computed]
    public function attachmentRecord(): ?Record
    {
        if (! $this->attachmentRecordId) {
            return null;
        }

        return Record::query()->with('user')->find($this->attachmentRecordId);
    }

    protected function dayRecordHasStoredAttachment(DayRecord $dayRecord): bool
    {
        return $dayRecord->hasAttachment() && Storage::disk('local')->exists($dayRecord->attachment_path);
    }

    protected function recordHasStoredAttachment(Record $record): bool
    {
        return $record->hasAttachment() && Storage::disk('local')->exists($record->attachment_path);
    }

    public function viewRecordAttachment(int $id): void
    {
        $this->authorize('hr_check_index');

        $record = Record::query()->findOrFail($id);

        abort_unless($this->recordHasStoredAttachment($record), 404);

        $this->previewRecordId = $record->id;
        $this->previewDayRecordId = null;
        unset($this->previewCanReview);

        $this->openPreview(
            route('panels.hr.attachments.record', $record),
            $record->attachment_name ?: basename($record->attachment_path),
            $record->attachment_path,
        );
    }

    public function viewAttachment(int $id): void
    {
        $this->authorize('hr_check_index');

        $dayRecord = DayRecord::query()->findOrFail($id);

        abort_unless($this->dayRecordHasStoredAttachment($dayRecord), 404);

        $this->previewDayRecordId = $dayRecord->id;
        $this->previewRecordId = null;
        unset($this->previewCanReview);

        $this->openPreview(
            route('panels.hr.attachments.day-record', $dayRecord),
            $dayRecord->attachment_name ?: basename($dayRecord->attachment_path),
            $dayRecord->attachment_path,
        );
    }

    #[Computed]
    public function previewCanReview(): bool
    {
        if (! auth()->user()?->can('hr_check_days')) {
            return false;
        }

        if ($this->previewRecordId) {
            return Record::query()
                ->whereKey($this->previewRecordId)
                ->where('status', Record::STATUS_PENDING)
                ->exists();
        }

        if ($this->previewDayRecordId) {
            return DayRecord::query()
                ->whereKey($this->previewDayRecordId)
                ->where('status', DayRecord::STATUS_PENDING)
                ->exists();
        }

        return false;
    }

    public function approvePreview(DayRecordBaleNotifier $notifier): void
    {
        if ($this->previewRecordId) {
            $this->approveRecord($this->previewRecordId);

            return;
        }

        if ($this->previewDayRecordId) {
            $this->approveDayRecord($this->previewDayRecordId, $notifier);
        }
    }

    public function rejectPreview(DayRecordBaleNotifier $notifier): void
    {
        if ($this->previewRecordId) {
            $this->rejectRecord($this->previewRecordId);

            return;
        }

        if ($this->previewDayRecordId) {
            $this->rejectDayRecord($this->previewDayRecordId, $notifier);
        }
    }

    protected function closePreview(): void
    {
        if (! $this->previewUrl && ! $this->previewRecordId && ! $this->previewDayRecordId) {
            return;
        }

        $this->previewUrl = null;
        $this->previewName = null;
        $this->previewIsImage = false;
        $this->previewIsPdf = false;
        $this->previewRecordId = null;
        $this->previewDayRecordId = null;
        unset($this->previewCanReview);
        Flux::modal('panels.hr.check.attachment-preview.modal')->close();
    }

    protected function openPreview(string $url, string $name, string $path): void
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $this->previewUrl = $url;
        $this->previewName = $name;
        $this->previewIsImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true);
        $this->previewIsPdf = $extension === 'pdf';

        Flux::modal('panels.hr.check.attachment-preview.modal')->show();
    }

    public function setRange(string $preset): void
    {
        $now = Jalalian::now();

        [$start, $end] = match ($preset) {
            'week' => [$now->getFirstDayOfWeek(), $now->getEndDayOfWeek()],
            'month' => [$now->getFirstDayOfMonth(), $now->getEndDayOfMonth()],
            default => [$now, $now],
        };

        $this->dateStart = $start->format('Y/m/d');
        $this->dateEnd = $end->format('Y/m/d');
        unset($this->records, $this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours, $this->workDeficit, $this->monthDeficit, $this->activePreset);
    }

    public function clearFilters(): void
    {
        $now = Jalalian::now();

        $this->userId = null;
        $this->userSearch = '';
        $this->dateStart = $now->getFirstDayOfMonth()->format('Y/m/d');
        $this->dateEnd = $now->getEndDayOfMonth()->format('Y/m/d');

        unset($this->users, $this->selectedUser, $this->records, $this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours, $this->workDeficit, $this->monthDeficit, $this->activePreset);
        Flux::toast(__('app.filters_cleared'));
    }

    public function updatedUserId(): void
    {
        unset($this->selectedUser, $this->records, $this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours, $this->workDeficit, $this->monthDeficit);
    }
};

?>

<x-slot name="title">
    {{ $this->selectedUser ? __('app.hr_check_for_user', ['name' => $this->selectedUser->name]) : __('app.hr_check') }}
</x-slot>
<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-start justify-between gap-4 flex-wrap">
            <div>
                @if($this->selectedUser)
                    <flux:heading size="xl" level="1">{{ __('app.hr_check_for_user', ['name' => $this->selectedUser->name]) }}</flux:heading>
                    <flux:subheading size="lg" class="mb-6">{{ __('app.hr_check_for_user_description') }}</flux:subheading>
                @else
                    <flux:heading size="xl" level="1">{{ __('app.hr_check') }}</flux:heading>
                    <flux:subheading size="lg" class="mb-6">{{ __('app.hr_check_description') }}</flux:subheading>
                @endif
            </div>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <flux:card class="panel-filter-card mb-6">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
            <flux:select
                variant="combobox"
                :filter="false"
                wire:model.live="userId"
                :label="__('app.select_user')"
                :placeholder="__('app.select_user')"
            >
                <x-slot name="input">
                    <flux:select.input wire:model.live.debounce.400ms="userSearch" placeholder="{{ __('app.search_user_placeholder') }}" />
                </x-slot>

                @foreach($this->users as $user)
                    <flux:select.option value="{{ $user->id }}" wire:key="hr-check-user-{{ $user->id }}">
                        {{ $user->name }} ({{ $user->mobile }})
                    </flux:select.option>
                @endforeach
            </flux:select>

            <div wire:key="hr-check-date-range-{{ $dateStart ?? 'all' }}-{{ $dateEnd ?? 'all' }}">
                <x-jalali-date-range
                    :label="__('app.date_range')"
                    :start="$dateStart"
                    :end="$dateEnd"
                    wire:model.start="dateStart"
                    wire:model.end="dateEnd"
                />
            </div>

            <div class="flex items-end">
                <flux:button variant="primary" color="zinc" class="w-full" wire:click="clearFilters">
                    {{ __('app.clear_all_filters') }}
                </flux:button>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <flux:button
                size="xs"
                variant="{{ $this->activePreset === 'today' ? 'primary' : 'subtle' }}"
                color="teal"
                wire:click="setRange('today')"
            >{{ __('app.today') }}</flux:button>
            <flux:button
                size="xs"
                variant="{{ $this->activePreset === 'week' ? 'primary' : 'subtle' }}"
                color="teal"
                wire:click="setRange('week')"
            >{{ __('app.this_week') }}</flux:button>
            <flux:button
                size="xs"
                variant="{{ $this->activePreset === 'month' ? 'primary' : 'subtle' }}"
                color="teal"
                wire:click="setRange('month')"
            >{{ __('app.this_month') }}</flux:button>
        </div>
    </flux:card>

    @can('hr_check_days')
        <flux:card class="mb-6">
            <div class="flex items-center justify-between mb-3">
                <flux:heading size="lg">{{ __('app.hr_review_queue') }}</flux:heading>
                <flux:badge color="orange">{{ $this->pendingRecords->count() + $this->pendingDayRecords->count() }}</flux:badge>
            </div>

            @if($this->pendingRecords->isEmpty() && $this->pendingDayRecords->isEmpty())
                <p class="text-sm text-zinc-500 py-4 text-center">{{ __('app.hr_review_queue_empty') }}</p>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('app.user') }}</flux:table.column>
                        <flux:table.column>{{ __('app.type') }}</flux:table.column>
                        <flux:table.column class="whitespace-nowrap">{{ __('app.date') }}</flux:table.column>
                        <flux:table.column>{{ __('app.attachment') }}</flux:table.column>
                        <flux:table.column class="text-end">{{ __('app.actions') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach($this->pendingDayRecords as $pdr)
                            <flux:table.row wire:key="pdr-{{ $pdr->id }}">
                                <flux:table.cell>{{ $pdr->user?->name ?? '—' }}</flux:table.cell>
                                <flux:table.cell>
                                    @if($pdr->type === 'leave')
                                        <flux:badge color="amber" size="sm">{{ __('app.hr_day_record_type_leave') }}</flux:badge>
                                    @else
                                        <flux:badge color="sky" size="sm">{{ __('app.hr_day_record_type_mission') }}</flux:badge>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="whitespace-nowrap">{{ \Morilog\Jalali\Jalalian::fromCarbon($pdr->date)->format('Y/m/d') }}</flux:table.cell>
                                <flux:table.cell>
                                    @if($pdr->hasAttachment())
                                        <x-ui.action-view wire:click="viewAttachment({{ $pdr->id }})" />
                                    @else
                                        <div class="flex flex-wrap items-center gap-1">
                                            <flux:badge color="red" size="sm">{{ __('app.hr_no_attachment') }}</flux:badge>
                                            <flux:tooltip content="{{ __('app.hr_day_record_upload_attachment') }}">
                                                <flux:button size="xs" variant="primary" color="amber" icon="upload" icon:variant="outline" wire:click="openAttachmentModal({{ $pdr->id }})" />
                                            </flux:tooltip>
                                        </div>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="text-end whitespace-nowrap">
                                    @if($pdr->hasAttachment())
                                        <flux:tooltip content="{{ __('app.approve') }}">
                                            <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveDayRecord({{ $pdr->id }})" wire:confirm="{{ __('app.hr_day_record_approve_confirm') }}" />
                                        </flux:tooltip>
                                    @else
                                        <flux:tooltip content="{{ __('app.hr_day_record_attach_before_approval') }}">
                                            <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveDayRecord({{ $pdr->id }})" />
                                        </flux:tooltip>
                                    @endif
                                    <flux:tooltip content="{{ __('app.reject') }}">
                                        <flux:button size="xs" variant="primary" color="red" icon="x" icon:variant="outline" wire:click="rejectDayRecord({{ $pdr->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                    </flux:tooltip>
                                    <flux:tooltip content="{{ __('app.hr_view_user_attendance') }}">
                                        <flux:button size="xs" variant="primary" color="sky" icon="user-search" icon:variant="outline" wire:click="$set('userId', {{ $pdr->user_id }})" />
                                    </flux:tooltip>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                        @foreach($this->pendingRecords as $pr)
                            <flux:table.row wire:key="pr-{{ $pr->id }}">
                                <flux:table.cell>{{ $pr->user?->name ?? '—' }}</flux:table.cell>
                                <flux:table.cell>
                                    <div class="flex flex-wrap items-center gap-1">
                                        @if($pr->type === 'clock_in')
                                            <flux:badge color="green" size="sm">{{ __('app.clock_in') }}</flux:badge>
                                        @else
                                            <flux:badge color="red" size="sm">{{ __('app.clock_out') }}</flux:badge>
                                        @endif
                                        @if($pr->is_manual)
                                            <flux:badge color="zinc" size="sm">{{ __('app.manual_record') }}</flux:badge>
                                        @endif
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell class="whitespace-nowrap">{{ \Morilog\Jalali\Jalalian::fromDateTime($pr->recorded_at)->format('Y/m/d H:i') }}</flux:table.cell>
                                <flux:table.cell>
                                    @if($pr->requiresAttachment())
                                        <div class="flex flex-wrap items-center gap-1">
                                            @if($pr->hasAttachment())
                                                <x-ui.action-view wire:click="viewRecordAttachment({{ $pr->id }})" />
                                            @else
                                                <flux:badge color="red" size="sm">{{ __('app.hr_no_attachment') }}</flux:badge>
                                                <flux:tooltip content="{{ __('app.hr_record_upload_attachment') }}">
                                                    <flux:button size="xs" variant="primary" color="amber" icon="upload" icon:variant="outline" wire:click="openRecordAttachmentModal({{ $pr->id }})" />
                                                </flux:tooltip>
                                            @endif
                                        </div>
                                    @else
                                        —
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="text-end whitespace-nowrap">
                                    @if($pr->requiresAttachment() && ! $pr->hasAttachment())
                                        <flux:tooltip content="{{ __('app.hr_record_attach_before_approval') }}">
                                            <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveRecord({{ $pr->id }})" />
                                        </flux:tooltip>
                                    @else
                                        <flux:tooltip content="{{ __('app.approve') }}">
                                            <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveRecord({{ $pr->id }})" />
                                        </flux:tooltip>
                                    @endif
                                    <flux:tooltip content="{{ __('app.reject') }}">
                                        <flux:button size="xs" variant="primary" color="red" icon="x" icon:variant="outline" wire:click="rejectRecord({{ $pr->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                    </flux:tooltip>
                                    <flux:tooltip content="{{ __('app.hr_view_user_attendance') }}">
                                        <flux:button size="xs" variant="primary" color="sky" icon="user-search" icon:variant="outline" wire:click="$set('userId', {{ $pr->user_id }})" />
                                    </flux:tooltip>
                                    @can('hr_check_record_delete')
                                        <flux:tooltip content="{{ __('app.delete') }}">
                                            <flux:button size="xs" variant="primary" color="red" icon="trash" icon:variant="outline" wire:click="deleteRecord({{ $pr->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                        </flux:tooltip>
                                    @endcan
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>
    @endcan

    @if($this->userId && $this->selectedUser)
        @if($this->dailyReport->isNotEmpty())
            <div class="mb-4 flex justify-end">
                @if($this->pdfUrl())
                    <flux:button variant="primary" color="sky" icon="file-down" icon:variant="outline" href="{{ $this->pdfUrl() }}">
                        {{ __('app.hr_monthly_pdf') }}
                    </flux:button>
                @endif
            </div>
            <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <flux:card class="p-4">
                    <div class="text-sm text-zinc-500">{{ __('app.hr_presence_total') }}</div>
                    <flux:badge color="blue" size="lg" class="mt-2">{{ $this->totalHours }}</flux:badge>
                </flux:card>
                <flux:card class="p-4">
                    <div class="text-sm text-zinc-500">{{ __('app.hr_work_deficit') }}</div>
                    <flux:badge color="red" size="lg" class="mt-2">{{ $this->workDeficit }}</flux:badge>
                </flux:card>
                <flux:card class="p-4">
                    <div class="text-sm text-zinc-500">{{ __('app.hr_work_deficit_month') }}</div>
                    <flux:badge color="red" size="lg" class="mt-2">{{ $this->monthDeficit }}</flux:badge>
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

            <flux:card>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column class="w-40 whitespace-nowrap">{{ __('app.date') }}</flux:table.column>
                        <flux:table.column class="w-56">{{ __('app.type') }}</flux:table.column>
                        <flux:table.column class="w-40">{{ __('app.attendance_category') }}</flux:table.column>
                        <flux:table.column class="w-28 whitespace-nowrap">{{ __('app.time') }}</flux:table.column>
                        <flux:table.column>{{ __('app.device_name') }}</flux:table.column>
                        <flux:table.column class="w-32">{{ __('app.status') }}</flux:table.column>
                        <flux:table.column class="w-24 text-end whitespace-nowrap">{{ __('app.total_hours') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach($this->dailyReport as $day)
                            <flux:table.row wire:key="day-{{ $day->date }}" class="bg-zinc-50 dark:bg-zinc-800/40">
                                <flux:table.cell colspan="6" class="font-medium">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span>{{ $day->jalali }}</span>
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
                                                @can('hr_check_days')
                                                    @if($day->day_record->hasAttachment())
                                                        <flux:tooltip content="{{ __('app.approve') }}">
                                                            <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveDayRecord({{ $day->day_record->id }})" wire:confirm="{{ __('app.hr_day_record_approve_confirm') }}" />
                                                        </flux:tooltip>
                                                    @else
                                                        <flux:tooltip content="{{ __('app.hr_day_record_attach_before_approval') }}">
                                                            <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveDayRecord({{ $day->day_record->id }})" />
                                                        </flux:tooltip>
                                                    @endif
                                                    <flux:tooltip content="{{ __('app.reject') }}">
                                                        <flux:button size="xs" variant="primary" color="red" icon="x" icon:variant="outline" wire:click="rejectDayRecord({{ $day->day_record->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                                    </flux:tooltip>
                                                @endcan
                                            @elseif($day->day_record->status === 'approved')
                                                <flux:badge color="green" size="sm">{{ __('app.approved') }}</flux:badge>
                                            @elseif($day->day_record->status === 'rejected')
                                                <flux:badge color="red" size="sm">{{ __('app.rejected') }}</flux:badge>
                                            @endif
                                            @if($day->day_record->hasAttachment())
                                                <x-ui.action-view wire:click="viewAttachment({{ $day->day_record->id }})" />
                                            @else
                                                <flux:badge color="red" size="sm">{{ __('app.hr_no_attachment') }}</flux:badge>
                                                @can('hr_check_days')
                                                    @if($day->day_record->status === 'pending')
                                                        <flux:tooltip content="{{ __('app.hr_day_record_upload_attachment') }}">
                                                            <flux:button size="xs" variant="primary" color="amber" icon="upload" icon:variant="outline" wire:click="openAttachmentModal({{ $day->day_record->id }})" />
                                                        </flux:tooltip>
                                                    @endif
                                                @endcan
                                            @endif
                                        @endif
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell class="text-end whitespace-nowrap">
                                    <flux:badge color="sky" size="sm">{{ $day->total_hours }}</flux:badge>
                                    @if($day->deficit_minutes > 0)
                                        <flux:tooltip content="{{ __('app.hr_work_deficit') }}">
                                            <flux:badge color="red" size="sm">-{{ $day->deficit }}</flux:badge>
                                        </flux:tooltip>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>

                            @if($day->day_record && $day->records->isEmpty())
                                <flux:table.row wire:key="day-rec-only-{{ $day->day_record->id }}">
                                    <flux:table.cell class="w-40"></flux:table.cell>
                                    <flux:table.cell>
                                        <flux:badge color="zinc" size="sm">{{ __('app.hr_day_record_no_punch') }}</flux:badge>
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        @if($day->day_record->type === 'leave')
                                            <flux:badge color="amber" size="sm">{{ __('app.hr_day_record_type_leave') }}</flux:badge>
                                        @else
                                            <flux:badge color="sky" size="sm">{{ __('app.hr_day_record_type_mission') }}</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">—</flux:table.cell>
                                    <flux:table.cell>—</flux:table.cell>
                                    <flux:table.cell>
                                        @if($day->day_record->status === 'approved')
                                            <flux:badge color="green" size="sm">{{ __('app.approved') }}</flux:badge>
                                        @elseif($day->day_record->status === 'rejected')
                                            <flux:badge color="red" size="sm">{{ __('app.rejected') }}</flux:badge>
                                        @else
                                            <flux:badge color="orange" size="sm">{{ __('app.pending_approval') }}</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell></flux:table.cell>
                                </flux:table.row>
                            @endif

                            @foreach($day->records as $record)
                                <flux:table.row wire:key="rec-{{ $record->id }}">
                                    <flux:table.cell class="w-40"></flux:table.cell>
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
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ \Morilog\Jalali\Jalalian::fromDateTime($record->recorded_at)->format('H:i:s') }}
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        {{ $record->device?->name ? \Illuminate\Support\Str::limit($record->device->name, 30) : ($record->is_manual ? __('app.manual_record') : __('app.unknown')) }}
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        @if($record->status === 'approved')
                                            <flux:badge color="green" size="sm">{{ __('app.approved') }}</flux:badge>
                                        @elseif($record->status === 'rejected')
                                            <flux:badge color="red" size="sm">{{ __('app.rejected') }}</flux:badge>
                                        @else
                                            <flux:badge color="orange" size="sm">{{ __('app.pending_approval') }}</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell class="text-end whitespace-nowrap">
                                        @if($record->requiresAttachment())
                                            @if($record->hasAttachment())
                                                <flux:tooltip content="{{ __('app.view') }}">
                                                    <flux:button color="sky" size="xs" variant="primary" icon="eye" icon:variant="outline" wire:click="viewRecordAttachment({{ $record->id }})" />
                                                </flux:tooltip>
                                            @elseif($record->status === 'pending')
                                                @can('hr_check_days')
                                                    <flux:tooltip content="{{ __('app.hr_record_upload_attachment') }}">
                                                        <flux:button size="xs" variant="primary" color="amber" icon="upload" icon:variant="outline" wire:click="openRecordAttachmentModal({{ $record->id }})" />
                                                    </flux:tooltip>
                                                @endcan
                                            @endif
                                        @endif
                                        @if($record->status === 'pending')
                                            @can('hr_check_days')
                                                @if($record->requiresAttachment() && ! $record->hasAttachment())
                                                    <flux:tooltip content="{{ __('app.hr_record_attach_before_approval') }}">
                                                        <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveRecord({{ $record->id }})" />
                                                    </flux:tooltip>
                                                @else
                                                    <flux:tooltip content="{{ __('app.approve') }}">
                                                        <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveRecord({{ $record->id }})" />
                                                    </flux:tooltip>
                                                @endif
                                                <flux:tooltip content="{{ __('app.reject') }}">
                                                    <flux:button size="xs" variant="primary" color="red" icon="x" icon:variant="outline" wire:click="rejectRecord({{ $record->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                                </flux:tooltip>
                                            @endcan
                                        @endif
                                        @can('hr_check_record_delete')
                                            <flux:tooltip content="{{ __('app.delete') }}">
                                                <flux:button size="xs" variant="primary" color="red" icon="trash" icon:variant="outline" wire:click="deleteRecord({{ $record->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                            </flux:tooltip>
                                        @endcan
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card>
        @else
            <flux:card>
                <p class="text-sm text-zinc-500 py-8 text-center">{{ __('app.no_records_in_range') }}</p>
            </flux:card>
        @endif
    @else
        <flux:card>
            <p class="text-sm text-zinc-500 py-8 text-center">{{ __('app.no_user_selected') }}</p>
        </flux:card>
    @endif

    <flux:modal name="panels.hr.check.attachment.modal" flyout position="right" class="md:w-96">
        <form wire:submit="saveAttachment" class="space-y-4">
            <flux:heading size="lg">{{ $this->attachmentRecordId ? __('app.hr_record_upload_attachment') : __('app.hr_day_record_upload_attachment') }}</flux:heading>
            <flux:text>{{ $this->attachmentRecordId ? __('app.hr_record_attach_before_approval') : __('app.hr_day_record_attach_before_approval') }}</flux:text>

            @if($this->attachmentRecord)
                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge color="zinc" size="sm">{{ $this->attachmentRecord->user?->name }}</flux:badge>
                    <flux:badge color="sky" size="sm">{{ \Morilog\Jalali\Jalalian::fromDateTime($this->attachmentRecord->recorded_at)->format('Y/m/d H:i') }}</flux:badge>
                    @if($this->attachmentRecord->is_manual)
                        <flux:badge color="zinc" size="sm">{{ __('app.manual_record') }}</flux:badge>
                    @endif
                    @if($this->attachmentRecord->category === 'leave')
                        <flux:badge color="amber" size="sm">{{ __('app.attendance_category_leave') }}</flux:badge>
                    @endif
                </div>
            @elseif($this->attachmentDayRecord)
                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge color="zinc" size="sm">{{ $this->attachmentDayRecord->user?->name }}</flux:badge>
                    <flux:badge color="sky" size="sm">{{ \Morilog\Jalali\Jalalian::fromCarbon($this->attachmentDayRecord->date)->format('Y/m/d') }}</flux:badge>
                    @if($this->attachmentDayRecord->type === 'leave')
                        <flux:badge color="amber" size="sm">{{ __('app.hr_day_record_type_leave') }}</flux:badge>
                    @else
                        <flux:badge color="sky" size="sm">{{ __('app.hr_day_record_type_mission') }}</flux:badge>
                    @endif
                </div>
            @endif

            <x-hr.attachment-input
                model="attachmentForm.attachment"
                :label="$this->attachmentRecordId ? __('app.hr_record_attachment') : __('app.hr_day_record_attachment')"
                :description="$this->attachmentRecordId ? __('app.hr_record_attachment_required_hint') : __('app.hr_day_record_attachment_required_hint')"
                :required="true"
                error="attachmentForm.attachment"
            />

            <flux:button type="submit" variant="primary" color="orange" class="w-full" wire:loading.attr="disabled" wire:target="attachmentForm.attachment,saveAttachment">
                {{ __('app.save') }}
            </flux:button>
        </form>
    </flux:modal>

    <flux:modal name="panels.hr.check.attachment-preview.modal" flyout position="right" class="md:w-[42rem]">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('app.hr_attachment_preview') }}</flux:heading>
                @if($previewName)
                    <flux:text class="mt-1 text-sm text-zinc-500">{{ $previewName }}</flux:text>
                @endif
            </div>

            @if($previewUrl && $previewIsImage)
                <img src="{{ $previewUrl }}" alt="{{ $previewName }}" class="max-h-[70vh] w-full rounded-lg object-contain bg-zinc-50 dark:bg-zinc-900">
            @elseif($previewUrl && $previewIsPdf)
                <iframe src="{{ $previewUrl }}" title="{{ $previewName }}" class="h-[70vh] w-full rounded-lg border border-zinc-200 dark:border-zinc-700"></iframe>
            @elseif($previewUrl)
                <flux:text>{{ __('app.hr_attachment_preview_unsupported') }}</flux:text>
            @endif

            @if($this->previewCanReview)
                <div class="flex flex-col gap-2">
                    <flux:button
                        variant="primary"
                        color="green"
                        icon="check"
                        class="w-full"
                        wire:click="approvePreview"
                        wire:confirm="{{ $previewDayRecordId ? __('app.hr_day_record_approve_confirm') : __('app.are_you_sure') }}"
                    >
                        {{ __('app.approve') }}
                    </flux:button>
                    <flux:button
                        variant="primary"
                        color="red"
                        icon="x"
                        class="w-full"
                        wire:click="rejectPreview"
                        wire:confirm="{{ __('app.are_you_sure') }}"
                    >
                        {{ __('app.reject') }}
                    </flux:button>
                </div>
            @endif
        </div>
    </flux:modal>
</div>
