<?php

namespace App\Models\Crm;

use App\Enums\CrmOpportunitySourceEnum;
use App\Enums\CrmOpportunityStatusEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Opportunity extends Model implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    protected $table = 'crm_opportunities';

    protected $fillable = [
        'customer_id',
        'contact_id',
        'description',
        'source',
        'setad_need_number',
        'status',
        'price',
        'profit_amount',
        'profit_set_by',
        'created_by',
        'last_editor_id',
    ];

    protected function casts(): array
    {
        return [
            'source' => CrmOpportunitySourceEnum::class,
            'status' => CrmOpportunityStatusEnum::class,
            'price' => 'integer',
            'profit_amount' => 'integer',
            'profit_set_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Opportunity $opportunity): void {
            $userId = Auth::id();

            if ($userId) {
                $opportunity->created_by ??= $userId;
                $opportunity->last_editor_id ??= $userId;
            }

            if ($opportunity->profit_amount !== null && $opportunity->profit_set_by === null && $userId) {
                $opportunity->profit_set_by = $userId;
            }
        });

        static::updating(function (Opportunity $opportunity): void {
            $userId = Auth::id();

            if ($userId) {
                $opportunity->last_editor_id = $userId;
            }

            if ($opportunity->isDirty('profit_amount')) {
                $opportunity->profit_set_by = $opportunity->profit_amount === null ? null : $userId;
            }
        });

        static::deleting(function (Opportunity $opportunity): void {
            if ($opportunity->isForceDeleting()) {
                return;
            }

            $opportunity->activities()->each(function (OpportunityActivity $activity): void {
                $activity->delete();
            });
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CustomerContact::class, 'contact_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_editor_id');
    }

    public function profitSetter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profit_set_by');
    }

    public function invoiceLinks(): HasMany
    {
        return $this->hasMany(OpportunityInvoice::class, 'opportunity_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(OpportunityActivity::class, 'opportunity_id');
    }

    public function canViewProfit(?User $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return false;
        }

        if ($user->hasRole('administrator')) {
            return true;
        }

        return $this->profit_set_by !== null && (int) $this->profit_set_by === (int) $user->id;
    }

    public function visibleProfitAmount(?User $user = null): ?int
    {
        if (! $this->canViewProfit($user)) {
            return null;
        }

        return $this->profit_amount;
    }
}
