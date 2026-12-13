<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Destination extends Model
{
    use HasFactory;

    public const OPERATIONAL_OPEN = 'open';

    public const OPERATIONAL_CLOSED = 'closed';

    protected $guarded = [];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'gallery' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    public function gates(): HasMany
    {
        return $this->hasMany(Gate::class);
    }

    public function isTemporarilyClosed(): bool
    {
        return ($this->operational_status ?? self::OPERATIONAL_OPEN) === self::OPERATIONAL_CLOSED;
    }

    public function isOperationalOpen(): bool
    {
        return ! $this->isTemporarilyClosed();
    }

    public function operationalStatusLabel(): string
    {
        return $this->isTemporarilyClosed() ? 'Tutup Sementara' : 'Buka';
    }

    public function isOpen(): bool
    {
        if ($this->isTemporarilyClosed()) {
            return false;
        }

        $timeRange = $this->operatingTimeRange();

        if ($timeRange === null) {
            return true;
        }

        $now = now('Asia/Jakarta');
        $opensAt = $now->copy()->setTimeFromTimeString($timeRange['opens_at']);
        $closesAt = $now->copy()->setTimeFromTimeString($timeRange['closes_at']);

        if ($closesAt->lessThanOrEqualTo($opensAt)) {
            return $now->greaterThanOrEqualTo($opensAt) || $now->lessThan($closesAt);
        }

        return $now->greaterThanOrEqualTo($opensAt) && $now->lessThan($closesAt);
    }

    public function opensAtToday(): string
    {
        return str_replace(':', '.', $this->operatingTimeRange()['opens_at'] ?? '08:00');
    }

    /**
     * @return array{opens_at: string, closes_at: string}|null
     */
    private function operatingTimeRange(): ?array
    {
        if (! preg_match('/(\d{1,2}[:.]\d{2})\s*[-–—]\s*(\d{1,2}[:.]\d{2})/', (string) $this->operating_hours, $matches)) {
            return null;
        }

        $opensAt = str_replace('.', ':', $matches[1]);
        $closesAt = str_replace('.', ':', $matches[2]);

        foreach ([$opensAt, $closesAt] as $time) {
            [$hour, $minute] = array_map('intval', explode(':', $time));

            if ($hour > 23 || $minute > 59) {
                return null;
            }
        }

        return [
            'opens_at' => str_pad($opensAt, 5, '0', STR_PAD_LEFT),
            'closes_at' => str_pad($closesAt, 5, '0', STR_PAD_LEFT),
        ];
    }
}
