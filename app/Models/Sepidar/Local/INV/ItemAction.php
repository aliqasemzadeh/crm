<?php

namespace App\Models\Sepidar\Local\INV;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemAction extends Model
{
    protected $connection = 'mysql';

    protected $fillable = [
        'item_ref',
        'title',
        'action_date',
        'link',
        'sales_quantity',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'item_ref' => 'integer',
            'action_date' => 'date:Y-m-d',
            'sales_quantity' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
