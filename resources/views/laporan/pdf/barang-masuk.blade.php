<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Laporan Barang Masuk TERAPOS</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 8mm 14mm 8mm;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8px;
            color: #1e293b;
            line-height: 1.3;
            margin: 0;
            padding: 0;
        }

        .header-table {
            width: 100%;
            border-bottom: 2px solid #2563eb;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }

        .brand-title {
            font-size: 16px;
            font-weight: bold;
            color: #2563eb;
            margin: 0 0 2px 0;
        }

        .brand-subtitle {
            font-size: 7.5px;
            color: #64748b;
            margin: 0;
        }

        .report-title {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            text-align: right;
            margin: 0 0 2px 0;
            text-transform: uppercase;
        }

        .report-meta {
            font-size: 7.5px;
            color: #475569;
            text-align: right;
            margin: 0;
        }

        .summary-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 5px 0;
            margin: 0 -5px 10px -5px;
        }

        .summary-box {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            border-radius: 4px;
            padding: 6px 8px;
            vertical-align: top;
        }

        .summary-box-highlight {
            border: 1px solid #93c5fd;
            background-color: #eff6ff;
        }

        .summary-label {
            font-size: 6.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 2px;
        }

        .summary-box-highlight .summary-label {
            color: #1d4ed8;
        }

        .summary-value {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }

        .summary-box-highlight .summary-value {
            color: #1e40af;
            font-size: 11px;
        }

        table.report {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        table.report thead {
            display: table-header-group;
        }

        table.report tr {
            page-break-inside: avoid;
        }

        .report th {
            background-color: #2563eb;
            color: #ffffff;
            font-size: 6.8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.2px;
            padding: 5px 4px;
            border: 1px solid #1d4ed8;
            text-align: left;
            vertical-align: middle;
        }

        .report th.right {
            text-align: right;
        }

        .report th.center {
            text-align: center;
        }

        .report td {
            padding: 4.5px 4px;
            border: 1px solid #e2e8f0;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
            font-size: 7.4px;
        }

        .report tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .code-text {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 6.8px;
            font-weight: bold;
            color: #1d4ed8;
            background-color: #eff6ff;
            padding: 1.5px 5px;
            border-radius: 3px;
            border: 1px solid #bfdbfe;
            display: inline-block;
        }

        .right {
            text-align: right;
        }

        .center {
            text-align: center;
        }

        .nowrap {
            white-space: nowrap;
        }

        .grand-total-row td {
            background-color: #eff6ff !important;
            border-top: 2px solid #2563eb;
            border-bottom: 2px solid #2563eb;
            padding: 6px 4px;
            font-weight: bold;
            font-size: 7.4px;
            color: #1e40af;
        }

        .note-box {
            margin-top: 10px;
            padding: 6px 8px;
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            border-left: 3px solid #2563eb;
            border-radius: 3px;
            font-size: 7.2px;
            color: #1e3a8a;
        }

        .empty {
            text-align: center;
            padding: 20px;
            color: #64748b;
        }

        .page-footer {
            position: fixed;
            bottom: -9mm;
            left: 0;
            right: 0;
            font-size: 7px;
            color: #64748b;
            border-top: 1px solid #e2e8f0;
            padding-top: 3px;
        }

        .page-number:after {
            content: counter(page);
        }
    </style>
</head>

<body>

    <div class="page-footer">
        <table style="width: 100%;">
            <tr>
                <td>TERAPOS — Laporan Barang Masuk (Toko Terang Abadi)</td>
                <td style="text-align: right;">Halaman <span class="page-number"></span></td>
            </tr>
        </table>
    </div>

    <table class="header-table">
        <tr>
            <td style="vertical-align: bottom; width: 45%;">
                <div class="brand-title">TERAPOS</div>
                <div class="brand-subtitle">Toko Terang Abadi — Sistem Informasi Point of Sale & Inventori</div>
            </td>
            <td style="vertical-align: bottom; width: 55%;">
                <div class="report-title">Laporan Barang Masuk</div>
                <div class="report-meta">
                    Dicetak: <strong>{{ \App\Support\BusinessTime::now()->format('d/m/Y H:i') }}</strong>
                    | Periode: <strong>{{ $period['label'] }}</strong>
                </div>
            </td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td class="summary-box" style="width: {{ $isOwner ? '30%' : '50%' }};">
                <div class="summary-label">Jumlah Penerimaan</div>
                <div class="summary-value nowrap">{{ number_format($summary['receipts'], 0, ',', '.') }}</div>
            </td>
            <td class="summary-box" style="width: {{ $isOwner ? '30%' : '50%' }};">
                <div class="summary-label">Total Qty Masuk</div>
                <div class="summary-value nowrap">{{ number_format($summary['qty'], 0, ',', '.') }}</div>
            </td>
            @if ($isOwner)
                <td class="summary-box summary-box-highlight" style="width: 40%;">
                    <div class="summary-label">Total Nilai Barang Masuk</div>
                    <div class="summary-value nowrap">Rp {{ number_format($summary['value'], 0, ',', '.') }}</div>
                </td>
            @endif
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th class="center" style="width: 4%;">No</th>
                <th style="width: {{ $isOwner ? '14%' : '18%' }};">No. Penerimaan</th>
                <th class="center" style="width: {{ $isOwner ? '10%' : '13%' }};">Tanggal</th>
                <th style="width: {{ $isOwner ? '12%' : '16%' }};">User</th>
                <th style="width: {{ $isOwner ? '27%' : '39%' }};">Nama Barang</th>
                <th class="right" style="width: {{ $isOwner ? '8%' : '10%' }};">Qty</th>
                @if ($isOwner)
                    <th class="right" style="width: 12%;">Harga Beli</th>
                    <th class="right" style="width: 13%;">Nilai Masuk</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($details as $detail)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td class="nowrap">
                        <span class="code-text">{{ $detail->penerimaanBarang->nomor_penerimaan }}</span>
                    </td>
                    <td class="center nowrap">{{ $detail->penerimaanBarang->tanggal?->format('d-m-Y') }}</td>
                    <td>{{ $detail->penerimaanBarang->user?->name ?? '-' }}</td>
                    <td><strong>{{ $detail->product?->nama_produk ?? 'Barang tidak tersedia' }}</strong></td>
                    <td class="right nowrap"><strong>{{ number_format($detail->qty, 0, ',', '.') }}</strong></td>
                    @if ($isOwner)
                        <td class="right nowrap">
                            {{ $detail->harga_beli === null ? 'Belum tercatat' : 'Rp ' . number_format($detail->harga_beli, 0, ',', '.') }}
                        </td>
                        <td class="right nowrap">
                            <strong>{{ $detail->harga_beli === null ? 'Belum tercatat' : 'Rp ' . number_format($detail->qty * $detail->harga_beli, 0, ',', '.') }}</strong>
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $isOwner ? 8 : 6 }}" class="empty">Tidak ada data barang masuk pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>

        @if ($details->count() > 0)
            <tfoot>
                <tr class="grand-total-row">
                    <td colspan="5">TOTAL ({{ number_format($summary['receipts'], 0, ',', '.') }} PENERIMAAN)</td>
                    <td class="right nowrap">{{ number_format($summary['qty'], 0, ',', '.') }}</td>
                    @if ($isOwner)
                        <td></td>
                        <td class="right nowrap">Rp {{ number_format($summary['value'], 0, ',', '.') }}</td>
                    @endif
                </tr>
            </tfoot>
        @endif
    </table>

    @if ($isOwner && ($summary['unknown_value_rows'] ?? 0) > 0)
        <div class="note-box">
            <strong>Catatan:</strong> Sebanyak {{ $summary['unknown_value_rows'] }} baris belum memiliki snapshot harga beli. Total hanya mencakup nilai yang diketahui.
        </div>
    @endif

</body>

</html>