<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('health', [SystemController::class, 'health']);
Route::post('system/migrate', [SystemController::class, 'migrate']);

Route::middleware('throttle:20,1')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::get('invitations/{token}', [TeamController::class, 'showInvite']);
    Route::post('invitations/{token}/accept', [TeamController::class, 'acceptInvite']);
});

Route::middleware(['auth:sanctum', 'org'])->group(function () {
    Route::get('me', [AuthController::class, 'me'])->name('me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('auth/password', [AuthController::class, 'changePassword'])->name('password.change');
    Route::get('billing', [BillingController::class, 'show'])->name('billing.show');

    Route::get('team', [TeamController::class, 'index']);
    Route::middleware('perm:manage_team')->group(function () {
        Route::post('team/invitations', [TeamController::class, 'invite']);
        Route::delete('team/invitations/{invitation}', [TeamController::class, 'cancelInvite']);
        Route::patch('team/users/{user}', [TeamController::class, 'update']);
    });
});

Route::middleware(['auth:sanctum', 'superadmin'])->prefix('admin')->group(function () {
    Route::get('organisations', [AdminController::class, 'organisations']);
    Route::post('organisations/{organisation}/extend-trial', [AdminController::class, 'extendTrial']);
    Route::post('organisations/{organisation}/mark-paid', [AdminController::class, 'markPaid']);
});
