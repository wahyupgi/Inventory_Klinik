<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 16mm 13mm 18mm 13mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8.5px;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.35;
        }
        .header {
            border-bottom: 2.5px solid #07609a;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .clinic-name {
            font-size: 10.5px;
            font-weight: bold;
            color: #07609a;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .report-title {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .report-subtitle {
            font-size: 8.5px;
            color: #475569;
            margin-top: 2px;
        }
        .meta {
            text-align: right;
            font-size: 8px;
            color: #475569;
            vertical-align: top;
            white-space: nowrap;
            width: 170px;
        }
        .summary-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }
        .summary-cell {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            padding: 6px 9px;
        }
        .summary-label {
            font-size: 7px;
            color: #07609a;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .summary-value {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 1px;
        }
        .section {
            margin-bottom: 14px;
        }
        .section-title {
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 6px 0;
            padding-left: 7px;
            border-left: 3px solid #07609a;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }
        table.data-table thead {
            display: table-header-group;
        }
        table.data-table tbody tr {
            page-break-inside: avoid;
        }
        table.data-table th {
            background-color: #07609a;
            color: #ffffff;
            font-weight: bold;
            padding: 6px 6px;
            border: 1px solid #07609a;
            font-size: 7.8px;
            vertical-align: middle;
        }
        table.data-table td {
            padding: 5px 6px;
            border: 1px solid #cbd5e1;
            vertical-align: middle;
            font-size: 7.8px;
            word-wrap: break-word;
        }
        table.data-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .col-left {
            text-align: left;
        }
        .col-center {
            text-align: center;
        }
        .col-right {
            text-align: right;
        }
        .nowrap {
            white-space: nowrap;
        }
        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 7.2px;
            font-weight: bold;
            white-space: nowrap;
        }
        .badge-danger {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .badge-warning {
            background-color: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }
        .badge-success {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        .badge-neutral {
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #e2e8f0;
        }
        .empty-state {
            border: 1px dashed #cbd5e1;
            padding: 12px;
            text-align: center;
            color: #64748b;
            font-size: 8.5px;
            background: #f8fafc;
        }
        .signature-block {
            margin-top: 22px;
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        .signature-block td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-size: 8.2px;
            color: #334155;
            padding-top: 4px;
        }
        .signature-space {
            height: 44px;
        }
        .signature-name {
            font-weight: bold;
            color: #0f172a;
            text-decoration: underline;
        }
        .footer {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 110px;
            border-top: 1px solid #cbd5e1;
            padding-top: 4px;
            font-size: 7.2px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="clinic-name">{{ $clinicName }}</div>
                    <div class="report-title">{{ $title }}</div>
                    @if (!empty($subtitle))
                        <div class="report-subtitle">{{ $subtitle }}</div>
                    @endif
                </td>
                <td class="meta">
                    @if (!empty($periodLabel))
                        <div><strong>Periode:</strong> {{ $periodLabel }}</div>
                    @endif
                    <div><strong>Tanggal Cetak:</strong> {{ $printedAt }}</div>
                    <div><strong>Dicetak Oleh:</strong> {{ $printedBy }}</div>
                </td>
            </tr>
        </table>
    </div>

    @if (!empty($summary))
        <table class="summary-table">
            <tr>
                @foreach ($summary as $card)
                    <td class="summary-cell">
                        <div class="summary-label">{{ $card['label'] }}</div>
                        <div class="summary-value">{{ $card['value'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    @foreach ($sheets as $sheet)
        <div class="section">
            @if (count($sheets) > 1 || !empty($sheet['title']))
                <div class="section-title">{{ $sheet['title'] ?? $sheet['name'] }}</div>
            @endif

            @if (!empty($sheet['rows']))
                <table class="data-table">
                    <thead>
                        <tr>
                            @foreach ($sheet['columns'] as $colIdx => $column)
                                @php
                                    $align = $sheet['alignments'][$colIdx] ?? 'left';
                                @endphp
                                <th class="col-{{ $align }}">{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sheet['rows'] as $row)
                            <tr>
                                @foreach ($row as $colIdx => $cell)
                                    @php
                                        $align = $sheet['alignments'][$colIdx] ?? 'left';
                                        $val = is_array($cell) ? ($cell['value'] ?? '') : $cell;
                                        $tone = is_array($cell) ? ($cell['tone'] ?? null) : null;
                                        $colName = mb_strtolower(trim($sheet['columns'][$colIdx] ?? ''));
                                        $isNowrap = in_array($colName, ['no', 'satuan', 'tanggal', 'tgl kadaluarsa', 'exp terdekat', 'cek terakhir', 'no. catatan', 'no. dokumen'], true);
                                    @endphp
                                    <td class="col-{{ $align }} {{ $isNowrap ? 'nowrap' : '' }}">
                                        @if ($tone)
                                            <span class="badge badge-{{ $tone }}">{{ $val }}</span>
                                        @else
                                            {{ $val }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty-state">Tidak ada data untuk ditampilkan pada bagian ini.</div>
            @endif
        </div>
    @endforeach

    <table class="signature-block">
        <tr>
            <td>
                <div>Dibuat Oleh,</div>
                <div>Perawat Klinik</div>
                <div class="signature-space"></div>
                <div class="signature-name">{{ $printedBy }}</div>
            </td>
            <td>
                <div>Mengetahui,</div>
                <div>Penanggung Jawab K3 / HRD</div>
                <div class="signature-space"></div>
                <div>( ____________________________ )</div>
            </td>
        </tr>
    </table>

    <div class="footer">
        Dokumen resmi dihasilkan otomatis dari Sistem Inventaris {{ $clinicName }}
    </div>
</body>
</html>
