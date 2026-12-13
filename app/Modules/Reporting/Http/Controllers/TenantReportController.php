<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Modules\Reporting\Services\ReportExportService;
use App\Modules\Reporting\Services\TenantReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantReportController extends Controller
{
    public function __construct(
        private TenantReportService $reportService,
        private ReportExportService $exportService,
    ) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $destination = $tenant->destinations()->first();
        $filters = $this->validatedFilters($request);
        $period = $filters['period'];
        $fromDate = $filters['from_date'];
        $toDate = $filters['to_date'];

        $report = $this->reportService->getReport($tenant->id, $period, $fromDate, $toDate);

        return view('reporting::tenant.reports.index', [
            'tenant' => $tenant,
            'destination' => $destination,
            'period' => $period,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'report' => $report,
        ]);
    }

    public function exportPdf(Request $request, Tenant $tenant): StreamedResponse
    {
        $destination = $tenant->destinations()->first();
        $filters = $this->validatedFilters($request);
        $period = $filters['period'];
        $fromDate = $filters['from_date'];
        $toDate = $filters['to_date'];

        $report = $this->reportService->getReport($tenant->id, $period, $fromDate, $toDate);

        return $this->exportService->exportPdf($tenant, $destination, $report);
    }

    public function exportExcel(Request $request, Tenant $tenant): StreamedResponse
    {
        $destination = $tenant->destinations()->first();
        $filters = $this->validatedFilters($request);
        $period = $filters['period'];
        $fromDate = $filters['from_date'];
        $toDate = $filters['to_date'];

        $report = $this->reportService->getReport($tenant->id, $period, $fromDate, $toDate);

        return $this->exportService->exportExcel($tenant, $destination, $report);
    }

    /**
     * @return array{period: string, from_date: ?string, to_date: ?string}
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', 'in:today,this_week,this_month,custom'],
            'from_date' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ], [
            'period.in' => 'Periode laporan tidak valid.',
            'from_date.required_if' => 'Tanggal awal wajib diisi untuk rentang kustom.',
            'from_date.date_format' => 'Format tanggal awal tidak valid.',
            'to_date.required_if' => 'Tanggal akhir wajib diisi untuk rentang kustom.',
            'to_date.date_format' => 'Format tanggal akhir tidak valid.',
            'to_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ]);

        return [
            'period' => $validated['period'] ?? 'this_month',
            'from_date' => $validated['from_date'] ?? null,
            'to_date' => $validated['to_date'] ?? null,
        ];
    }
}
