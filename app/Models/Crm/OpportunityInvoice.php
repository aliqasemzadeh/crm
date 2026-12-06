<?php

namespace App\Models\Crm;

use App\Models\Sepidar\SLS\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class OpportunityInvoice extends Model
{
    protected $table = 'crm_opportunity_invoice';

    protected $fillable = [
        'opportunity_id',
        'invoice_id',
        'invoice_number',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (OpportunityInvoice $link): void {
            $userId = Auth::id();

            if ($userId) {
                $link->created_by ??= $userId;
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

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id', 'InvoiceId');
    }
}
