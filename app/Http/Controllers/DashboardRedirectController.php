<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        // 1. Jika Super Admin, arahkan ke Admin Dashboard
        if ($user?->role === 'super_admin') {
            return $this->redirectWithFeedback($request, 'admin.dashboard');
        }

        // 2. Tenant admin must only be sent to a tenant linked to their account.
        if ($user?->role === 'tenant_admin') {
            $tenant = $user->tenant;

            if ($tenant === null) {
                $tenant = $user->tenantRoles()->with('tenant')->first()?->tenant;
            }

            if ($tenant !== null) {
                $destination = $tenant->destinations()->exists();
                $route = $destination ? 'tenant.dashboard' : 'tenant.onboarding';

                return $this->redirectWithFeedback($request, $route, [
                    'tenant' => $tenant->code ?? $tenant->id,
                ]);
            }
        }

        $tenant = $user?->tenantRoles()
            ->with('tenant')
            ->whereHas('tenant', fn ($query) => $query->whereIn('status', ['active', 'inactive']))
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->first()
            ?->tenant;

        if ($tenant !== null) {
            return $this->redirectWithFeedback($request, 'tenant.dashboard', [
                'tenant' => $tenant->code ?? $tenant->id,
            ]);
        }

        // Customers stay on the public landing page, where login feedback is shown.
        return $this->redirectWithFeedback($request, 'home');
    }

    /**
     * Preserve one-time feedback through the role-based redirect.
     *
     * @param  array<string, int|string>  $parameters
     */
    private function redirectWithFeedback(Request $request, string $route, array $parameters = []): RedirectResponse
    {
        $redirect = redirect()->route($route, $parameters);

        if ($request->session()->has('success')) {
            $redirect->with('success', $request->session()->get('success'));
        }

        return $redirect;
    }
}
