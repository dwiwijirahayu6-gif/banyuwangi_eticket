<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Modules\Reporting\Services\TenantReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TenantReportApiController extends Controller
{
    public function index(
        Request $request,
        string $tenant,
        TenantReportService $service
    ): JsonResponse {
        $validated = $request->validate([
            'period' => [
                'nullable',
                'string',
                Rule::in(['today', 'this_week', 'this_month', 'custom']),
            ],
            'from_date' => [
                'nullable',
                'required_if:period,custom',
                'date_format:Y-m-d',
            ],
            'to_date' => [
                'nullable',
                'required_if:period,custom',
                'date_format:Y-m-d',
                'after_or_equal:from_date',
            ],
        ]);

        $tenantModel = Tenant::query()
            ->where('code', $tenant)
            ->orWhere('id', $tenant)
            ->firstOrFail();

        $report = $service->getReport(
            (int) $tenantModel->id,
            $validated['period'] ?? 'this_month',
            $validated['from_date'] ?? null,
            $validated['to_date'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Laporan tenant berhasil diambil.',
            'data' => $report,
        ], 200);
    }
}