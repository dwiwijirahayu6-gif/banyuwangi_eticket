<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Gate;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AdminGateController extends Controller
{
    use AuthorizesRequests;

    public function index(): never
    {
        $this->authorize('viewAny', Gate::class);

        abort(403, 'Pengelolaan gerbang tiket dan QR Code telah dipindahkan ke dashboard Admin Tenant.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Gate::class);

        abort(403, 'Pengelolaan gerbang tiket dan QR Code telah dipindahkan ke dashboard Admin Tenant.');
    }

    public function rotate(Gate $gate): RedirectResponse
    {
        $this->authorize('rotateQr', $gate);

        abort(403, 'Pengelolaan gerbang tiket dan QR Code telah dipindahkan ke dashboard Admin Tenant.');
    }

    public function qr(Gate $gate): never
    {
        $this->authorize('view', $gate);

        abort(403, 'Pengelolaan gerbang tiket dan QR Code telah dipindahkan ke dashboard Admin Tenant.');
    }
}
