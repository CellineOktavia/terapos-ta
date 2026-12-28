@extends('app.master')

@section('content')
    <style>
        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }

        .terapos-page-header {
            background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%);
            border: 1px solid #bbf7d0;
            border-radius: 18px;
            padding: 20px 24px;
            box-shadow: 0 4px 20px rgba(22, 163, 74, 0.06);
        }

        .header-icon-wrapper {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: linear-gradient(135deg, #15803d, #22c55e);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            box-shadow: 0 6px 16px rgba(22, 163, 74, 0.25);
            flex-shrink: 0;
        }

        .btn-add-terapos {
            background: linear-gradient(135deg, #15803d, #16a34a);
            border: none;
            color: #ffffff;
            padding: 10px 20px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 12px rgba(22, 163, 74, 0.22);
            transition: all 0.25s ease;
        }

        .btn-add-terapos:hover {
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(22, 163, 74, 0.32);
        }

        .discount-stat-card {
            border: 1px solid #e2e8f0 !important;
            border-radius: 16px !important;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.03) !important;
            background: #ffffff;
            padding: 18px 20px;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            transition: all 0.2s ease;
        }

        .discount-stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.06) !important;
        }

        .stat-label {
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
            display: block;
        }

        .stat-value {
            font-size: 1.65rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.4px;
            line-height: 1.2;
        }

        .stat-icon-box {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            flex-shrink: 0;
        }

        .card-terapos {
            border: 1px solid #e2e8f0 !important;
            border-radius: 16px !important;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.03) !important;
            background-color: #ffffff;
            overflow: hidden;
        }

        .card-header-green {
            background: linear-gradient(135deg, #15803d 0%, #16a34a 100%);
            color: #ffffff;
            font-weight: 600;
            padding: 15px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 0.95rem;
        }

        .table-terapos th {
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #e2e8f0;
            padding: 14px 16px;
            background-color: #f8fafc;
            white-space: nowrap;
        }

        .table-terapos td {
            padding: 14px 16px;
            border-bottom: 1px solid #f1f5f9;
            color: #1e293b;
            vertical-align: middle;
            font-size: 0.875rem;
        }

        .table-terapos tbody tr:hover {
            background-color: #f0fdf4;
        }

        .discount-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
            font-weight: 800;
            font-size: 0.85rem;
            padding: 4px 11px;
            border-radius: 10px;
            white-space: nowrap;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 12px;
            white-space: nowrap;
        }

        .status-badge-active {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
        }

        .status-badge-inactive {
            background-color: #f1f5f9;
            color: #64748b;
            border: 1px solid #cbd5e1;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            display: inline-block;
        }

        @media (max-width: 575.98px) {
            .terapos-page-header {
                padding: 16px;
            }
            .btn-add-terapos {
                width: 100%;
            }
        }
    </style>

    <div class="container-fluid px-0">
        <!-- Header Halaman -->
        <div class="terapos-page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div class="d-flex align-items-center gap-3">
                <div class="header-icon-wrapper">
                    <i class="bi bi-percent"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-dark mb-0" style="letter-spacing: -0.3px;">Kelola Diskon</h3>
                    <p class="text-muted small mb-0 mt-1">Kelola beberapa kebijakan diskon untuk transaksi baru.</p>
                </div>
            </div>
            <a href="{{ route('diskon.create') }}" class="btn-add-terapos">
                <i class="bi bi-plus-lg"></i>
                <span>Tambah Diskon</span>
            </a>
        </div>

        <!-- Notifikasi -->
        @if (session('success'))
            <div class="alert alert-success border-0 rounded-3 shadow-sm d-flex align-items-center gap-2 mb-4">
                <i class="bi bi-check-circle-fill fs-5"></i>
                <div>{{ session('success') }}</div>
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger border-0 rounded-3 shadow-sm mb-4">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Ringkasan Statistik -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-sm-6 col-md-4">
                <div class="discount-stat-card border-start border-primary border-4">
                    <div>
                        <span class="stat-label text-primary">Total Kebijakan Diskon</span>
                        <div class="stat-value tabular-nums">{{ $summary['total'] }}</div>
                    </div>
                    <div class="stat-icon-box" style="background-color: #dbeafe; color: #2563eb;">
                        <i class="bi bi-tags-fill"></i>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-md-4">
                <div class="discount-stat-card border-start border-success border-4">
                    <div>
                        <span class="stat-label text-success">Diskon Aktif</span>
                        <div class="stat-value text-success tabular-nums">{{ $summary['active'] }}</div>
                    </div>
                    <div class="stat-icon-box" style="background-color: #dcfce7; color: #16a34a;">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-12 col-md-4">
                <div class="discount-stat-card border-start border-secondary border-4">
                    <div>
                        <span class="stat-label">Diskon Nonaktif</span>
                        <div class="stat-value text-secondary tabular-nums">{{ $summary['inactive'] }}</div>
                    </div>
                    <div class="stat-icon-box" style="background-color: #f1f5f9; color: #64748b;">
                        <i class="bi bi-pause-circle-fill"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Kebijakan Diskon -->
        <div class="card card-terapos">
            <div class="card-header-green">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-list-check"></i>
                    <span>Daftar Kebijakan Diskon</span>
                </div>
                <span class="badge bg-white text-success rounded-pill px-3 py-1 fw-bold shadow-sm" style="font-size: 12px;">
                    {{ $summary['total'] }} Kebijakan
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-borderless table-terapos align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">Nama Kebijakan</th>
                            <th>Ketentuan Pembelian</th>
                            <th>Minimum Pembelian</th>
                            <th class="text-center">Diskon</th>
                            <th class="text-center">Status</th>
                            <th>Terakhir Diperbarui</th>
                            <th class="text-center pe-4" style="min-width: 130px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($settings as $setting)
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark">{{ $setting->nama_kebijakan }}</div>
                                </td>
                                <td class="text-muted">
                                    {{ $setting->condition_operator === 'gt' ? 'Pembelian >' : 'Pembelian ≥' }}
                                    <span class="fw-semibold text-dark tabular-nums">Rp {{ \App\Support\Rupiah::format($setting->minimum_purchase) }}</span>
                                </td>
                                <td class="fw-semibold tabular-nums text-nowrap">
                                    Rp {{ \App\Support\Rupiah::format($setting->minimum_purchase) }}
                                </td>
                                <td class="text-center">
                                    <span class="discount-pill tabular-nums">
                                        {{ \App\Support\Rupiah::format($setting->percentage) }}%
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="status-badge {{ $setting->is_active ? 'status-badge-active' : 'status-badge-inactive' }}">
                                        <span class="status-dot" style="background-color: {{ $setting->is_active ? '#16a34a' : '#94a3b8' }};"></span>
                                        {{ $setting->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    <div class="fw-medium text-dark">{{ \App\Support\BusinessTime::display($setting->updated_at) }}</div>
                                    <div>{{ $setting->updatedBy?->name ?? 'Belum diperbarui' }}</div>
                                </td>
                                <td class="text-center pe-4 action-cell">
                                    <div class="terapos-action-group">
                                        <a class="action-btn btn-view" href="{{ route('diskon.show', $setting) }}"
                                            title="Detail dan Riwayat" aria-label="Detail dan riwayat {{ $setting->nama_kebijakan }}">
                                            <i class="bi bi-eye-fill"></i>
                                        </a>
                                        <a class="action-btn btn-edit" href="{{ route('diskon.rule.edit', $setting) }}"
                                            title="Edit Kebijakan" aria-label="Edit {{ $setting->nama_kebijakan }}">
                                            <i class="bi bi-pencil-fill"></i>
                                        </a>
                                        <form class="d-inline" method="POST" action="{{ route('diskon.status', $setting) }}"
                                            data-terapos-confirm-title="{{ $setting->is_active ? 'Nonaktifkan Kebijakan Diskon?' : 'Aktifkan Kembali Kebijakan Diskon?' }}"
                                            data-terapos-confirm-message="{{ $setting->nama_kebijakan }}"
                                            data-terapos-confirm-tone="{{ $setting->is_active ? 'danger' : 'success' }}"
                                            data-terapos-confirm-text="{{ $setting->is_active ? 'Nonaktifkan' : 'Aktifkan Kembali' }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="action-btn {{ $setting->is_active ? 'btn-delete' : 'btn-activate' }}"
                                                type="submit" title="{{ $setting->is_active ? 'Nonaktifkan' : 'Aktifkan Kembali' }}"
                                                aria-label="{{ $setting->is_active ? 'Nonaktifkan' : 'Aktifkan kembali' }} {{ $setting->nama_kebijakan }}">
                                                <i class="bi {{ $setting->is_active ? 'bi-toggle-off' : 'bi-toggle-on' }}"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                                        style="width: 64px; height: 64px; background-color: #f0fdf4;">
                                        <i class="bi bi-tags fs-2 text-success"></i>
                                    </div>
                                    <div class="fw-bold fs-6 text-dark">Belum ada kebijakan diskon.</div>
                                    <p class="small text-muted mb-0">Klik tombol <strong>Tambah Diskon</strong> untuk membuat kebijakan diskon baru.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection