<?php

use App\Modules\Reporting\Http\Controllers\TenantReportController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::get('/laporan', [TenantReportController::class, 'index'])->name('laporan');

        Route::get('/laporan/export/pdf', [TenantReportController::class, 'exportPdf'])->name('laporan.export.pdf');
        Route::get('/laporan/export/excel', [TenantReportController::class, 'exportExcel'])->name('laporan.export.excel');
    });
});
