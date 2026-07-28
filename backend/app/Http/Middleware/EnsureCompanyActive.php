<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->isSuperAdmin()) {
            return $next($request);
        }

        abort_unless($user->status === 'active', 403, 'Your user account is not active.');

        $companyId = (int) (
            $request->input('company_id')
            ?: $request->query('company_id')
            ?: $request->attributes->get('active_company_id')
            ?: $user->company_id
            ?: $user->firstActiveCompanyId()
        );

        abort_if($companyId < 1, 403, 'No active company is assigned to your account.');

        $membership = $user->membershipFor($companyId);
        abort_unless($membership && $membership->status === 'active', 403, 'Your access to this company is not active.');
        abort_unless($membership->company?->status === 'active', 403, 'This company is not active.');

        $request->attributes->set('active_company_id', $companyId);

        return $next($request);
    }
}
