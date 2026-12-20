<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BoqController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('health', [SystemController::class, 'health']);
Route::post('system/migrate', [SystemController::class, 'migrate']);

Route::middleware('throttle:20,1')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/demo', [AuthController::class, 'demo'])->middleware('throttle:6,1');
    Route::get('invitations/{token}', [TeamController::class, 'showInvite']);
    Route::post('invitations/{token}/accept', [TeamController::class, 'acceptInvite']);
});

// Signed links (no login header) for photos and CSV downloads.
Route::middleware('signed')->group(function () {
    Route::get('files/photos/{photo}', [DailyReportController::class, 'photoFile'])->name('photos.file');
    Route::get('files/boq/{project}', [BoqController::class, 'export'])->name('boq.export');
    Route::get('files/estimate/{project}', [EstimateController::class, 'export'])->name('estimate.export');
    Route::get('files/modules/{record}/{field}', [ModuleController::class, 'file'])->name('modules.file');
});

Route::middleware(['auth:sanctum', 'org'])->group(function () {
    Route::get('me', [AuthController::class, 'me'])->name('me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('auth/password', [AuthController::class, 'changePassword'])->name('password.change');
    Route::post('auth/demo/switch', [AuthController::class, 'demoSwitch'])->name('demo.switch');
    Route::get('billing', [BillingController::class, 'show'])->name('billing.show');

    Route::get('team', [TeamController::class, 'index']);
    Route::middleware('perm:manage_team')->group(function () {
        Route::post('team/invitations', [TeamController::class, 'invite']);
        Route::delete('team/invitations/{invitation}', [TeamController::class, 'cancelInvite']);
        Route::patch('team/users/{user}', [TeamController::class, 'update']);
    });

    Route::get('dashboard', DashboardController::class);

    // Sites
    Route::get('projects', [ProjectController::class, 'index']);
    Route::get('projects/{project}', [ProjectController::class, 'show']);
    Route::middleware('perm:manage_projects')->group(function () {
        Route::post('projects', [ProjectController::class, 'store']);
        Route::post('sample-data', [ProjectController::class, 'loadSample']);
        Route::put('projects/{project}', [ProjectController::class, 'update']);
    });

    // Daily progress reports
    Route::get('reports', [DailyReportController::class, 'index']);
    Route::get('reports/{report}', [DailyReportController::class, 'show']);
    Route::post('reports', [DailyReportController::class, 'store'])->middleware('perm:write_dpr');
    Route::put('reports/{report}', [DailyReportController::class, 'update']);
    Route::delete('reports/{report}', [DailyReportController::class, 'destroy']);
    Route::post('reports/{report}/submit', [DailyReportController::class, 'submit']);
    Route::post('reports/{report}/review', [DailyReportController::class, 'review'])->middleware('perm:approve_dpr');
    Route::post('reports/{report}/photos', [DailyReportController::class, 'addPhoto']);
    Route::delete('photos/{photo}', [DailyReportController::class, 'deletePhoto']);

    // BOQ
    Route::get('projects/{project}/boq', [BoqController::class, 'index']);
    Route::get('projects/{project}/boq/export-link', [BoqController::class, 'exportLink']);
    // Estimates (rate analysis)
    Route::get('projects/{project}/estimate', [EstimateController::class, 'show']);
    Route::get('projects/{project}/estimate/export-link', [EstimateController::class, 'exportLink']);
    Route::get('estimate', [EstimateController::class, 'company']);
    Route::get('rates', [EstimateController::class, 'rates'])->middleware('perm:view_rates');

    Route::middleware('perm:manage_boq')->group(function () {
        Route::put('rates', [EstimateController::class, 'updateRates']);
        Route::put('boq/{item}/analysis', [EstimateController::class, 'setAnalysis']);
        Route::post('projects/{project}/boq', [BoqController::class, 'store']);
        Route::post('projects/{project}/boq/import', [BoqController::class, 'import']);
        Route::put('boq/{item}', [BoqController::class, 'update']);
        Route::delete('boq/{item}', [BoqController::class, 'destroy']);
    });

    // Optional modules (config/modules.php), each switched on or off per company
    Route::get('modules', [ModuleController::class, 'catalog']);
    Route::put('modules/{module}', [ModuleController::class, 'toggle'])->middleware('perm:manage_modules');
    Route::get('modules/{module}/summary', [ModuleController::class, 'summary']);
    Route::get('m/{module}/{type}', [ModuleController::class, 'index']);
    Route::get('m/{module}/{type}/options', [ModuleController::class, 'options']);
    Route::post('m/{module}/{type}', [ModuleController::class, 'store']);
    Route::post('m/{module}/{type}/{record}', [ModuleController::class, 'update']);
    Route::patch('records/{record}/status', [ModuleController::class, 'setStatus']);
    Route::delete('records/{record}', [ModuleController::class, 'destroy']);
    Route::get('records/{record}/files/{field}/link', [ModuleController::class, 'fileLink']);
});

Route::middleware(['auth:sanctum', 'superadmin'])->prefix('admin')->group(function () {
    Route::get('organisations', [AdminController::class, 'organisations']);
    Route::post('organisations/{organisation}/extend-trial', [AdminController::class, 'extendTrial']);
    Route::post('organisations/{organisation}/mark-paid', [AdminController::class, 'markPaid']);
});
