<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Withdrawal;
use App\Modules\Admin\Services\ManageWithdrawal;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminWithdrawalController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $validStatus = is_string($status) && in_array($status, Withdrawal::STATUSES, true)
            ? $status
            : null;

        $withdrawals = Withdrawal::query()
            ->with(['tenant.destination', 'approvedBy'])
            ->when($validStatus, fn ($query) => $query->where('status', $validStatus))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin::withdrawals.index', [
            'withdrawals' => $withdrawals,
            'status' => $validStatus,
            'pendingCount' => Withdrawal::where('status', 'pending')->count(),
            'approvedCount' => Withdrawal::where('status', 'approved')->count(),
        ]);
    }

    public function approve(Withdrawal $withdrawal, Request $request, ManageWithdrawal $manager): RedirectResponse
    {
        return $this->process($withdrawal, 'approve', $request, $manager);
    }

    public function reject(Withdrawal $withdrawal, Request $request, ManageWithdrawal $manager): RedirectResponse
    {
        return $this->process($withdrawal, 'reject', $request, $manager);
    }

    public function disburse(Withdrawal $withdrawal, Request $request, ManageWithdrawal $manager): RedirectResponse
    {
        return $this->process($withdrawal, 'disburse', $request, $manager);
    }

    private function process(
        Withdrawal $withdrawal,
        string $action,
        Request $request,
        ManageWithdrawal $manager
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $manager->handle($withdrawal, $action, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = match ($action) {
            'approve' => 'Pengajuan pencairan disetujui.',
            'reject' => 'Pengajuan pencairan ditolak.',
            'disburse' => 'Pencairan ditandai selesai dan mutasi ledger telah dicatat.',
        };

        return back()->with('status', $message);
    }
}
