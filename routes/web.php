<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\SignedSopDownloadController;
use App\Http\Controllers\Web\VersionFileController;
use App\Livewire\AcknowledgementReport;
use App\Livewire\ActivityLogList;
use App\Livewire\CategoryManager;
use App\Livewire\Dashboard;
use App\Livewire\DepartmentManager;
use App\Livewire\NotificationCenter;
use App\Livewire\PendingAcknowledgements;
use App\Livewire\SopForm;
use App\Livewire\SopIndex;
use App\Livewire\SopShow;
use App\Livewire\UserManager;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('web.dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:password-reset')->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', Dashboard::class)->name('web.dashboard');
    Route::get('/sops', SopIndex::class)->name('web.sops.index');
    Route::get('/sops/create', SopForm::class)->name('web.sops.create');
    Route::get('/sops/{sop}', SopShow::class)->name('web.sops.show');
    Route::get('/sops/{sop}/edit', SopForm::class)->name('web.sops.edit');

    Route::get('/sops/{sop}/versions/{version}/download', [VersionFileController::class, 'download'])
        ->scopeBindings()
        ->name('web.versions.download');
    Route::get('/sops/{sop}/versions/{version}/pdf', [VersionFileController::class, 'pdf'])
        ->scopeBindings()
        ->name('web.versions.pdf');

    Route::get('/categories', CategoryManager::class)->name('web.categories');
    Route::get('/departments', DepartmentManager::class)->name('web.departments');
    Route::get('/users', UserManager::class)->name('web.users');
    Route::get('/notifications', NotificationCenter::class)->name('web.notifications');
    Route::get('/activity-logs', ActivityLogList::class)->name('web.activity-logs');
    Route::get('/acknowledgements', AcknowledgementReport::class)->name('web.acknowledgements');
    Route::get('/my/pending-acknowledgements', PendingAcknowledgements::class)->name('web.pending-acknowledgements');
});

Route::get('/storage/sops/{version}', SignedSopDownloadController::class)
    ->middleware('signed')
    ->name('storage.sops');
