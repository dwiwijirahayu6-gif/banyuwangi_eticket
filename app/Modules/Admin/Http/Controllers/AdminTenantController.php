<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CommissionScheme;
use App\Models\Tenant;
use App\Models\TenantBankAccount;
use App\Models\TicketType;
use App\Models\UserTenantRole;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AdminTenantController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Tenant::class);

        $query = Tenant::with(['destination', 'users' => function ($q) {
            $q->where('role', 'tenant_admin');
        }])->orderBy('id', 'desc');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhereHas('destination', function ($dq) use ($search) {
                        $dq->where('name', 'like', "%{$search}%")
                            ->orWhere('location', 'like', "%{$search}%");
                    })
                    ->orWhereHas('users', function ($uq) use ($search) {
                        $uq->where('email', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status') && in_array($request->input('status'), ['active', 'inactive', 'suspended'], true)) {
            $query->where('status', $request->input('status'));
        }

        $tenants = $query->paginate(15)->withQueryString();

        return view('admin::tenants.index', compact('tenants'));
    }

    public function show(Tenant $tenant): View
    {
        $this->authorize('view', $tenant);

        $tenant->load(['destination', 'visitSlots' => fn ($q) => $q->orderByDesc('visit_date')->limit(5)]);

        $ticketTypes = TicketType::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->orderBy('name')
            ->get();

        $members = UserTenantRole::with('user')->where('tenant_id', $tenant->id)->get();
        $adminUsers = $tenant->users()->where('role', 'tenant_admin')->get();

        $commissions = CommissionScheme::query()
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('valid_from')
            ->get();

        $activeCommission = $commissions->whereNull('valid_to')->first();

        $bankAccounts = TenantBankAccount::query()
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('is_primary')
            ->get();

        return view('admin::tenants.show', compact(
            'tenant',
            'ticketTypes',
            'members',
            'adminUsers',
            'commissions',
            'activeCommission',
            'bankAccounts'
        ));
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('update', $tenant);

        abort(403, 'Super Admin tidak diperbolehkan mengubah profil atau data operasional tenant.');
    }
}
