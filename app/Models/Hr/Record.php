<?php

namespace App\Models\Hr;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Record extends Model
{
    use SoftDeletes;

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
}
