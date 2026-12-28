<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Laporan Stok TERAPOS</title>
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
            border-bottom: 2px solid #6d28d9;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }

        .brand-title {
            font-size: 16px;
            font-weight: bold;
            color: #6d28d9;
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

        .summary-box-critical {
            border: 1px solid #fecaca;
            background-color: #fef2f2;
        }

        .summary-box-highlight {
            border: 1px solid #c4b5fd;
            background-color: #f5f3ff;
        }

        .summary-label {
            font-size: 6.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 2px;
        }

        .summary-box-critical .summary-label {
            color: #b91c1c;
        }

        .summary-box-highlight .summary-label {
            color: #5b21b6;
        }

        .summary-value {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }

        .summary-box-critical .summary-value {
            color: #b91c1c;
        }

        .summary-box-highlight .summary-value {
            color: #4c1d95;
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
            background-color: #6d28d9;
            color: #ffffff;
            font-size: 6.8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.2px;
            padding: 5px 3px;
            border: 1px solid #5b21b6;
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
            padding: 4px 3px;
            border: 1px solid #e2e8f0;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
            font-size: 7.2px;
        }

        .report tbody tr:nth-child(even) {
            background-color: #faf5ff;
        }

        .code-text {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 6.6px;
            font-weight: bold;
            color: #5b21b6;
            background-color: #f3e8ff;
            padding: 1.5px 4px;
            border-radius: 3px;
            border: 1px solid #ddd6fe;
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

        .badge-status {
            display: inline-block;
            padding: 1.5px 4px;
            border-radius: 3px;
            font-size: 6px;
            font-weight: bold;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .out {
            background-color: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fca5a5;
        }

        .low {
            background-color: #fef3c7;
            color: #b45309;
            border: 1px solid #fcd34d;
        }

        .safe {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
        }

        .grand-total-row td {
            background-color: #f5f3ff !important;
            border-top: 2px solid #6d28d9;
            border-bottom: 2px solid #6d28d9;
            padding: 6px 4px;
            font-weight: bold;
            font-size: 7.2px;
            color: #4c1d95;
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
                <td>TERAPOS — Laporan Persediaan Stok</td>
                <td style="text-align: right;">Halaman <span class="page-number"></span></td>
            </tr>
        </table>
    </div>

    <table class="header-table">
        <tr>
            <td style="vertical-align: bottom; width: 45%;">
                <div class="brand-title">TERAPOS</div>
                <div class="brand-subtitle">Sistem Informasi Point of Sale & Inventori</div>
            </td>
            <td style="vertical-align: bottom; width: 55%;">
                <div class="report-title">
                    {{ ($filters['status'] ?? '') === 'critical' ? 'Laporan Stok Kritis (Perlu Restock)' : 'Laporan Stok' }}
                </div>
                <div class="report-meta">
                    Dicetak: <strong>{{ \App\Support\BusinessTime::now()->format('d/m/Y H:i') }}</strong>
                    | Periode: <strong>{{ $period['label'] }}</strong>
                    @if (!empty($filters['status']) && $filters['status'] !== 'all')
                        | Status: <strong>{{ strtoupper($filters['status']) }}</strong>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td class="summary-box" style="width: {{ $isOwner ? '18%' : '25%' }};">
                <div class="summary-label">Total Barang</div>
                <div class="summary-value nowrap">{{ number_format($summary['products'], 0, ',', '.') }} Item</div>
            </td>
            <td class="summary-box summary-box-critical" style="width: {{ $isOwner ? '18%' : '25%' }};">
                <div class="summary-label">Stok Kritis</div>
                <div class="summary-value nowrap">{{ number_format($summary['critical'], 0, ',', '.') }} Item</div>
            </td>
            <td class="summary-box" style="width: {{ $isOwner ? '18%' : '25%' }};">
                <div class="summary-label">Qty Masuk</div>
                <div class="summary-value nowrap">{{ number_format($summary['periodIn'], 0, ',', '.') }}</div>
            </td>
            <td class="summary-box" style="width: {{ $isOwner ? '18%' : '25%' }};">
                <div class="summary-label">Qty Keluar</div>
                <div class="summary-value nowrap">{{ number_format($summary['periodOut'], 0, ',', '.') }}</div>
            </td>
            @if ($isOwner)
                <td class="summary-box summary-box-highlight" style="width: 28%;">
                    <div class="summary-label">Nilai Persediaan (Harga Beli)</div>
                    <div class="summary-value nowrap">Rp {{ number_format($summary['inventoryValue'], 0, ',', '.') }}</div>
                </td>
            @endif
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th class="center" style="width: 4%;">No</th>
                <th style="width: {{ $isOwner ? '10%' : '11%' }};">Kode</th>
                <th style="width: {{ $isOwner ? '19%' : '25%' }};">Nama Barang</th>
                <th style="width: {{ $isOwner ? '10%' : '14%' }};">Kategori</th>
                <th class="right" style="width: {{ $isOwner ? '7%' : '8%' }};">Stok</th>
                <th class="center" style="width: {{ $isOwner ? '4%' : '6%' }};">Min</th>
                <th class="center" style="width: {{ $isOwner ? '5%' : '7%' }};">Masuk</th>
                <th class="center" style="width: {{ $isOwner ? '5%' : '7%' }};">Keluar</th>
                @if ($isOwner)
                    <th class="right" style="width: 9%;">Harga Beli</th>
                @endif
                <th class="right" style="width: {{ $isOwner ? '9%' : '11%' }};">Harga Jual</th>
                @if ($isOwner)
                    <th class="right" style="width: 11%;">Nilai Stok</th>
                @endif
                <th class="center" style="width: 7%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($products as $product)
                @php
                    $nilaiStok = $isOwner ? $product->stok * $product->harga_beli : null;
                @endphp
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td>
                        <span class="code-text">{{ $product->kode_produk }}</span>
                    </td>
                    <td><strong>{{ $product->nama_produk }}</strong></td>
                    <td>{{ $product->category?->nama_kategori ?? '-' }}</td>
                    <td class="right nowrap">
                        <strong>{{ number_format($product->stok, 0, ',', '.') }}</strong>
                        <span style="color: #64748b; font-size: 6px;">{{ $product->satuan }}</span>
                    </td>
                    <td class="center" style="color: #64748b;">
                        {{ number_format($product->stok_minimum, 0, ',', '.') }}
                    </td>
                    <td class="center">{{ number_format($product->period_in ?? 0, 0, ',', '.') }}</td>
                    <td class="center">{{ number_format($product->period_out ?? 0, 0, ',', '.') }}</td>
                    @if ($isOwner)
                        <td class="right nowrap">Rp {{ number_format($product->harga_beli, 0, ',', '.') }}</td>
                    @endif
                    <td class="right nowrap">Rp {{ number_format($product->harga_jual, 0, ',', '.') }}</td>
                    @if ($isOwner)
                        <td class="right nowrap"><strong>Rp {{ number_format($nilaiStok, 0, ',', '.') }}</strong></td>
                    @endif
                    <td class="center">
                        @if ((int) $product->stok === 0)
                            <span class="badge-status out">HABIS</span>
                        @elseif ($product->stok <= $product->stok_minimum)
                            <span class="badge-status low">MENIPIS</span>
                        @else
                            <span class="badge-status safe">AMAN</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $isOwner ? 12 : 10 }}" class="empty">Tidak ada barang untuk filter ini.</td>
                </tr>
            @endforelse
        </tbody>

        @if ($products->count() > 0)
            <tfoot>
                <tr class="grand-total-row">
                    <td colspan="4">TOTAL ({{ number_format($summary['products'], 0, ',', '.') }} BARANG)</td>
                    <td class="right nowrap">{{ number_format($products->sum('stok'), 0, ',', '.') }}</td>
                    <td></td>
                    <td class="center nowrap">{{ number_format($summary['periodIn'], 0, ',', '.') }}</td>
                    <td class="center nowrap">{{ number_format($summary['periodOut'], 0, ',', '.') }}</td>
                    @if ($isOwner)
                        <td></td>
                    @endif
                    <td></td>
                    @if ($isOwner)
                        <td class="right nowrap">Rp {{ number_format($summary['inventoryValue'], 0, ',', '.') }}</td>
                    @endif
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </table>

</body>

</html>