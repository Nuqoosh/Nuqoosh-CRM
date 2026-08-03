<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckCompanyAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return response()->json($this->payload('Unauthenticated.', 401), 401);
        }

        $companyId = (int) $user->active_company_id;
        if (!$companyId) {
            return response()->json($this->payload('Select an active company to continue.', 409), 409);
        }

        $hasAccess = $user->companies()
            ->where('companies.id', $companyId)
            ->where('companies.is_active', true)
            ->exists();

        if (!$hasAccess) {
            $user->forceFill(['active_company_id' => null])->save();
            return response()->json($this->payload('Your active company is unavailable or access has been revoked.', 403), 403);
        }

        return $next($request);
    }

    private function payload(string $message, int $code): array
    {
        return [
            'status' => false,
            'code' => $code,
            'message' => $message,
            'data' => null,
            'errors' => null,
            'meta' => (object) [],
        ];
    }
}
