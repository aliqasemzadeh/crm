<?php

namespace App\Models\Crm;

use App\Enums\CrmCustomerTypeEnum;
use App\Models\Sepidar\GNR\Party;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Spatie\Tags\HasTags;

class Customer extends Model
{
    use HasTags;
    use SoftDeletes;

    protected $table = 'crm_customers';

    protected $fillable = [
        'title',
        'type',
        'party_id',
        'created_by',
        'last_editor_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => CrmCustomerTypeEnum::class,
            'party_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Customer $customer): void {
            $userId = Auth::id();

            if ($userId) {
                $customer->created_by ??= $userId;
                $customer->last_editor_id ??= $userId;
            }
        });

        static::updating(function (Customer $customer): void {
            $userId = Auth::id();

            if ($userId) {
                $customer->last_editor_id = $userId;
            }
        });

        static::deleting(function (Customer $customer): void {
            if ($customer->isForceDeleting()) {
                return;
            }

            $customer->contacts()->each(function (CustomerContact $contact): void {
                $contact->delete();
            });

            $customer->opportunities()->each(function (Opportunity $opportunity): void {
                $opportunity->delete();
            });
        });
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class, 'customer_id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'customer_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id', 'PartyId');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_editor_id');
    }

    public function displayTitle(): string
    {
        $title = trim((string) ($this->title ?? ''));

        if ($title !== '') {
            return $title;
        }

        return __('app.crm_customer_untitled');
    }

    public function isLinkedToParty(): bool
    {
        return $this->party_id !== null;
    }
}
