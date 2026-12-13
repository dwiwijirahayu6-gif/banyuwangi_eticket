<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformCommissionCredit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'available_from_period' => 'date',
            'credit_amount' => 'decimal:4',
            'remaining_amount' => 'decimal:4',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function platformCommission(): BelongsTo
    {
        return $this->belongsTo(PlatformCommission::class);
    }
}
