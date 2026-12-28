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

        $formatInput = strtolower((string) $request->input('format', 'pdf'));
        $format = ExportFormat::tryFrom($formatInput);

        if ($format === null) {
            abort(422, 'Format ekspor tidak valid. Pilih pdf, xlsx, atau csv.');
        }

        $monthInput = trim((string) $request->input('month', ''));
        if ($monthInput !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthInput) !== 1) {
            abort(422, 'Format periode bulan tidak valid. Gunakan format YYYY-MM.');
        }

        /** @var User $actor */
        $actor = $request->user();
        $dataset = $this->reportBuilder->build($type, $request);

        return $this->exportService->download(
            dataset: $dataset,
            format: $format,
            filters: $request->except(['format']),
            actor: $actor,
        );
    }
}
