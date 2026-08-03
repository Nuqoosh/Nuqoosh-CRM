<?php

namespace App\Services;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityLogger
{
    public function log(
        Request $request,
        string $action,
        string $description,
        ?Model $subject = null,
        array $oldValues = [],
        array $newValues = [],
        ?int $companyId = null,
    ): void {
        $user = $request->user();
        $resolvedCompanyId = $companyId ?? $user?->active_company_id;

        if (!$user || !$resolvedCompanyId) {
            return;
        }

        Activity::create([
            'company_id' => $resolvedCompanyId,
            'user_id' => $user->id,
            'action' => $action,
            'description' => $description,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);
    }
}
