@extends('app.master')

@section('title', 'Manajemen User — TERAPOS')

@section('content')
    <div class="container-fluid px-0">
        <div class="terapos-page-header">
            <div>
                <h1 class="h3 fw-bold text-dark">Manajemen User</h1>
                <p class="text-muted mb-0">Kelola akses Owner dan Co-Owner TERAPOS.</p>
            </div>
            <a class="btn btn-primary rounded-3 px-4 py-2 fw-semibold shadow-sm" href="{{ route('users.create') }}">
                <i class="bi bi-person-plus-fill me-1"></i> Tambah User
            </a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger border-0 rounded-3 shadow-sm mb-4" role="alert">
                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Periksa kembali data Anda.</div>
                <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="terapos-user-stat border-start border-4 border-primary">
                    <span class="text-muted small fw-semibold">Total User</span>
                    <strong class="stat-value text-primary">{{ number_format($summary['total']) }}</strong>
                </div>
            </div>
            <div class="col-md-4">
                <div class="terapos-user-stat border-start border-4 border-success">
                    <span class="text-muted small fw-semibold">User Aktif</span>
                    <strong class="stat-value text-success">{{ number_format($summary['active']) }}</strong>
                </div>
            </div>
            <div class="col-md-4">
                <div class="terapos-user-stat border-start border-4 border-secondary">
                    <span class="text-muted small fw-semibold">User Nonaktif</span>
                    <strong class="stat-value text-secondary">{{ number_format($summary['inactive']) }}</strong>
                </div>
            </div>
        </div>

        <section class="card uat-card">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center gap-2">
                <span><i class="bi bi-people-fill me-2"></i>Daftar User</span>
                <span class="badge rounded-pill bg-white text-primary">{{ number_format($users->total()) }} User</span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Nama</th>
                            <th>Email / Username</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th class="text-center pe-4" style="min-width: 120px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <td class="ps-4 fw-semibold">{{ $user->name }}</td>
                                <td class="text-break">{{ $user->email }}</td>
                                <td>
                                    <span class="badge rounded-pill {{ $user->isOwner() ? 'text-bg-primary' : 'text-bg-success' }}">
                                        {{ $user->display_role }}
                                    </span>
                                </td>
                                <td>
                                    <span class="badge rounded-pill {{ $user->aktif ? 'text-bg-success' : 'text-bg-secondary' }}">
                                        <i class="bi {{ $user->aktif ? 'bi-check-circle-fill' : 'bi-dash-circle-fill' }} me-1"></i>
                                        {{ $user->aktif ? 'Aktif' : 'Tidak Aktif' }}
                                    </span>
                                </td>
                                <td class="text-center action-cell">
                                    <div class="terapos-action-group">
                                        <a class="action-btn btn-edit" href="{{ route('users.edit', $user) }}"
                                            title="Edit User" aria-label="Edit user {{ $user->name }}">
                                            <i class="bi bi-pencil-fill"></i>
                                        </a>
                                        @if (!$user->is(auth()->user()))
                                            <form method="POST" action="{{ route('users.status', $user) }}" class="d-inline"
                                                data-terapos-confirm-title="{{ $user->aktif ? 'Nonaktifkan User?' : 'Aktifkan Kembali User?' }}"
                                                data-terapos-confirm-message="Akun {{ $user->name }} akan {{ $user->aktif ? 'dinonaktifkan' : 'diaktifkan kembali' }}."
                                                data-terapos-confirm-tone="{{ $user->aktif ? 'danger' : 'success' }}"
                                                data-terapos-confirm-text="{{ $user->aktif ? 'Nonaktifkan' : 'Aktifkan Kembali' }}">
                                                @csrf
                                                @method('PATCH')
                                                <button class="action-btn {{ $user->aktif ? 'btn-delete' : 'btn-activate' }}"
                                                    type="submit"
                                                    title="{{ $user->aktif ? 'Nonaktifkan User' : 'Aktifkan Kembali User' }}"
                                                    aria-label="{{ $user->aktif ? 'Nonaktifkan' : 'Aktifkan kembali' }} user {{ $user->name }}">
                                                    <i class="bi {{ $user->aktif ? 'bi-toggle-off' : 'bi-toggle-on' }}"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="text-center text-muted py-5" colspan="5">
                                    <i class="bi bi-people fs-2 d-block mb-2"></i>
                                    Belum ada user untuk ditampilkan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())
                <div class="card-footer bg-white">{{ $users->links() }}</div>
            @endif
        </section>
    </div>
@endsection
