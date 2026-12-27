<?php

namespace App\Models\Hr;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class Record extends Model
{
    use SoftDeletes;

    public const TYPE_CLOCK_IN = 'clock_in';

    public const TYPE_CLOCK_OUT = 'clock_out';

    public const TYPES = [
        self::TYPE_CLOCK_IN,
        self::TYPE_CLOCK_OUT,
    ];

    public const CATEGORY_WORK = 'work';

    public const CATEGORY_LEAVE = 'leave';

    public const CATEGORY_MISSION = 'mission';

    public const CATEGORIES = [
        self::CATEGORY_WORK,
        self::CATEGORY_LEAVE,
        self::CATEGORY_MISSION,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    protected $table = 'hr_records';

    protected $attributes = [
        'is_device_approved' => false,
        'is_manual' => false,
        'category' => self::CATEGORY_WORK,
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'user_id',
        'user_device_id',
        'type',
        'category',
        'is_manual',
        'recorded_at',
        'is_device_approved',
        'status',
        'reviewed_by',
        'reviewed_at',
        'admin_note',
        'attachment_path',
        'attachment_name',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
        'is_device_approved' => 'boolean',
        'is_manual' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(UserDevice::class, 'user_device_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isClockIn(): bool
    {
        return $this->type === self::TYPE_CLOCK_IN;
    }

    public function isClockOut(): bool
    {
        return $this->type === self::TYPE_CLOCK_OUT;
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeNotRejected(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_REJECTED);
    }

    public function requiresAttachment(): bool
    {
        return $this->is_manual || $this->category === self::CATEGORY_LEAVE;
    }

    public function hasAttachment(): bool
    {
        return filled($this->attachment_path);
    }

    public static function initialStatus(bool $isManual, string $category, bool $deviceApproved): string
    {
        if ($isManual || $category === self::CATEGORY_LEAVE || ! $deviceApproved) {
            return self::STATUS_PENDING;
        }

        return self::STATUS_APPROVED;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function storeAttachment(TemporaryUploadedFile $file): array
    {
        $path = $file->store('hr/records/'.$this->user_id, 'local');

        return [$path, $file->getClientOriginalName()];
    }
}
