<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\PlatformPaymentSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Admin\Services\SettlePlatformCommissionPeriod;
use App\Services\PlatformCommissionService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

final class AdminPlatformCommissionController extends Controller
{
    public function index(Request $request, PlatformCommissionService $commissions): View
    {
        $validated = $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
        ], [
            'period.date_format' => 'Periode harus menggunakan format bulan dan tahun.',
        ]);
        $period = Carbon::parse(($validated['period'] ?? now('Asia/Jakarta')->format('Y-m')).'-01', 'Asia/Jakarta')
            ->startOfMonth();
        $monthlySummary = $commissions->monthlySummary($period);
        $platformQrisSetting = PlatformPaymentSetting::query()
            ->where('setting_key', PlatformPaymentSetting::COMMISSION_QRIS_KEY)
            ->first();

        return view('admin::commissions.index', [
            'period' => $period,
            'monthlySummary' => $monthlySummary,
            'platformQrisSetting' => $platformQrisSetting,
            'platformQrisImageUrl' => $platformQrisSetting?->qris_image_path
                ? Storage::disk('public')->url($platformQrisSetting->qris_image_path)
                : null,
            'grossRevenue' => (float) $monthlySummary->sum('gross_revenue'),
            'commissionTotal' => (float) $monthlySummary->sum('total_commission'),
            'commissionPaid' => (float) $monthlySummary->sum('paid_commission'),
            'commissionDue' => (float) $monthlySummary->sum('due_commission'),
        ]);
    }

    public function storeQris(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
            'qris_image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'period.date_format' => 'Periode harus menggunakan format bulan dan tahun.',
            'qris_image.required' => 'Pilih gambar QRIS platform terlebih dahulu.',
            'qris_image.image' => 'File harus berupa gambar.',
            'qris_image.mimes' => 'Format QRIS yang didukung adalah JPG, PNG, atau WebP.',
            'qris_image.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $imagePath = $validated['qris_image']->store('platform/commission-qris', 'public');

        if (! is_string($imagePath)) {
            return back()->withInput()->withErrors([
                'qris_image' => 'Gambar QRIS gagal disimpan. Silakan coba kembali.',
            ]);
        }

        $setting = PlatformPaymentSetting::query()->firstOrCreate([
            'setting_key' => PlatformPaymentSetting::COMMISSION_QRIS_KEY,
        ]);
        $previousImagePath = $setting->qris_image_path;
        $setting->fill([
            'qris_image_path' => $imagePath,
            'updated_by_user_id' => $actor->id,
        ])->save();

        if ($previousImagePath && $previousImagePath !== $imagePath) {
            Storage::disk('public')->delete($previousImagePath);
        }

        return redirect()
            ->route('admin.platform-commissions.index', [
                'period' => $validated['period'] ?? now('Asia/Jakarta')->format('Y-m'),
            ])
            ->with('status', 'QRIS statis platform berhasil disimpan.');
    }

    public function settle(
        Request $request,
        Tenant $tenant,
        SettlePlatformCommissionPeriod $settlement,
    ): RedirectResponse {
        $validated = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
        ], [
            'period.required' => 'Periode tagihan wajib dipilih.',
            'period.date_format' => 'Periode harus menggunakan format bulan dan tahun.',
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $period = Carbon::parse($validated['period'].'-01', 'Asia/Jakarta')->startOfMonth();

        try {
            $amount = $settlement->handle($tenant, $period, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.platform-commissions.index', ['period' => $period->format('Y-m')])
            ->with('status', $amount > 0
                ? 'Tagihan komisi sebesar Rp '.number_format($amount, 0, ',', '.').' ditandai lunas.'
                : 'Tagihan periode ini ditutup menggunakan kredit refund yang tersedia.');
    }
}
