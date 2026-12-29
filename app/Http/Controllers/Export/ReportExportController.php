<?php

namespace App\Http\Controllers\Export;

use App\Enums\ExportFormat;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Export\ClinicReportBuilder;
use App\Services\Export\TabularExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    /**
     * Map each report type to the permissions that grant access to its data.
     * The authenticated user must satisfy at least one listed permission.
     *
     * @var array<string, array<int, string>>
     */
    private const REPORT_PERMISSIONS = [
        'stocks' => ['stocks.view'],
        'low_stock' => ['stocks.view'],
        'expiry' => ['expiry.view'],
        'movements' => ['stock_movements.view'],
        'goods_receipts' => ['goods_receipts.view'],
        'goods_issues' => ['goods_issues.view'],
        'first_aid_kits' => ['first_aid_kits.view'],
        'patient_visits' => ['patient_visits.view'],
        'clinic_supplies_in' => ['goods_receipts.view', 'stocks.view'],
        'clinic_supplies_out' => ['goods_issues.view', 'stocks.view'],
        'clinic_supplies_stock' => ['stocks.view', 'goods_receipts.view', 'goods_issues.view'],
        'clinic_supplies_history' => ['stocks.view', 'goods_receipts.view', 'goods_issues.view'],
    ];

    public function __construct(
        private readonly ClinicReportBuilder $reportBuilder,
        private readonly TabularExportService $exportService,
    ) {}

    public function __invoke(Request $request, string $type): Response|BinaryFileResponse|StreamedResponse
    {
        Gate::authorize('reports.export');

        if (! in_array($type, ClinicReportBuilder::ALLOWED_TYPES, true)) {
            abort(404, 'Jenis laporan tidak ditemukan.');
        }

        /** @var User $actor */
        $actor = $request->user();
        $requiredPermissions = self::REPORT_PERMISSIONS[$type] ?? [];
        $hasModuleAccess = false;
        foreach ($requiredPermissions as $permission) {
            if ($actor->can($permission)) {
                $hasModuleAccess = true;
                break;
            }
        }

        if (! $hasModuleAccess) {
            abort(403, 'Anda tidak memiliki izin untuk mengekspor jenis laporan ini.');
        }

        $formatInput = strtolower((string) $request->input('format', 'pdf'));
        $format = ExportFormat::tryFrom($formatInput);

        if ($format === null) {
            abort(422, 'Format ekspor tidak valid. Pilih pdf, xlsx, atau csv.');
        }

        $monthInput = trim((string) $request->input('month', ''));
        if ($monthInput !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthInput) !== 1) {
            abort(422, 'Format periode bulan tidak valid. Gunakan format YYYY-MM.');
        }

        $dataset = $this->reportBuilder->build($type, $request);

        return $this->exportService->download(
            dataset: $dataset,
            format: $format,
            filters: $request->except(['format']),
            actor: $actor,
        );
    }
}
