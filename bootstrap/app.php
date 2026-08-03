<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'company.access' => \App\Http\Middleware\CheckCompanyAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $payload = static fn (string $message, int $code, mixed $errors = null) => [
            'status' => false,
            'code' => $code,
            'message' => $message,
            'data' => null,
            'errors' => $errors,
            'meta' => (object) [],
        ];

        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (ValidationException $e, Request $request) use ($payload) {
            if ($request->is('api/*')) return response()->json($payload('Validation failed.', 422, $e->errors()), 422);
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($payload) {
            if ($request->is('api/*')) return response()->json($payload('Unauthenticated.', 401), 401);
        });
        $exceptions->render(function (AuthorizationException $e, Request $request) use ($payload) {
            if ($request->is('api/*')) return response()->json($payload('You are not authorized to perform this action.', 403), 403);
        });
        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($payload) {
            if ($request->is('api/*')) return response()->json($payload('Requested record was not found.', 404), 404);
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($payload) {
            if ($request->is('api/*')) return response()->json($payload($e->getMessage() ?: 'Request failed.', $e->getStatusCode()), $e->getStatusCode());
        });
    })->create();
