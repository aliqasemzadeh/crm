<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class OpportunityActivity extends Model
{
    use SoftDeletes;

    protected $table = 'crm_opportunity_activities';

    protected $fillable = [
        'opportunity_id',
        'body',
        'due_at',
        'completed_at',
        'created_by',
        'last_editor_id',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (OpportunityActivity $activity): void {
            $userId = Auth::id();

            if ($userId) {
                $activity->created_by ??= $userId;
                $activity->last_editor_id ??= $userId;
            }
        });

        static::updating(function (OpportunityActivity $activity): void {
            $userId = Auth::id();

            if ($userId) {
                $activity->last_editor_id = $userId;
            }
        });
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class, 'opportunity_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_editor_id');
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    public function isOverdue(): bool
    {
        if ($this->due_at === null || $this->isCompleted()) {
            return false;
        }

        return $this->due_at->isBefore(now()->startOfDay());
    }

    public function scopePendingReminders(Builder $query): void
    {
        $query->whereNotNull('due_at')
            ->whereNull('completed_at');
    }

    public function scopeMine(Builder $query, ?int $userId = null): void
    {
        $query->where('created_by', $userId ?? Auth::id());
    }
}
