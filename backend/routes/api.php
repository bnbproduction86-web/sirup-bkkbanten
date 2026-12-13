<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetAccountController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FiscalYearController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RkaImportController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\RupApprovalController;
use App\Http\Controllers\Api\RupPackageController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SirupPublicationController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// Public auth endpoints
Route::prefix('auth')->group(function () {
    Route::get('fiscal-years', [AuthController::class, 'fiscalYears']);
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
});

// Authenticated session switch-year (validates user_year_access & issues new year-scoped token)
Route::middleware(['auth:sanctum', 'active.user'])->group(function () {
    Route::post('auth/switch-year', [AuthController::class, 'switchYear']);
});

// All application endpoints strictly scoped to active user + active fiscal year token
Route::middleware(['auth:sanctum', 'active.user', 'fiscal.year'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::get('dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view');

    // Data Anggaran (RKA)
    Route::get('budget-accounts', [BudgetAccountController::class, 'index'])->middleware('permission:budget.view');
    Route::get('budget-accounts/hierarchy', [BudgetAccountController::class, 'hierarchy'])->middleware('permission:budget.view');
    Route::post('budget-accounts/packaging-mode', [BudgetAccountController::class, 'updatePackagingMode'])->middleware('permission:rup.create');
    Route::get('budget-accounts/export', [BudgetAccountController::class, 'export'])->middleware('permission:budget.export');
    Route::get('budget-accounts/{budgetAccount}', [BudgetAccountController::class, 'show'])->middleware('permission:budget.view');
    Route::get('rka-items', [BudgetAccountController::class, 'rawRkaItems'])->middleware('permission:rka.view');

    // Import RKA Excel
    Route::prefix('rka-imports')->group(function () {
        Route::get('/', [RkaImportController::class, 'index'])->middleware('permission:rka.import');
        Route::post('preview', [RkaImportController::class, 'preview'])->middleware('permission:rka.import');
        Route::get('{rkaImport}', [RkaImportController::class, 'show'])->middleware('permission:rka.import');
        Route::post('{rkaImport}/commit', [RkaImportController::class, 'commit'])->middleware('permission:rka.import');
        Route::get('{rkaImport}/download', [RkaImportController::class, 'download'])->middleware('permission:rka.import');
        Route::post('{rkaImport}/rollback', [RkaImportController::class, 'rollback'])->middleware('permission:rka.rollback');
    });

    // Penyusunan Paket RUP
    Route::get('rup/masters', [RupPackageController::class, 'masters'])->middleware('permission:rup.view');
    Route::get('rup-packages/monitoring', [RupPackageController::class, 'monitoring'])->middleware('permission:rup.monitor');
    Route::get('rup-packages', [RupPackageController::class, 'index'])->middleware('permission:rup.view');
    Route::post('rup-packages', [RupPackageController::class, 'store'])->middleware('permission:rup.create');
    Route::get('rup-packages/{rupPackage}', [RupPackageController::class, 'show'])->middleware('permission:rup.view');
    Route::put('rup-packages/{rupPackage}', [RupPackageController::class, 'update'])->middleware('permission:rup.update');
    Route::delete('rup-packages/{rupPackage}', [RupPackageController::class, 'destroy'])->middleware('permission:rup.create');

    // Workflow Persetujuan Berjenjang
    Route::get('approvals/queue', [RupApprovalController::class, 'queue'])->middleware('permission:rup.view');
    Route::get('approvals/history', [RupApprovalController::class, 'history'])->middleware('permission:rup.view');
    Route::post('rup-packages/{rupPackage}/submit', [RupApprovalController::class, 'submit'])->middleware('permission:rup.submit');
    Route::post('rup-packages/{rupPackage}/approve-ppk', [RupApprovalController::class, 'approvePpk'])->middleware('permission:rup.approve_ppk');
    Route::post('rup-packages/{rupPackage}/revise-ppk', [RupApprovalController::class, 'revisePpk'])->middleware('permission:rup.revise_ppk');
    Route::post('rup-packages/{rupPackage}/approve-kpa', [RupApprovalController::class, 'approveKpa'])->middleware('permission:rup.approve_kpa');
    Route::post('rup-packages/{rupPackage}/revise-kpa', [RupApprovalController::class, 'reviseKpa'])->middleware('permission:rup.revise_kpa');

    // Integrasi SiRUP LKPP
    Route::prefix('sirup-lkpp')->middleware('permission:sirup_lkpp.manage')->group(function () {
        Route::get('/', [SirupPublicationController::class, 'index']);
        Route::get('export', [SirupPublicationController::class, 'export']);
        Route::post('{rupPackage}/revalidate', [SirupPublicationController::class, 'revalidate']);
        Route::post('{rupPublication}/mark-published', [SirupPublicationController::class, 'markPublished']);
    });

    // Modul Laporan
    Route::prefix('reports')->group(function () {
        Route::get('catalog', [ReportController::class, 'catalog'])->middleware('permission:reports.view');
        Route::get('{type}', [ReportController::class, 'show'])->middleware('permission:reports.view');
        Route::get('{type}/export-excel', [ReportController::class, 'exportExcel'])->middleware('permission:reports.export');
        Route::get('{type}/export-pdf', [ReportController::class, 'exportPdf'])->middleware('permission:reports.export');
    });

    // Administrasi Superadmin
    Route::get('users/ppk-options', [UserController::class, 'ppkOptions'])->middleware('permission:rup.view');
    Route::prefix('users')->middleware('permission:users.manage')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::put('{user}', [UserController::class, 'update']);
        Route::post('{user}/toggle-active', [UserController::class, 'toggleActive']);
        Route::delete('{user}', [UserController::class, 'destroy']);
    });

    Route::prefix('roles')->middleware('permission:roles.manage')->group(function () {
        Route::get('/', [RoleController::class, 'index']);
        Route::put('{role}/permissions', [RoleController::class, 'syncPermissions']);
    });

    Route::prefix('fiscal-years')->middleware('permission:fiscal_years.manage')->group(function () {
        Route::get('/', [FiscalYearController::class, 'index']);
        Route::post('/', [FiscalYearController::class, 'store']);
        Route::put('{fiscalYear}', [FiscalYearController::class, 'update']);
        Route::post('{fiscalYear}/toggle-active', [FiscalYearController::class, 'toggleActive']);
        Route::post('{fiscalYear}/set-default', [FiscalYearController::class, 'setDefault']);
        Route::get('{fiscalYear}/users', [FiscalYearController::class, 'users']);
        Route::put('{fiscalYear}/users', [FiscalYearController::class, 'syncUsers']);
    });

    Route::prefix('settings')->middleware('permission:settings.manage')->group(function () {
        Route::get('/', [SettingsController::class, 'index']);
        Route::put('/', [SettingsController::class, 'update']);
    });

    Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit_logs.view');
});
