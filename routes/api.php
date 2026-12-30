<?php

use App\Http\Controllers\Api\V1\AcknowledgementController;
use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SopController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VersionController;
use App\Http\Controllers\Api\V1\VersionDownloadController;
use App\Http\Controllers\Api\V1\VersionWorkflowController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 — prefix /api/v1 (diatur di bootstrap/app.php)
|--------------------------------------------------------------------------
*/

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    // Autentikasi & profil
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/auth/password', [AuthController::class, 'updatePassword']);

    // Kategori SOP
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::middleware('permission:categories.create')->post('/categories', [CategoryController::class, 'store']);
    Route::middleware('permission:categories.update')->put('/categories/{category}', [CategoryController::class, 'update']);
    Route::middleware('permission:categories.delete')->delete('/categories/{category}', [CategoryController::class, 'destroy']);

    // Departemen
    Route::get('/departments', [DepartmentController::class, 'index']);
    Route::middleware('permission:departments.manage')->group(function (): void {
        Route::post('/departments', [DepartmentController::class, 'store']);
        Route::put('/departments/{department}', [DepartmentController::class, 'update']);
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy']);
    });

    // Master SOP
    Route::get('/sops', [SopController::class, 'index']);
    Route::post('/sops', [SopController::class, 'store']);
    Route::get('/sops/{sop}', [SopController::class, 'show']);
    Route::patch('/sops/{sop}', [SopController::class, 'update']);
    Route::delete('/sops/{sop}', [SopController::class, 'destroy']);
    Route::post('/sops/{sop}/restore', [SopController::class, 'restore'])->withTrashed();
    Route::get('/sops/{sop}/acknowledgements', [AcknowledgementController::class, 'report']);

    // Versi & workflow
    Route::get('/sops/{sop}/versions', [VersionController::class, 'index']);
    Route::post('/sops/{sop}/versions', [VersionController::class, 'store']);

    Route::get('/versions/{version}', [VersionController::class, 'show']);
    Route::patch('/versions/{version}', [VersionController::class, 'update']);
    Route::delete('/versions/{version}', [VersionController::class, 'destroy']);
    Route::post('/versions/{version}/submit', [VersionWorkflowController::class, 'submit']);
    Route::post('/versions/{version}/approve', [VersionWorkflowController::class, 'approve']);
    Route::post('/versions/{version}/reject', [VersionWorkflowController::class, 'reject']);
    Route::post('/versions/{version}/publish', [VersionWorkflowController::class, 'publish']);
    Route::post('/versions/{version}/archive', [VersionWorkflowController::class, 'archive']);
    Route::get('/versions/{version}/download', [VersionDownloadController::class, 'download']);
    Route::get('/versions/{version}/pdf', [VersionDownloadController::class, 'pdf']);
    Route::post('/versions/{version}/acknowledge', [AcknowledgementController::class, 'acknowledge']);

    // Konfirmasi baca milik pengguna
    Route::get('/me/pending-acknowledgements', [AcknowledgementController::class, 'pending']);

    // Pengguna & role
    Route::middleware('permission:users.view')->group(function (): void {
        Route::get('/users', [UserController::class, 'index']);
        Route::get('/users/{user}', [UserController::class, 'show']);
    });
    Route::middleware('permission:users.manage')->group(function (): void {
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
        Route::put('/users/{user}/roles', [UserController::class, 'syncRoles']);
    });
    Route::middleware('permission:roles.view')->group(function (): void {
        Route::get('/roles', [RoleController::class, 'index']);
        Route::get('/permissions', [RoleController::class, 'permissions']);
    });

    // Audit trail
    Route::middleware('permission:activity-log.view')->get('/activity-logs', [ActivityLogController::class, 'index']);

    // Notifikasi
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);
});
