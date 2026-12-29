<?php

namespace App\Services\Export;

use App\Enums\ExportFormat;
use App\Enums\ExportStatus;
use App\Models\ExportJob;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Dompdf\Dompdf;
use Dompdf\Options as DompdfOptions;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderStyle;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TabularExportService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     report_type: string,
     *     title: string,
     *     subtitle?: string,
     *     period_label?: string|null,
     *     file_prefix: string,
     *     orientation?: 'portrait'|'landscape',
     *     summary?: array<int, array{label: string, value: string}>,
     *     sheets: array<int, array{name: string, title?: string, columns: array<int, string>, rows: array<int, array<int, string|int|float>>}>
     * }  $dataset
     * @param  array<string, mixed>  $filters
     */
    public function download(
        array $dataset,
        ExportFormat $format,
        array $filters,
        User $actor,
    ): Response|BinaryFileResponse|StreamedResponse {
        $timestamp = now()->format('Ymd-His');
        $safePrefix = Str::slug($dataset['file_prefix'] ?? 'laporan');
        $fileName = "{$safePrefix}-{$timestamp}.{$format->value}";

        $job = ExportJob::query()->create([
            'user_id' => $actor->id,
            'report_type' => $dataset['report_type'],
            'format' => $format->value,
            'filters' => $filters !== [] ? $filters : null,
            'status' => ExportStatus::PROCESSING->value,
            'file_name' => $fileName,
        ]);

        try {
            $response = match ($format) {
                ExportFormat::CSV => $this->buildCsvResponse($dataset, $fileName),
                ExportFormat::XLSX => $this->buildXlsxResponse($dataset, $fileName, $actor),
                ExportFormat::PDF => $this->buildPdfResponse($dataset, $fileName, $actor),
            };

            $job->forceFill([
                'status' => ExportStatus::COMPLETED->value,
                'expires_at' => now()->addHours(24),
            ])->save();

            $this->auditLogger->log(
                event: 'report.exported',
                auditable: $job,
                newValues: [
                    'report_type' => $dataset['report_type'],
                    'format' => $format->value,
                    'file_name' => $fileName,
                ],
                actor: $actor,
            );

            return $response;
        } catch (\Throwable $e) {
            $job->forceFill([
                'status' => ExportStatus::FAILED->value,
                'error_message' => $e->getMessage(),
            ])->save();

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function buildCsvResponse(array $dataset, string $fileName): StreamedResponse
    {
        $sheet = $dataset['sheets'][0] ?? ['columns' => [], 'rows' => []];

        return response()->streamDownload(function () use ($sheet): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $sheet['columns']);

            foreach ($sheet['rows'] as $row) {
                fputcsv($handle, array_map(fn ($value) => $this->sanitizeSpreadsheetCell($value), $row));
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function buildXlsxResponse(array $dataset, string $fileName, User $actor): BinaryFileResponse
    {
        $tmpDir = storage_path('app/private/tmp-exports');
        File::ensureDirectoryExists($tmpDir);

        $filePath = $tmpDir.DIRECTORY_SEPARATOR.Str::uuid().'.xlsx';
        $clinicName = (string) SystemSetting::getValue('clinic_name', 'Klinik Pabrik');
        $printedAt = now()->locale('id')->translatedFormat('d M Y H:i');

        $options = new XlsxOptions(
            tempFolder: $tmpDir,
            DEFAULT_COLUMN_WIDTH: 16.0,
        );

        $writer = new XlsxWriter($options);
        $writer->openToFile($filePath);

        $cellBorder = $this->makeBorder('CBD5E1');
        $summaryBorder = $this->makeBorder('BFDBFE');
        $headerBorder = $this->makeBorder('07609A');

        $titleStyle = new Style(
            fontBold: true,
            fontSize: 13,
            fontColor: '0F172A',
            fontName: 'Calibri',
            cellAlignment: CellAlignment::LEFT,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
        );

        $metaStyle = new Style(
            fontItalic: true,
            fontSize: 9,
            fontColor: '475569',
            fontName: 'Calibri',
            cellAlignment: CellAlignment::LEFT,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
        );

        $summaryStyle = new Style(
            fontBold: true,
            fontSize: 9,
            fontColor: '07609A',
            fontName: 'Calibri',
            cellAlignment: CellAlignment::LEFT,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
            border: $summaryBorder,
            backgroundColor: 'EFF6FF',
        );

        $emptyStyle = new Style(
            fontItalic: true,
            fontSize: 10,
            fontColor: '64748B',
            fontName: 'Calibri',
            cellAlignment: CellAlignment::CENTER,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
            border: $cellBorder,
            backgroundColor: 'F8FAFC',
        );

        $sheets = $dataset['sheets'];
        $summaryCards = $dataset['summary'] ?? [];
        $summaryText = $summaryCards !== []
            ? 'Ringkasan: '.implode('   |   ', array_map(
                fn (array $card): string => "{$card['label']}: {$card['value']}",
                $summaryCards
            ))
            : '';

        foreach ($sheets as $sheetIndex => $sheetData) {
            $sheet = $sheetIndex === 0
                ? $writer->getCurrentSheet()
                : $writer->addNewSheetAndMakeItCurrent();

            $sheet->setName($this->sanitizeSheetName((string) ($sheetData['name'] ?? 'Sheet '.($sheetIndex + 1))));

            $columns = array_values($sheetData['columns'] ?? []);
            $rows = array_values($sheetData['rows'] ?? []);
            $colCount = max(1, count($columns));
            $lastCol = $colCount - 1;
            $alignments = array_map(fn (string $col): string => $this->resolveColumnAlignment($col), $columns);

            $sheetTitle = count($sheets) > 1 && ! empty($sheetData['title'])
                ? "{$clinicName} — {$sheetData['title']}"
                : "{$clinicName} — {$dataset['title']}";

            $metaParts = array_filter([
                ! empty($dataset['period_label']) ? "Periode: {$dataset['period_label']}" : '',
                $dataset['subtitle'] ?? '',
                "Dicetak: {$printedAt}",
                "Oleh: {$actor->name}",
            ]);

            $currentRow = 1;

            $writer->addRow(Row::fromValuesWithStyle(
                $this->padRow([$sheetTitle], $colCount),
                $titleStyle,
                height: 24.0,
                detectFormulas: false,
            ));
            if ($lastCol > 0) {
                $options->mergeCells(0, $currentRow, $lastCol, $currentRow, $sheetIndex);
            }
            $currentRow++;

            $writer->addRow(Row::fromValuesWithStyle(
                $this->padRow([implode(' • ', $metaParts)], $colCount),
                $metaStyle,
                height: 18.0,
                detectFormulas: false,
            ));
            if ($lastCol > 0) {
                $options->mergeCells(0, $currentRow, $lastCol, $currentRow, $sheetIndex);
            }
            $currentRow++;

            if ($summaryText !== '') {
                $writer->addRow(Row::fromValuesWithStyle(
                    $this->padRow([$summaryText], $colCount),
                    $summaryStyle,
                    height: 20.0,
                    detectFormulas: false,
                ));
                if ($lastCol > 0) {
                    $options->mergeCells(0, $currentRow, $lastCol, $currentRow, $sheetIndex);
                }
                $currentRow++;
            }

            $writer->addRow(Row::fromValues([], height: 8.0, detectFormulas: false));
            $currentRow++;

            $headerRowNum = $currentRow;
            $headerStyles = array_map(
                fn (string $align): Style => new Style(
                    fontBold: true,
                    fontSize: 10,
                    fontColor: 'FFFFFF',
                    fontName: 'Calibri',
                    cellAlignment: $this->toOpenSpoutAlignment($align),
                    cellVerticalAlignment: CellVerticalAlignment::CENTER,
                    shouldWrapText: true,
                    border: $headerBorder,
                    backgroundColor: '07609A',
                ),
                $alignments
            );

            $writer->addRow(Row::fromValuesWithStyles(
                $columns,
                $headerStyles,
                height: 24.0,
                detectFormulas: false,
            ));
            $currentRow++;

            if ($rows === []) {
                $writer->addRow(Row::fromValuesWithStyle(
                    $this->padRow(['Tidak ada data untuk ditampilkan.'], $colCount),
                    $emptyStyle,
                    height: 24.0,
                    detectFormulas: false,
                ));
                if ($lastCol > 0) {
                    $options->mergeCells(0, $currentRow, $lastCol, $currentRow, $sheetIndex);
                }
            } else {
                foreach ($rows as $rowIndex => $row) {
                    $isEven = $rowIndex % 2 === 1;
                    $rowBg = $isEven ? 'F8FAFC' : 'FFFFFF';
                    $sanitizedValues = [];
                    $rowStyles = [];

                    foreach ($columns as $colIdx => $colName) {
                        $rawValue = $row[$colIdx] ?? '';
                        $val = $this->sanitizeSpreadsheetCell($rawValue);
                        $sanitizedValues[] = $val;

                        $tone = $this->isStatusColumn($colName)
                            ? $this->resolveStatusTone((string) $val)
                            : null;

                        if ($tone !== null) {
                            [$fontColor, $bgColor] = match ($tone) {
                                'danger' => ['991B1B', 'FEE2E2'],
                                'warning' => ['92400E', 'FEF3C7'],
                                'success' => ['166534', 'DCFCE7'],
                                default => ['334155', 'F1F5F9'],
                            };

                            $rowStyles[$colIdx] = new Style(
                                fontBold: true,
                                fontSize: 10,
                                fontColor: $fontColor,
                                fontName: 'Calibri',
                                cellAlignment: CellAlignment::CENTER,
                                cellVerticalAlignment: CellVerticalAlignment::CENTER,
                                shouldWrapText: true,
                                border: $cellBorder,
                                backgroundColor: $bgColor,
                            );
                        } else {
                            $rowStyles[$colIdx] = new Style(
                                fontSize: 10,
                                fontColor: '1E293B',
                                fontName: 'Calibri',
                                cellAlignment: $this->toOpenSpoutAlignment($alignments[$colIdx] ?? 'left'),
                                cellVerticalAlignment: CellVerticalAlignment::CENTER,
                                shouldWrapText: true,
                                border: $cellBorder,
                                backgroundColor: $rowBg,
                            );
                        }
                    }

                    $writer->addRow(Row::fromValuesWithStyles(
                        $sanitizedValues,
                        $rowStyles,
                        height: 20.0,
                        detectFormulas: false,
                    ));
                    $currentRow++;
                }

                $lastRowNum = $currentRow - 1;
                $sheet->setAutoFilter(new AutoFilter(0, $headerRowNum, $lastCol, $lastRowNum));
            }

            $sheet->setSheetView(new SheetView(freezeRow: $headerRowNum + 1));

            foreach ($this->calculateColumnWidths($columns, $rows) as $colIdx => $width) {
                $sheet->setColumnWidth($width, $colIdx + 1);
            }
        }

        $writer->close();

        return response()
            ->download($filePath, $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function buildPdfResponse(array $dataset, string $fileName, User $actor): Response
    {
        $clinicName = (string) SystemSetting::getValue('clinic_name', 'Klinik Pabrik');
        $orientation = ($dataset['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
        $printedAt = now()->locale('id')->translatedFormat('d M Y H:i');

        $enrichedSheets = array_map(function (array $sheet): array {
            $columns = array_values($sheet['columns'] ?? []);
            $alignments = array_map(fn (string $col): string => $this->resolveColumnAlignment($col), $columns);
            $statusFlags = array_map(fn (string $col): bool => $this->isStatusColumn($col), $columns);

            $sheet['alignments'] = $alignments;
            $sheet['statusFlags'] = $statusFlags;
            $sheet['rows'] = array_map(function (array $row) use ($statusFlags): array {
                return array_map(function ($cell, int $idx) use ($statusFlags): array {
                    $text = (string) ($cell ?? '');

                    return [
                        'value' => $text,
                        'tone' => ($statusFlags[$idx] ?? false) ? $this->resolveStatusTone($text) : null,
                    ];
                }, array_values($row), array_keys(array_values($row)));
            }, array_values($sheet['rows'] ?? []));

            return $sheet;
        }, array_values($dataset['sheets'] ?? []));

        $html = view('exports.report', [
            'clinicName' => $clinicName,
            'title' => $dataset['title'],
            'subtitle' => $dataset['subtitle'] ?? '',
            'periodLabel' => $dataset['period_label'] ?? null,
            'summary' => $dataset['summary'] ?? [],
            'sheets' => $enrichedSheets,
            'printedAt' => $printedAt,
            'printedBy' => $actor->name,
        ])->render();

        $options = new DompdfOptions;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $fontMetrics = $dompdf->getFontMetrics();
        $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
        $x = $canvas->get_width() - 108;
        $y = $canvas->get_height() - 28;
        $canvas->page_text($x, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.5, [0.39, 0.45, 0.55]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
        ]);
    }

    private function makeBorder(string $color): Border
    {
        return new Border(
            new BorderPart(BorderName::TOP, $color, BorderWidth::THIN, BorderStyle::SOLID),
            new BorderPart(BorderName::BOTTOM, $color, BorderWidth::THIN, BorderStyle::SOLID),
            new BorderPart(BorderName::LEFT, $color, BorderWidth::THIN, BorderStyle::SOLID),
            new BorderPart(BorderName::RIGHT, $color, BorderWidth::THIN, BorderStyle::SOLID),
        );
    }

    private function resolveColumnAlignment(string $columnLabel): string
    {
        $label = mb_strtolower(trim($columnLabel));

        if (in_array($label, ['no', 'kode', 'satuan', 'tipe', 'status', 'tanggal', 'tgl kadaluarsa', 'exp terdekat', 'cek terakhir', 'waktu', 'jam masuk', 'jam keluar', 'sisa hari', 'no. catatan', 'no. dokumen'], true)) {
            return 'center';
        }

        if (
            in_array($label, ['masuk', 'keluar'], true)
            || str_contains($label, 'stok')
            || str_contains($label, 'jumlah')
            || str_contains($label, 'saran')
            || str_contains($label, 'standar')
            || str_contains($label, 'saat ini')
            || str_contains($label, 'kekurangan')
            || str_contains($label, 'perubahan')
            || str_contains($label, 'sisa akhir')
        ) {
            return 'right';
        }

        return 'left';
    }

    private function toOpenSpoutAlignment(string $align): CellAlignment
    {
        return match ($align) {
            'center' => CellAlignment::CENTER,
            'right' => CellAlignment::RIGHT,
            default => CellAlignment::LEFT,
        };
    }

    private function isStatusColumn(string $columnLabel): bool
    {
        return mb_strtolower(trim($columnLabel)) === 'status';
    }

    private function resolveStatusTone(string $value): string
    {
        $lower = mb_strtolower(trim($value));

        if (
            str_contains($lower, 'habis')
            || str_contains($lower, 'kadaluarsa')
            || str_contains($lower, 'rusak')
            || str_contains($lower, 'dibatalkan')
        ) {
            if (str_contains($lower, 'segera')) {
                return 'warning';
            }

            return 'danger';
        }

        if (
            str_contains($lower, 'menipis')
            || str_contains($lower, 'kritis')
            || str_contains($lower, 'segera')
            || str_contains($lower, 'kurang')
            || str_contains($lower, 'perlu isi')
            || str_contains($lower, 'waktunya cek')
        ) {
            return 'warning';
        }

        if (
            str_contains($lower, 'aman')
            || str_contains($lower, 'cukup')
            || str_contains($lower, 'lengkap')
            || str_contains($lower, 'masuk')
            || str_contains($lower, 'tercatat')
        ) {
            return 'success';
        }

        return 'neutral';
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, array<int, string|int|float>>  $rows
     * @return array<int, float>
     */
    private function calculateColumnWidths(array $columns, array $rows): array
    {
        $widths = [];

        foreach ($columns as $colIdx => $colName) {
            $normalized = mb_strtolower(trim($colName));
            if ($normalized === 'no') {
                $widths[$colIdx] = 6.0;

                continue;
            }

            $maxLen = mb_strlen($colName);
            foreach ($rows as $row) {
                $cellLen = mb_strlen((string) ($row[$colIdx] ?? ''));
                if ($cellLen > $maxLen) {
                    $maxLen = $cellLen;
                }
            }

            $computed = (float) ($maxLen + 4);
            $widths[$colIdx] = max(10.0, min(42.0, $computed));
        }

        return $widths;
    }

    /**
     * @param  array<int, string|int|float>  $values
     * @return array<int, string|int|float>
     */
    private function padRow(array $values, int $colCount): array
    {
        return array_pad($values, $colCount, '');
    }

    private function sanitizeSheetName(string $name): string
    {
        $cleaned = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $name) ?? 'Sheet';
        $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned) ?? 'Sheet');
        if ($cleaned === '') {
            $cleaned = 'Sheet';
        }

        return mb_substr($cleaned, 0, 31);
    }

    private function sanitizeSpreadsheetCell(mixed $value): string|int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $text = (string) ($value ?? '');
        if ($text === '') {
            return $text;
        }

        $trimmed = ltrim($text, " \t\r\n");
        $startsWithFormulaPrefix = preg_match('/^[=+\-@\t\r]/', $text) === 1
            || ($trimmed !== '' && preg_match('/^[=+\-@]/', $trimmed) === 1);

        if ($startsWithFormulaPrefix && preg_match('/^[+-]?\d+(?:[.,]\d+)?$/', $trimmed) !== 1) {
            return "'".$text;
        }

        return $text;
    }
}
