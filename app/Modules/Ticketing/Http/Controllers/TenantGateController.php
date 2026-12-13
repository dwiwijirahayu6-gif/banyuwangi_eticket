<?php

namespace App\Modules\Ticketing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Gate;
use App\Models\Tenant;
use App\Modules\Admin\Services\QrCodeSvg;
use App\Modules\Admin\Services\QrTokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class TenantGateController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private QrTokenService $qr,
        private QrCodeSvg $svg
    ) {}

    public function index(Tenant $tenant): View
    {
        $this->authorize('viewAny', Gate::class);

        $destinations = $tenant->destinations()->orderBy('name')->get();
        $gates = Gate::query()
            ->whereHas('destination', fn ($q) => $q->where('tenant_id', $tenant->id))
            ->with(['destination', 'activeToken'])
            ->orderByDesc('id')
            ->get();

        return view('ticketing::tenant.gates.index', compact('tenant', 'destinations', 'gates'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('create', Gate::class);

        $data = $request->validate([
            'destination_id' => [
                'required',
                'integer',
                Rule::exists('destinations', 'id')->where('tenant_id', $tenant->id),
            ],
            'code' => [
                'required',
                'alpha_dash',
                'max:30',
                Rule::unique('gates', 'code')->where('destination_id', $request->input('destination_id')),
            ],
            'label' => ['required', 'string', 'max:60'],
            'zone' => ['nullable', 'string', 'max:60'],
        ], [
            'destination_id.required' => 'Destinasi wajib dipilih.',
            'destination_id.exists' => 'Destinasi tidak valid untuk tenant Anda.',
            'code.required' => 'Kode gerbang wajib diisi.',
            'code.alpha_dash' => 'Kode gerbang hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
            'code.unique' => 'Kode gerbang sudah digunakan pada destinasi ini.',
            'label.required' => 'Nama gerbang wajib diisi.',
        ]);

        (new Gate)->forceFill([
            'destination_id' => $data['destination_id'],
            'code' => $data['code'],
            'label' => $data['label'],
            'zone' => $data['zone'] ?? null,
            'status' => 'active',
        ])->save();

        return redirect()
            ->route('tenant.gerbang-tiket', ['tenant' => $tenant->code])
            ->with('success', 'Gerbang tiket berhasil ditambahkan.');
    }

    public function toggle(Tenant $tenant, Gate $gate): RedirectResponse
    {
        $this->authorize('update', $gate);

        $nextStatus = $gate->isActive() ? 'inactive' : 'active';
        $gate->forceFill(['status' => $nextStatus])->save();

        $label = $nextStatus === 'active' ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('tenant.gerbang-tiket', ['tenant' => $tenant->code])
            ->with('success', "Gerbang {$gate->label} berhasil {$label}.");
    }

    public function rotate(Tenant $tenant, Gate $gate): RedirectResponse
    {
        $this->authorize('rotateQr', $gate);

        $plain = $this->qr->rotate($gate);

        return redirect()
            ->route('tenant.gerbang-tiket.qr', [
                'tenant' => $tenant->code,
                'gate' => $gate->id,
            ])
            ->with('qr_plain', $plain)
            ->with('success', 'QR gerbang berhasil diterbitkan. Silakan cetak atau unduh sekarang.');
    }

    public function qr(Tenant $tenant, Gate $gate): View
    {
        $this->authorize('view', $gate);

        $gate->load(['destination', 'activeToken']);

        $plain = session('qr_plain');
        $url = is_string($plain) ? url('/q/'.$plain) : null;
        $svg = $url !== null ? $this->svg->render($url) : null;

        return view('ticketing::tenant.gates.qr', compact('tenant', 'gate', 'url', 'svg'));
    }
}
