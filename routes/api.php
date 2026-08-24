<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\CustomerRequestController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\DocumentTemplateController;
use App\Http\Controllers\Api\FollowUpController;
use App\Http\Controllers\Api\MeetingController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\RolePermissionController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/test', fn () => response()->json([
    'status'=>true,'code'=>200,'message'=>'Nuqoosh CRM Professional V3 API is working.','data'=>['version'=>'3.0.0','edition'=>'Enterprise RBAC + Projects + Operations'],'errors'=>null,'meta'=>(object)[],
]));
Route::post('/login',[AuthController::class,'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function(){
    Route::get('/me',[AuthController::class,'me']);
    Route::post('/logout',[AuthController::class,'logout']);
    Route::post('/logout-all',[AuthController::class,'logoutAll']);
    Route::get('/dashboard',[DashboardController::class,'index'])->middleware('permission:dashboard.view,api');

    // Companies are available before an active company is selected.
    Route::get('/companies',[CompanyController::class,'index'])->middleware('permission:companies.view,api');
    Route::post('/companies/select',[CompanyController::class,'select'])->middleware('permission:companies.switch,api');
    Route::post('/companies',[CompanyController::class,'store'])->middleware('permission:companies.create,api');
    Route::get('/companies/{company}',[CompanyController::class,'show'])->middleware('permission:companies.view,api');
    Route::put('/companies/{company}',[CompanyController::class,'update'])->middleware('permission:companies.manage.settings,api');
    Route::patch('/companies/{company}/deactivate',[CompanyController::class,'deactivate'])->middleware('permission:companies.deactivate,api');

    // Dynamic users / roles.
    Route::get('/users',[UserController::class,'index'])->middleware('permission:users.view,api');
    Route::get('/users/assignable-roles',[UserController::class,'assignableRoles'])->middleware('permission:roles.assign,api');
    Route::post('/users',[UserController::class,'store'])->middleware('permission:users.create,api');
    Route::put('/users/{id}',[UserController::class,'update'])->middleware('permission:users.edit,api');
    Route::delete('/users/{id}',[UserController::class,'destroy'])->middleware('permission:users.deactivate,api');
    Route::patch('/users/{id}/restore',[UserController::class,'restore'])->middleware('permission:users.reactivate,api');

    Route::get('/roles',[RolePermissionController::class,'index'])->middleware('permission:roles.view,api');
    Route::get('/permissions',[RolePermissionController::class,'permissions'])->middleware('permission:roles.view,api');
    Route::post('/roles',[RolePermissionController::class,'store'])->middleware('permission:roles.manage,api');
    Route::put('/roles/{id}',[RolePermissionController::class,'update'])->middleware('permission:roles.manage,api');
    Route::delete('/roles/{id}',[RolePermissionController::class,'destroy'])->middleware('permission:roles.manage,api');

    // Notifications are user-scoped and never expose other users' data.
    Route::get('/notifications',[NotificationController::class,'index'])->middleware('permission:notifications.view,api');
    Route::patch('/notifications/read-all',[NotificationController::class,'markAllRead'])->middleware('permission:notifications.view,api');
    Route::patch('/notifications/{id}/read',[NotificationController::class,'markRead'])->middleware('permission:notifications.view,api');

    Route::middleware('company.access')->group(function(){
        Route::get('/search',SearchController::class);
        Route::get('/analytics',[AnalyticsController::class,'index'])->middleware('permission:analytics.view,api');
        Route::get('/activities',[ActivityController::class,'index'])->middleware('permission:audit-logs.view,api');

        Route::get('/clients',[ClientController::class,'index'])->middleware('permission:clients.view,api');
        Route::post('/clients',[ClientController::class,'store'])->middleware('permission:clients.create,api');
        Route::get('/clients/{id}',[ClientController::class,'show'])->middleware('permission:clients.view,api');
        Route::put('/clients/{id}',[ClientController::class,'update'])->middleware('permission:clients.edit,api');
        Route::delete('/clients/{id}',[ClientController::class,'destroy'])->middleware('permission:clients.archive,api');
        Route::patch('/clients/{id}/restore',[ClientController::class,'restore'])->middleware('permission:clients.restore,api');

        // Projects: module visibility plus assignment-level data scope in controller.
        Route::get('/projects',[ProjectController::class,'index'])->middleware('permission:projects.view.all|projects.view.assigned,api');
        Route::get('/projects/assignable-users',[ProjectController::class,'assignableUsers'])->middleware('permission:projects.team.manage|projects.create,api');
        Route::post('/projects',[ProjectController::class,'store'])->middleware('permission:projects.create,api');
        Route::get('/projects/{id}',[ProjectController::class,'show'])->middleware('permission:projects.view.all|projects.view.assigned,api');
        Route::put('/projects/{id}',[ProjectController::class,'update'])->middleware('permission:projects.update.all|projects.update.assigned,api');
        Route::put('/projects/{id}/members',[ProjectController::class,'syncMembers'])->middleware('permission:projects.team.manage,api');
        Route::delete('/projects/{id}',[ProjectController::class,'destroy'])->middleware('permission:projects.delete,api');

        // Tasks: developers/designers see ONLY assigned tasks; PM sees tasks in managed projects.
        Route::get('/tasks',[TaskController::class,'index'])->middleware('permission:tasks.view.all|tasks.view.projects|tasks.view.assigned|tasks.view.own,api');
        Route::get('/tasks/assignable-users',[TaskController::class,'assignableUsers'])->middleware('permission:tasks.create,api');
        Route::post('/tasks',[TaskController::class,'store'])->middleware('permission:tasks.create,api');
        Route::get('/tasks/{id}',[TaskController::class,'show'])->middleware('permission:tasks.view.all|tasks.view.projects|tasks.view.assigned|tasks.view.own,api');
        Route::put('/tasks/{id}',[TaskController::class,'update'])->middleware('permission:tasks.edit,api');
        Route::patch('/tasks/{id}/status',[TaskController::class,'updateStatus'])->middleware('permission:tasks.update.status,api');
        Route::post('/tasks/{id}/comments',[TaskController::class,'addComment'])->middleware('permission:tasks.comment,api');
        Route::post('/tasks/{id}/attachments',[TaskController::class,'addAttachment'])->middleware('permission:tasks.attachments,api');
        Route::get('/tasks/{taskId}/attachments/{attachmentId}',[TaskController::class,'downloadAttachment'])->middleware('permission:tasks.attachments,api');
        Route::delete('/tasks/{id}',[TaskController::class,'destroy'])->middleware('permission:tasks.delete,api');

        // Contract module — fully hidden in frontend without contracts.view and hard-blocked here.
        Route::get('/contracts',[ContractController::class,'index'])->middleware('permission:contracts.view,api');
        Route::post('/contracts/generate',[DocumentController::class,'generate'])->middleware('permission:contracts.create,api');
        Route::get('/contracts/{id}',[ContractController::class,'show'])->middleware('permission:contracts.view,api');
        Route::put('/contracts/{id}',[ContractController::class,'update'])->middleware('permission:contracts.edit,api');
        Route::patch('/contracts/{id}/approve',[ContractController::class,'approve'])->middleware('permission:contracts.approve,api');
        Route::get('/contracts/{id}/download',[DocumentController::class,'download'])->middleware('permission:contracts.download,api');
        Route::delete('/contracts/{id}',[ContractController::class,'destroy'])->middleware('permission:contracts.delete,api');

        // Documents remain separate; DocumentController also blocks contract-like records for unauthorized roles.
        Route::get('/document-template-categories',[DocumentTemplateController::class,'categories'])->middleware('permission:templates.view,api');
        Route::get('/document-templates',[DocumentTemplateController::class,'index'])->middleware('permission:templates.view,api');
        Route::post('/document-templates',[DocumentTemplateController::class,'store'])->middleware('permission:templates.create,api');
        Route::get('/document-templates/{id}',[DocumentTemplateController::class,'show'])->middleware('permission:templates.view,api');
        Route::put('/document-templates/{id}',[DocumentTemplateController::class,'update'])->middleware('permission:templates.edit,api');
        Route::get('/document-templates/{id}/versions',[DocumentTemplateController::class,'versions'])->middleware('permission:templates.view,api');
        Route::post('/document-templates/{id}/duplicate',[DocumentTemplateController::class,'duplicate'])->middleware('permission:templates.duplicate,api');
        Route::delete('/document-templates/{id}',[DocumentTemplateController::class,'destroy'])->middleware('permission:templates.archive,api');
        Route::patch('/document-templates/{id}/restore',[DocumentTemplateController::class,'restore'])->middleware('permission:templates.restore,api');

        Route::get('/documents',[DocumentController::class,'index'])->middleware('permission:documents.view,api');
        Route::post('/documents/generate',[DocumentController::class,'generate'])->middleware('permission:documents.generate,api');
        Route::get('/documents/{id}',[DocumentController::class,'show'])->middleware('permission:documents.view,api');
        Route::get('/documents/download/{id}',[DocumentController::class,'download'])->middleware('permission:documents.download,api');
        Route::patch('/documents/{id}/approve',[DocumentController::class,'approve'])->middleware('permission:documents.approve,api');
        Route::delete('/documents/{id}',[DocumentController::class,'destroy'])->middleware('permission:documents.archive,api');
        Route::patch('/documents/{id}/restore',[DocumentController::class,'restore'])->middleware('permission:documents.restore,api');

        Route::get('/meetings',[MeetingController::class,'index'])->middleware('permission:meetings.view,api');
        Route::post('/meetings',[MeetingController::class,'store'])->middleware('permission:meetings.create,api');
        Route::get('/meetings/{id}',[MeetingController::class,'show'])->middleware('permission:meetings.view,api');
        Route::put('/meetings/{id}',[MeetingController::class,'update'])->middleware('permission:meetings.edit,api');
        Route::delete('/meetings/{id}',[MeetingController::class,'destroy'])->middleware('permission:meetings.delete,api');

        Route::get('/follow-ups',[FollowUpController::class,'index'])->middleware('permission:followups.view,api');
        Route::post('/follow-ups',[FollowUpController::class,'store'])->middleware('permission:followups.create,api');
        Route::put('/follow-ups/{id}',[FollowUpController::class,'update'])->middleware('permission:followups.update,api');
        Route::delete('/follow-ups/{id}',[FollowUpController::class,'destroy'])->middleware('permission:followups.delete,api');

        Route::get('/requests',[CustomerRequestController::class,'index'])->middleware('permission:requests.view,api');
        Route::post('/requests',[CustomerRequestController::class,'store'])->middleware('permission:requests.create,api');
        Route::put('/requests/{id}',[CustomerRequestController::class,'update'])->middleware('permission:requests.update,api');
        Route::delete('/requests/{id}',[CustomerRequestController::class,'destroy'])->middleware('permission:requests.delete,api');
    });
});
