@extends('app.master')

@php($isEditing = $managedUser->exists)

@section('title', ($isEditing ? 'Edit User' : 'Tambah User') . ' — TERAPOS')

@section('content')
    <div class="container-fluid px-0 terapos-user-form">
        <div class="terapos-page-header">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">{{ $isEditing ? 'Edit User' : 'Tambah User' }}</h1>
                <p class="text-muted mb-0">
                    {{ $isEditing ? 'Perbarui informasi dan hak akses akun.' : 'Buat akun Owner atau Co-Owner baru untuk TERAPOS.' }}
                </p>
            </div>
            <a class="btn btn-outline-secondary rounded-3 px-3 py-2 fw-semibold" href="{{ route('users.index') }}">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger border-0 rounded-3 shadow-sm mb-4" role="alert">
                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Periksa kembali data Anda.</div>
                <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" autocomplete="off"
            action="{{ $isEditing ? route('users.update', $managedUser) : route('users.store') }}">
            @csrf
            @if ($isEditing) @method('PUT') @endif

            <section class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <i class="bi bi-person-vcard-fill me-2"></i>Informasi User
                </div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="name" class="form-label">Nama Lengkap</label>
                            <input id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name', $isEditing ? $managedUser->name : '') }}" required maxlength="255"
                                autocomplete="off" autocapitalize="words">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label">Email / Username</label>
                            <input id="email" type="email" name="email"
                                class="form-control @error('email') is-invalid @enderror"
                                value="{{ old('email', $isEditing ? $managedUser->email : '') }}" required maxlength="255"
                                autocomplete="off" autocorrect="off" spellcheck="false" data-lpignore="true">
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="role" class="form-label">Role</label>
                            <select id="role" name="role" class="form-select @error('role') is-invalid @enderror" required>
                                @unless ($isEditing)
                                    <option value="" @selected(old('role', '') === '')>Pilih role user</option>
                                @endunless
                                <option value="owner" @selected(old('role', $isEditing ? $managedUser->role : '') === 'owner')>Owner</option>
                                <option value="co_owner" @selected(old('role', $isEditing ? $managedUser->role : '') === 'co_owner')>Co-Owner</option>
                            </select>
                            @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="aktif" class="form-label">Status</label>
                            <select id="aktif" name="aktif" class="form-select @error('aktif') is-invalid @enderror" required>
                                <option value="1" @selected((string) old('aktif', $isEditing ? (int) $managedUser->aktif : 1) === '1')>Aktif</option>
                                <option value="0" @selected((string) old('aktif', $isEditing ? (int) $managedUser->aktif : 1) === '0')>Tidak Aktif</option>
                            </select>
                            @error('aktif')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-4">
                <div class="card-header text-white" style="background: linear-gradient(135deg, #6f42c1, #8b5cf6);">
                    <i class="bi bi-shield-lock-fill me-2"></i>Keamanan Akun
                </div>
                <div class="card-body p-4">
                    @if ($isEditing)
                        <p class="small text-muted mb-3">Kosongkan password jika tidak ingin mengubah password akun.</p>
                    @else
                        <p class="small text-muted mb-3">Gunakan password minimal 8 karakter.</p>
                    @endif
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="password" class="form-label">{{ $isEditing ? 'Password Baru' : 'Password' }}</label>
                            <div class="input-group">
                                <input id="password" type="password" name="password"
                                    class="form-control @error('password') is-invalid @enderror"
                                    {{ $isEditing ? '' : 'required' }} minlength="8"
                                    autocomplete="new-password" data-lpignore="true">
                                <button class="btn btn-outline-secondary password-visibility" type="button"
                                    aria-label="Tampilkan password" aria-pressed="false" data-password-target="password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="password_confirmation" class="form-label">Konfirmasi Password</label>
                            <div class="input-group">
                                <input id="password_confirmation" type="password" name="password_confirmation"
                                    class="form-control" {{ $isEditing ? '' : 'required' }} minlength="8"
                                    autocomplete="new-password" data-lpignore="true">
                                <button class="btn btn-outline-secondary password-visibility" type="button"
                                    aria-label="Tampilkan konfirmasi password" aria-pressed="false"
                                    data-password-target="password_confirmation">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div class="d-flex justify-content-end gap-2 flex-wrap mb-4">
                <a class="btn btn-light border rounded-3 px-4 py-2 fw-semibold" href="{{ route('users.index') }}">Batal</a>
                <button type="submit" class="btn btn-primary rounded-3 px-4 py-2 fw-semibold">
                    <i class="bi bi-check-lg me-1"></i>{{ $isEditing ? 'Simpan Perubahan' : 'Simpan User' }}
                </button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('.password-visibility').forEach(function(button) {
            button.addEventListener('click', function() {
                const input = document.getElementById(this.dataset.passwordTarget);
                const visible = input.type === 'password';
                input.type = visible ? 'text' : 'password';
                this.setAttribute('aria-pressed', visible ? 'true' : 'false');
                this.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
                this.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
                input.focus();
            });
        });
    </script>
@endpush
