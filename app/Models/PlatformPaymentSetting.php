<?php

namespace App\Models;

use Database\Factories\PlatformPaymentSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlatformPaymentSetting extends Model
{
    /** @use HasFactory<PlatformPaymentSettingFactory> */
    use HasFactory;

    public const COMMISSION_QRIS_KEY = 'commission_qris';

    protected $fillable = [
        'setting_key',
        'qris_image_path',
        'updated_by_user_id',
    ];
}
