<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformCommission extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'period_month' => 'date',
            'gross_amount' => 'decimal:4',
            'commission_rate' => 'decimal:4',
            'commission_amount' => 'decimal:4',
            'credit_applied_amount' => 'decimal:4',
            'settled_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function bookingItem(): BelongsTo
    {
        return $this->belongsTo(BookingItem::class);
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by_user_id');
    }
}
