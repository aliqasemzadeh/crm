<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Morilog\Jalali\Jalalian;

class OpportunityActivity extends Model
{
    use SoftDeletes;

    protected $table = 'crm_opportunity_activities';

    protected $fillable = [
        'opportunity_id',
        'body',
        'completion_note',
        'due_at',
        'completed_at',
        'created_by',
        'last_editor_id',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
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

    public function hasDueTime(): bool
    {
        if ($this->due_at === null) {
            return false;
        }

        return $this->due_at->format('H:i:s') !== '00:00:00';
    }

    public function dueAtJalaliLabel(): string
    {
        if ($this->due_at === null) {
            return '—';
        }

        $jalali = Jalalian::fromDateTime($this->due_at);
        $label = $jalali->format('Y/m/d');

        if ($this->hasDueTime()) {
            $label .= ' '.$this->due_at->format('H:i');
        }

        return $label;
    }

    public function isOverdue(): bool
    {
        if ($this->due_at === null || $this->isCompleted()) {
            return false;
        }

        if ($this->hasDueTime()) {
            return $this->due_at->isPast();
        }

        return $this->due_at->toDateString() < now()->toDateString();
    }

    public function isDueToday(): bool
    {
        if ($this->due_at === null || $this->isCompleted()) {
            return false;
        }

        return $this->due_at->isSameDay(now());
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
