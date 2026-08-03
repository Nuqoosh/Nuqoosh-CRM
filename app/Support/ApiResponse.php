<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

trait ApiResponse
{
    protected function success(mixed $data = null, string $message = 'Request completed successfully.', int $code = 200, array $meta = []): JsonResponse
    {
        return response()->json([
            'status' => true,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'errors' => null,
            'meta' => (object) $meta,
        ], $code);
    }

    protected function failure(string $message, int $code = 400, mixed $errors = null, array $meta = []): JsonResponse
    {
        return response()->json([
            'status' => false,
            'code' => $code,
            'message' => $message,
            'data' => null,
            'errors' => $errors,
            'meta' => (object) $meta,
        ], $code);
    }

    protected function paginated(LengthAwarePaginator $paginator, string $message = 'Records retrieved successfully.'): JsonResponse
    {
        return $this->success($paginator->items(), $message, 200, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ]);
    }
}
