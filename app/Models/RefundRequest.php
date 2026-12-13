<?php

namespace App\Models;

use Database\Factories\RefundRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundRequest extends Model
{
    /** @use HasFactory<RefundRequestFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = [
        'account_holder',
        'account_identifier',
    ];

    protected function casts(): array
    {
        return [
            'account_holder' => 'encrypted',
            'account_identifier' => 'encrypted',
            'refund_amount' => 'decimal:4',
            'processed_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }

    public function maskedAccountIdentifier(): string
    {
        $identifier = (string) $this->account_identifier;
        $visibleCharacters = substr($identifier, -4);

        return str_repeat('*', max(0, strlen($identifier) - strlen($visibleCharacters))).$visibleCharacters;
    }
}
