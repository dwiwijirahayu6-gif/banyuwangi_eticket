<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');
        if (! $tenant instanceof Tenant) {
            $tenant = Tenant::query()->where('code', (string) $tenant)
                ->orWhere('id', (string) $tenant)
                ->first();
        }
        if (! $tenant instanceof Tenant) {
            abort(404);
        }
        if (! in_array($tenant->status, ['active', 'inactive'], true)) {
            abort(403);
        }

        $user = $request->user();
        if ($user === null || ! $user->isActive()) {
            abort(403);
        }

        $isMember = UserTenantRole::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->exists() || (! empty($user->tenant_id) && (int) $user->tenant_id === (int) $tenant->id);

        if (! $isMember) {
            abort(403);
        }

        $context = app(TenantContext::class);
        $context->set($tenant);

        try {
            return $next($request);
        } finally {
            $context->clear();
        }
    }
}
