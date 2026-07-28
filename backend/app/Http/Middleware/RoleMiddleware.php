<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        if ($user->isSuperAdmin()) {
            abort_unless(
                in_array('super_admin', $roles, true),
                403,
                'You do not have permission to perform this action.'
            );

            return $next($request);
        }

        $companyId = (int) (
            $request->input('company_id')
            ?: $request->query('company_id')
            ?: $request->attributes->get('active_company_id')
            ?: $user->company_id
            ?: $user->firstActiveCompanyId()
        );

        abort_if($companyId < 1, 403, 'No company is selected.');

        $membership = $user->membershipFor($companyId);
        abort_unless(
            $membership
            && $membership->status === 'active'
            && in_array($membership->role, $roles, true),
            403,
            'You do not have permission to perform this action.'
        );

        $request->attributes->set('active_company_id', $companyId);

        return $next($request);
    }
}
