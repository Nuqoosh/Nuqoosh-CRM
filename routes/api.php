<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\DocumentTemplateController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/test', fn () => response()->json([
    'status' => true,
    'code' => 200,
    'message' => 'CRM Professional V2 API is working.',
    'data' => ['version' => '2.0.0'],
    'errors' => null,
    'meta' => (object) [],
]));

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);

    // Companies are intentionally available before an active company is selected.
    Route::get('/companies', [CompanyController::class, 'index'])->middleware('permission:companies.view,api');
    Route::post('/companies/select', [CompanyController::class, 'select'])->middleware('permission:companies.switch,api');
    Route::post('/companies', [CompanyController::class, 'store'])->middleware('permission:companies.create,api');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->middleware('permission:companies.view,api');
    Route::put('/companies/{company}', [CompanyController::class, 'update'])->middleware('permission:companies.manage.settings,api');
    Route::patch('/companies/{company}/deactivate', [CompanyController::class, 'deactivate'])->middleware('permission:companies.deactivate,api');

    // User management is scoped and hierarchy-protected inside UserController.
    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view,api');
    Route::get('/users/assignable-roles', [UserController::class, 'assignableRoles'])->middleware('permission:roles.assign,api');
    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create,api');
    Route::put('/users/{id}', [UserController::class, 'update'])->middleware('permission:users.edit,api');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->middleware('permission:users.deactivate,api');
    Route::patch('/users/{id}/restore', [UserController::class, 'restore'])->middleware('permission:users.reactivate,api');

    // Tasks may span assigned companies; controller enforces company/user scope.
    Route::get('/tasks', [TaskController::class, 'index'])->middleware('permission:tasks.view.own,api');
    Route::get('/tasks/assignable-users', [TaskController::class, 'assignableUsers'])->middleware('permission:tasks.create,api');
    Route::post('/tasks', [TaskController::class, 'store'])->middleware('permission:tasks.create,api');
    Route::patch('/tasks/{id}/status', [TaskController::class, 'updateStatus'])->middleware('permission:tasks.update.status,api');
    Route::delete('/tasks/{id}', [TaskController::class, 'destroy'])->middleware('permission:tasks.delete,api');

    Route::middleware('company.access')->group(function () {
        Route::get('/search', SearchController::class);
        Route::get('/analytics', [AnalyticsController::class, 'index'])->middleware('permission:analytics.view,api');
        Route::get('/activities', [ActivityController::class, 'index'])->middleware('permission:audit-logs.view,api');

        Route::get('/clients', [ClientController::class, 'index'])->middleware('permission:clients.view,api');
        Route::post('/clients', [ClientController::class, 'store'])->middleware('permission:clients.create,api');
        Route::get('/clients/{id}', [ClientController::class, 'show'])->middleware('permission:clients.view,api');
        Route::put('/clients/{id}', [ClientController::class, 'update'])->middleware('permission:clients.edit,api');
        Route::delete('/clients/{id}', [ClientController::class, 'destroy'])->middleware('permission:clients.archive,api');
        Route::patch('/clients/{id}/restore', [ClientController::class, 'restore'])->middleware('permission:clients.restore,api');

        Route::get('/document-template-categories', [DocumentTemplateController::class, 'categories'])->middleware('permission:templates.view,api');
        Route::get('/document-templates', [DocumentTemplateController::class, 'index'])->middleware('permission:templates.view,api');
        Route::post('/document-templates', [DocumentTemplateController::class, 'store'])->middleware('permission:templates.create,api');
        Route::get('/document-templates/{id}', [DocumentTemplateController::class, 'show'])->middleware('permission:templates.view,api');
        Route::put('/document-templates/{id}', [DocumentTemplateController::class, 'update'])->middleware('permission:templates.edit,api');
        Route::get('/document-templates/{id}/versions', [DocumentTemplateController::class, 'versions'])->middleware('permission:templates.view,api');
        Route::post('/document-templates/{id}/duplicate', [DocumentTemplateController::class, 'duplicate'])->middleware('permission:templates.duplicate,api');
        Route::delete('/document-templates/{id}', [DocumentTemplateController::class, 'destroy'])->middleware('permission:templates.archive,api');
        Route::patch('/document-templates/{id}/restore', [DocumentTemplateController::class, 'restore'])->middleware('permission:templates.restore,api');

        Route::get('/documents', [DocumentController::class, 'index'])->middleware('permission:documents.view,api');
        Route::post('/documents/generate', [DocumentController::class, 'generate'])->middleware('permission:documents.generate,api');
        Route::get('/documents/{id}', [DocumentController::class, 'show'])->middleware('permission:documents.view,api');
        Route::get('/documents/download/{id}', [DocumentController::class, 'download'])->middleware('permission:documents.download,api');
        Route::patch('/documents/{id}/approve', [DocumentController::class, 'approve'])->middleware('permission:documents.approve,api');
        Route::delete('/documents/{id}', [DocumentController::class, 'destroy'])->middleware('permission:documents.archive,api');
        Route::patch('/documents/{id}/restore', [DocumentController::class, 'restore'])->middleware('permission:documents.restore,api');
    });
});
