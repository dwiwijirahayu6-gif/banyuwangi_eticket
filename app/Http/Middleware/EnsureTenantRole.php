<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTenantRole
{
    public function __construct(private TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $tenantId = $this->tenantContext->id();
        $tenantRoles = $user->tenantRoles()
            ->where('tenant_id', $tenantId)
            ->where('role', 'tenant_admin')
            ->pluck('role')
            ->all();

        if ($user->role === 'tenant_admin' && (int) $user->tenant_id === $tenantId) {
            $tenantRoles[] = 'tenant_admin';
        }

        $tenantRoles = array_values(array_unique($tenantRoles));
        $request->attributes->set('tenant.roles', $tenantRoles);

        abort_if(array_intersect($allowedRoles, $tenantRoles) === [], 403);

        return $next($request);
    }
}
