<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\RefundRequest;
use App\Models\User;
use App\Services\ProcessRefund;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AdminRefundController extends Controller
{
    public function index(): View
    {
        $refundRequests = RefundRequest::query()
            ->whereNull('tenant_id')
            ->with(['booking', 'tenant', 'processedBy'])
            ->latest('id')
            ->paginate(20);

        return view('admin::refunds.index', [
            'refundRequests' => $refundRequests,
        ]);
    }

    public function process(
        Request $request,
        RefundRequest $refundRequest,
        ProcessRefund $processor,
    ): RedirectResponse {
        abort_unless($refundRequest->tenant_id === null, 404);

        $validated = $request->validate([
            'transfer_reference' => ['required', 'string', 'max:150'],
        ], [
            'transfer_reference.required' => 'Nomor referensi transfer refund wajib diisi.',
            'transfer_reference.max' => 'Nomor referensi transfer maksimal 150 karakter.',
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $processor->handle($refundRequest, $actor, $validated['transfer_reference']);
        } catch (DomainException $exception) {
            return redirect()
                ->route('admin.refunds.index')
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.refunds.index')
            ->with('success', 'Refund telah ditandai selesai. Simpan referensi transfer untuk keperluan audit.');
    }
}
