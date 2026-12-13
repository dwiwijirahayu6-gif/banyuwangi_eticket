<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Admin\Services\AuditLogger;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

final class AdminTenantPasswordController extends Controller
{
    use AuthorizesRequests;

    public function update(
        Request $request,
        Tenant $tenant,
        User $user,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $this->authorize('update', $tenant);

        $isTenantAdmin = ($user->role === 'tenant_admin' && (int) $user->tenant_id === $tenant->id)
            || $user->tenantRoles()
                ->where('tenant_id', $tenant->id)
                ->where('role', 'tenant_admin')
                ->exists();

        abort_unless($isTenantAdmin, 404);

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $user->password = $validated['password'];
        $user->save();

        $auditLogger->record(
            'user',
            $user->id,
            'password_reset',
            null,
            ['password_reset' => true],
            $tenant->id,
        );

        return redirect()
            ->route('admin.tenants.edit', $tenant)
            ->with(
                'status',
                'Kata sandi akun '.$user->email.' berhasil diatur ulang. Sampaikan kata sandi baru melalui kanal yang aman.',
            );
    }
}
