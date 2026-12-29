<?php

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
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.administrator')] class extends Component
{
    public ?int $userId = null;
    public ?string $dateStart = null;
    public ?string $dateEnd = null;
    public string $userSearch = '';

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
        $this->authorize('administrator_user_management_hr');

        if (! request()->hasAny(['dateStart', 'dateEnd'])) {
            $now = Jalalian::now();
            $this->dateStart = $now->getFirstDayOfMonth()->format('Y/m/d');
            $this->dateEnd = $now->getEndDayOfMonth()->format('Y/m/d');
        }
    }

    #[Computed]
    public function selectedUser(): ?User
    {
        if (! $this->userId) {
            return null;
        }

        return User::query()->find($this->userId);
    }

    #[Computed]
    public function users()
    {
        $users = User::query()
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
            $selected = User::find($this->userId);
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
        if (! $this->userId) {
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
        if (! $this->userId) {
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
        if (! $this->userId) {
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

    public function pdfUrl(): ?string
    {
        if (! $this->userId) {
            return null;
        }

        $jalali = $this->dateStart
            ? Jalalian::fromFormat('Y/m/d', $this->dateStart)
            : Jalalian::now();

        return route('panels.administrator.user-management.hr.pdf', [
            'user' => $this->userId,
            'year' => $jalali->getYear(),
            'month' => $jalali->getMonth(),
        ]);
    }

    public function approveDayRecord(int $id, DayRecordBaleNotifier $notifier): void
    {
        $this->authorize('administrator_user_management_days');

        $dayRecord = DayRecord::query()
            ->where('status', DayRecord::STATUS_PENDING)
            ->findOrFail($id);

        if (! $dayRecord->hasAttachment() || ! Storage::disk('local')->exists($dayRecord->attachment_path)) {
            Flux::toast(__('app.hr_day_record_attachment_required_for_approval'), variant: 'danger');

            return;
        }

        $dayRecord->update([
            'status' => DayRecord::STATUS_APPROVED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        $notifier->notifyApproved($dayRecord);

        unset($this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours);
        Flux::toast(__('app.hr_day_record_approved'));
    }

    public function rejectDayRecord(int $id, DayRecordBaleNotifier $notifier): void
    {
        $this->authorize('administrator_user_management_days');

        $dayRecord = DayRecord::query()
            ->where('status', DayRecord::STATUS_PENDING)
            ->findOrFail($id);

        $dayRecord->update([
            'status' => DayRecord::STATUS_REJECTED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        $notifier->notifyRejected($dayRecord);

        unset($this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours);
        Flux::toast(__('app.hr_day_record_rejected'), variant: 'warning');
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
        unset($this->records, $this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours, $this->activePreset);
    }

    public function clearFilters(): void
    {
        $now = Jalalian::now();

        $this->userId = null;
        $this->userSearch = '';
        $this->dateStart = $now->getFirstDayOfMonth()->format('Y/m/d');
        $this->dateEnd = $now->getEndDayOfMonth()->format('Y/m/d');

        unset($this->users, $this->selectedUser, $this->records, $this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours, $this->activePreset);
        Flux::toast(__('app.filters_cleared'));
    }

    public function updatedUserId(): void
    {
        unset($this->selectedUser, $this->records, $this->dayRecords, $this->rangeReport, $this->dailyReport, $this->totalHours);
    }
};

?>

<x-slot name="title">
    {{ $this->selectedUser ? __('app.hr_report_for_user', ['name' => $this->selectedUser->name]) : __('app.hr_report') }}
</x-slot>
<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-start justify-between gap-4 flex-wrap">
            <div>
                @if($this->selectedUser)
                    <flux:heading size="xl" level="1">{{ __('app.hr_report_for_user', ['name' => $this->selectedUser->name]) }}</flux:heading>
                    <flux:subheading size="lg" class="mb-6">{{ __('app.hr_report_for_user_description') }}</flux:subheading>
                @else
                    <flux:heading size="xl" level="1">{{ __('app.hr_report') }}</flux:heading>
                    <flux:subheading size="lg" class="mb-6">{{ __('app.hr_report_description') }}</flux:subheading>
                @endif
            </div>
            @can('administrator_user_management_index')
                <flux:button variant="ghost" icon="arrow-right" href="{{ route('panels.administrator.user-management.user.index') }}" wire:navigate>
                    {{ __('app.users') }}
                </flux:button>
            @endcan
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
                    <flux:select.option value="{{ $user->id }}" wire:key="hr-user-{{ $user->id }}">
                        {{ $user->name }} ({{ $user->mobile }})
                    </flux:select.option>
                @endforeach
            </flux:select>

            <div wire:key="hr-date-range-{{ $dateStart ?? 'all' }}-{{ $dateEnd ?? 'all' }}">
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

    @if($this->userId)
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
                                                @can('administrator_user_management_days')
                                                    <flux:tooltip content="{{ $day->day_record->hasAttachment() ? __('app.approve') : __('app.hr_day_record_attachment_required_for_approval') }}">
                                                        <flux:button size="xs" variant="primary" color="green" icon="check" icon:variant="outline" wire:click="approveDayRecord({{ $day->day_record->id }})" />
                                                    </flux:tooltip>
                                                    <flux:tooltip content="{{ __('app.reject') }}">
                                                        <flux:button size="xs" variant="primary" color="red" icon="x" icon:variant="outline" wire:click="rejectDayRecord({{ $day->day_record->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                                    </flux:tooltip>
                                                @endcan
                                            @elseif($day->day_record->status === 'approved')
                                                <flux:badge color="green" size="sm">{{ __('app.approved') }}</flux:badge>
                                            @elseif($day->day_record->status === 'rejected')
                                                <flux:badge color="red" size="sm">{{ __('app.rejected') }}</flux:badge>
                                            @endif
                                        @endif
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell class="text-end whitespace-nowrap">
                                    <flux:badge color="sky" size="sm">{{ $day->total_hours }}</flux:badge>
                                    @if($day->deficit_minutes > 0)
                                        <flux:badge color="red" size="sm">-{{ $day->deficit }}</flux:badge>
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
                                    <flux:table.cell></flux:table.cell>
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
</div>
