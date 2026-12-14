<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\PlatformPaymentSetting;
use App\Models\Tenant;
use App\Services\PlatformCommissionService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

final class TenantPlatformCommissionController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Tenant $tenant, PlatformCommissionService $commissions): View
    {
        $this->authorize('manageTenantSettings', $tenant);

        $validated = $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
        ], [
            'period.date_format' => 'Periode harus menggunakan format bulan dan tahun.',
        ]);
        $period = Carbon::parse(($validated['period'] ?? now('Asia/Jakarta')->format('Y-m')).'-01', 'Asia/Jakarta')
            ->startOfMonth();
        $monthlySummary = $commissions->monthlySummary($period, $tenant->id)->first();
        $platformQrisSetting = PlatformPaymentSetting::query()
            ->where('setting_key', PlatformPaymentSetting::COMMISSION_QRIS_KEY)
            ->first();

        return view('payments::tenant.commissions.index', [
            'tenant' => $tenant,
            'period' => $period,
            'summary' => $monthlySummary,
            'platformQrisImageUrl' => $platformQrisSetting?->qris_image_path
                ? Storage::disk('public')->url($platformQrisSetting->qris_image_path)
                : null,
        ]);
    }
}
