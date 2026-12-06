<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class CustomerContact extends Model
{
    use SoftDeletes;

    protected $table = 'crm_customer_contacts';

    protected $fillable = [
        'customer_id',
        'name',
        'title',
        'phone',
        'created_by',
        'last_editor_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (CustomerContact $contact): void {
            $userId = Auth::id();

            if ($userId) {
                $contact->created_by ??= $userId;
                $contact->last_editor_id ??= $userId;
            }
        });

        static::updating(function (CustomerContact $contact): void {
            $userId = Auth::id();

            if ($userId) {
                $contact->last_editor_id = $userId;
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_editor_id');
    }

    public function displayLabel(): string
    {
        $parts = array_values(array_filter([
            trim((string) $this->name),
            trim((string) ($this->title ?? '')),
            trim((string) ($this->phone ?? '')),
        ], fn (string $part): bool => $part !== '' && $part !== '-'));

        return implode(' — ', $parts);
    }
}
