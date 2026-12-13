<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    use HasFactory;

    protected $guarded = [];

    public const UPDATED_AT = null;

    public function destinations(): HasMany
    {
        return $this->hasMany(Destination::class);
    }

    public function destination(): HasOne
    {
        return $this->hasOne(Destination::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    public function visitSlots(): HasMany
    {
        return $this->hasMany(VisitSlot::class);
    }

    public function paymentSetting(): HasOne
    {
        return $this->hasOne(TenantPaymentSetting::class);
    }

    public function platformCommissions(): HasMany
    {
        return $this->hasMany(PlatformCommission::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * @return array{label: string, notice: string, tone: string}
     */
    public function statusPresentation(): array
    {
        return match ($this->status) {
            'active' => [
                'label' => 'Aktif',
                'notice' => 'Tenant Anda telah diaktifkan oleh Super Admin.',
                'tone' => 'success',
            ],
            'inactive' => [
                'label' => 'Menunggu Aktivasi',
                'notice' => 'Tenant Anda masih menunggu aktivasi Super Admin.',
                'tone' => 'warning',
            ],
            'suspended' => [
                'label' => 'Ditangguhkan',
                'notice' => 'Akses tenant ditangguhkan. Hubungi Super Admin untuk informasi lebih lanjut.',
                'tone' => 'danger',
            ],
            default => [
                'label' => 'Status Tidak Diketahui',
                'notice' => 'Status tenant belum dapat ditampilkan.',
                'tone' => 'neutral',
            ],
        };
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->attributes['display_name'] ?? $this->name;
    }

    public function getSlugAttribute(): string
    {
        return $this->attributes['slug'] ?? $this->code;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where('code', $value)->orWhere('id', $value)->first() ?? abort(404);
    }
}
