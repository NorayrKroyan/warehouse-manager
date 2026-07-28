<?php
namespace App\Services;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DeliveryDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditService
{
    public function log(Request $request, string $action, ?Model $subject = null, array $metadata = []): AuditLog
    {
        $companyId = $request->user()?->company_id;

        if (! $companyId && $subject) {
            $companyId = $subject instanceof Company
                ? $subject->getKey()
                : ($subject->company_id ?? null);

            if (! $companyId && $subject instanceof DeliveryDocument) {
                $companyId = $subject->delivery()->value('company_id');
            }
        }

        return AuditLog::create([
            'company_id' => $companyId,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => $request->ip(),
        ]);
    }
}
