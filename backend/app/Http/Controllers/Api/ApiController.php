<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    protected function companyId(Request $request): int
    {
        $user = $request->user();

        $companyId = (int) (
            $request->attributes->get('active_company_id')
            ?: $request->input('company_id')
            ?: $request->query('company_id')
            ?: $user?->company_id
        );

        if ($user?->isSuperAdmin()) {
            abort_if($companyId < 1, 422, 'Choose a company before using this page.');
            abort_unless(
                Company::whereKey($companyId)->where('status', 'active')->exists(),
                422,
                'The selected company is not active.'
            );

            return $companyId;
        }

        if ($companyId < 1) {
            $companyId = (int) ($user?->firstActiveCompanyId() ?: 0);
        }

        abort_if($companyId < 1, 403, 'No active company is assigned to this account.');

        $membership = $user->membershipFor($companyId);
        abort_unless($membership && $membership->status === 'active', 403, 'You do not have active access to this company.');
        abort_unless($membership->company?->status === 'active', 403, 'This company is not active.');

        $request->attributes->set('active_company_id', $companyId);

        return $companyId;
    }

    protected function roleFor(Request $request, ?int $companyId = null): string
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return 'super_admin';
        }

        $companyId ??= $this->companyId($request);

        return (string) $user->roleForCompany($companyId);
    }

    protected function customerIdFor(Request $request, ?int $companyId = null): ?int
    {
        $companyId ??= $this->companyId($request);

        return $request->user()->customerIdForCompany($companyId);
    }

    protected function ensureTenantRecord(int $companyId, object $record): void
    {
        abort_unless((int) $record->company_id === $companyId, 404);
    }
}
