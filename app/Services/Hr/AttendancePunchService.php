<?php

namespace App\Services\Hr;

use App\Jobs\Hr\SendAttendanceWelcomeBaleJob;
use App\Livewire\Forms\Hr\ManualAttendanceForm;
use App\Models\Hr\Record;
use App\Models\UserDevice;
use App\Support\HrAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AttendancePunchService
{
    /**
     * @return array{ok: bool, error: ?string, message: ?string, record: ?Record, new_token: ?string}
     */
    public function punch(int $userId, string $deviceToken, string $type, string $category, ?Request $request = null): array
    {
        $request ??= request();

        if (! HrAccess::isAllowed($request)) {
            return $this->failure('app.access_denied_ip');
        }

        if (! in_array($type, Record::TYPES, true)) {
            $type = Record::TYPE_CLOCK_IN;
        }

        if (! in_array($category, Record::CATEGORIES, true)) {
            $category = Record::CATEGORY_WORK;
        }

        [$device, $newToken] = $this->resolveDevice($userId, $deviceToken, $request);

        $recordedAt = now();

        if ($error = $this->sequenceError($userId, $recordedAt, $type)) {
            return $this->failure($error, $newToken);
        }

        $record = Record::create([
            'user_id' => $userId,
            'user_device_id' => $device->id,
            'type' => $type,
            'category' => $category,
            'is_manual' => false,
            'recorded_at' => $recordedAt,
            'is_device_approved' => (bool) ($device->is_approved ?? false),
            'status' => Record::initialStatus(false, $category, (bool) ($device->is_approved ?? false)),
        ]);

        SendAttendanceWelcomeBaleJob::dispatch($record->id);

        $message = $type === Record::TYPE_CLOCK_IN ? __('app.clock_in_success') : __('app.clock_out_success');

        if ($category === Record::CATEGORY_LEAVE) {
            $message .= ' '.__('app.hr_hourly_leave_needs_attachment');
        }

        if (! $device->is_approved) {
            $message .= ' '.__('app.device_not_approved_warning');
        }

        return [
            'ok' => true,
            'error' => null,
            'message' => $message,
            'record' => $record,
            'new_token' => $newToken,
        ];
    }

    /**
     * @return array{ok: bool, error: ?string, message: ?string, record: ?Record, new_token: ?string}
     */
    public function manual(int $userId, ManualAttendanceForm $form): array
    {
        $recordedAt = $form->toRecordedAt();

        if ($error = $this->sequenceError($userId, $recordedAt, $form->type)) {
            return $this->failure($error);
        }

        [$attachmentPath, $attachmentName] = $form->storeAttachment($userId);

        $record = Record::create([
            'user_id' => $userId,
            'user_device_id' => null,
            'type' => $form->type,
            'category' => $form->category,
            'is_manual' => true,
            'recorded_at' => $recordedAt,
            'is_device_approved' => false,
            'status' => Record::STATUS_PENDING,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
        ]);

        SendAttendanceWelcomeBaleJob::dispatch($record->id);

        $message = __('app.manual_attendance_success');
        if (! $record->hasAttachment()) {
            $message .= ' '.__('app.hr_manual_attendance_attachment_later');
        }

        return [
            'ok' => true,
            'error' => null,
            'message' => $message,
            'record' => $record,
            'new_token' => null,
        ];
    }

    /**
     * @return array{0: UserDevice, 1: ?string}
     */
    public function resolveDevice(int $userId, string $deviceToken, Request $request): array
    {
        $device = UserDevice::where('token', $deviceToken)->first();
        $newToken = null;

        if ($device === null) {
            $device = UserDevice::create([
                'token' => $deviceToken,
                'user_id' => $userId,
                'name' => $request->userAgent(),
                'ip' => $request->ip(),
                'is_approved' => false,
            ]);
        } elseif ($device->user_id !== $userId) {
            $newToken = 'dev_'.bin2hex(random_bytes(12));
            $device = UserDevice::create([
                'token' => $newToken,
                'user_id' => $userId,
                'name' => $request->userAgent(),
                'ip' => $request->ip(),
                'is_approved' => false,
            ]);
        }

        if ($device->ip !== $request->ip()) {
            $device->update(['ip' => $request->ip()]);
        }

        return [$device, $newToken];
    }

    public function sequenceError(int $userId, Carbon $recordedAt, string $type): ?string
    {
        $minuteStart = $recordedAt->copy()->startOfMinute();
        $minuteEnd = $minuteStart->copy()->addMinute();

        $hasRecordInSameMinute = Record::query()
            ->where('user_id', $userId)
            ->where('recorded_at', '>=', $minuteStart)
            ->where('recorded_at', '<', $minuteEnd)
            ->exists();

        if ($hasRecordInSameMinute) {
            return 'app.attendance_one_record_per_minute';
        }

        $existing = Record::query()
            ->where('user_id', $userId)
            ->whereDate('recorded_at', $recordedAt->toDateString())
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get(['id', 'type', 'recorded_at']);

        $proposed = (object) [
            'id' => PHP_INT_MAX,
            'type' => $type,
            'recorded_at' => $recordedAt,
        ];

        $sorted = $existing
            ->push($proposed)
            ->sortBy([
                fn ($record) => Carbon::parse($record->recorded_at)->timestamp,
                fn ($record) => $record->id,
            ])
            ->values();

        $index = $sorted->search(fn ($record) => $record->id === PHP_INT_MAX);

        if ($index === false) {
            return null;
        }

        if ($index > 0) {
            $previous = $sorted[$index - 1];

            if ($type === Record::TYPE_CLOCK_IN && $previous->type === Record::TYPE_CLOCK_IN) {
                return 'app.attendance_pair_sequence_invalid';
            }
        }

        if ($index < $sorted->count() - 1) {
            $next = $sorted[$index + 1];

            if ($type === Record::TYPE_CLOCK_IN && $next->type === Record::TYPE_CLOCK_IN) {
                return 'app.attendance_pair_sequence_invalid';
            }
        }

        return null;
    }

    /**
     * @return array{ok: bool, error: ?string, message: ?string, record: ?Record, new_token: ?string}
     */
    private function failure(string $error, ?string $newToken = null): array
    {
        return [
            'ok' => false,
            'error' => $error,
            'message' => null,
            'record' => null,
            'new_token' => $newToken,
        ];
    }
}
