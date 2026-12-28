@extends('app.master')

@section('content')
    @php($isEditing = $setting->exists)
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold text-dark mb-1">{{ $isEditing ? 'Edit Kebijakan Diskon' : 'Tambah Diskon' }}</h2>
                <p class="text-muted mb-0">Atur satu kebijakan diskon untuk transaksi baru.</p>
            </div>
            <a href="{{ $isEditing ? route('diskon.show', $setting) : route('diskon.edit') }}" class="btn btn-light border">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger border-0 rounded-3 shadow-sm">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card border-0 rounded-4 shadow-sm">
            <div class="card-header bg-success text-white fw-semibold rounded-top-4">Informasi Kebijakan Diskon</div>
            <div class="card-body p-4">
                <form action="{{ $isEditing ? route('diskon.update', $setting) : route('diskon.store') }}" method="POST" id="discount-settings-form">
                    @csrf
                    @if ($isEditing)
                        @method('PUT')
                    @endif

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="nama_kebijakan" class="form-label fw-semibold">Nama Kebijakan</label>
                            <input class="form-control" id="nama_kebijakan" name="nama_kebijakan" maxlength="255"
                                value="{{ old('nama_kebijakan', $setting->nama_kebijakan) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label for="is_active" class="form-label fw-semibold">Status</label>
                            <select class="form-select" id="is_active" name="is_active" required>
                                <option value="1" @selected((string) old('is_active', (int) $setting->is_active) === '1')>Aktif</option>
                                <option value="0" @selected((string) old('is_active', (int) $setting->is_active) === '0')>Nonaktif</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="condition_operator" class="form-label fw-semibold">Ketentuan Minimum Pembelian</label>
                            <select class="form-select" id="condition_operator" name="condition_operator" required>
                                <option value="gt" @selected(old('condition_operator', $setting->condition_operator) === 'gt')>Lebih dari (&gt;)</option>
                                <option value="gte" @selected(old('condition_operator', $setting->condition_operator) === 'gte')>Minimal atau lebih dari sama dengan (&ge;)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="minimum_purchase" class="form-label fw-semibold">Nominal Minimum Pembelian</label>
                            <div class="input-group">
                                <span class="input-group-text">Rp</span>
                                <input data-currency="0" class="form-control" id="minimum_purchase" name="minimum_purchase"
                                    type="text" inputmode="numeric"
                                    value="{{ old('minimum_purchase', $setting->minimum_purchase) }}" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="percentage" class="form-label fw-semibold">Persentase Diskon</label>
                            <div class="input-group">
                                <input class="form-control" id="percentage" name="percentage" type="number" step="0.01"
                                    min="0.01" max="100" value="{{ old('percentage', $setting->percentage) }}" required>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4 mb-0" aria-live="polite">
                        <div class="fw-semibold mb-2">Preview Aturan</div>
                        <div id="discount-rule-preview" class="small text-muted"></div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4">
                        @if ($isEditing)
                            <div class="small text-muted">
                                <div>Terakhir diperbarui: {{ \App\Support\BusinessTime::display($setting->updated_at) ?? '-' }}</div>
                                <div>Diubah oleh: {{ $setting->updatedBy?->name ?? 'Belum diperbarui' }}</div>
                            </div>
                        @else
                            <span class="small text-muted">Aturan ini berlaku untuk transaksi baru setelah disimpan.</span>
                        @endif
                        <button class="btn btn-success px-4" type="submit" id="save-discount-settings">
                            <i class="bi bi-check-lg me-1"></i> {{ $isEditing ? 'Simpan Perubahan' : 'Buat Kebijakan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('discount-settings-form');
            const active = document.getElementById('is_active');
            const operator = document.getElementById('condition_operator');
            const minimum = document.getElementById('minimum_purchase');
            const percentage = document.getElementById('percentage');
            const preview = document.getElementById('discount-rule-preview');

            function rupiah(value) {
                return 'Rp ' + Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
            }

            function updatePreview() {
                const min = TeraposCurrency.number(minimum.value);
                const percent = Number(percentage.value || 0);
                if (active.value !== '1') {
                    preview.textContent = 'Kebijakan ini nonaktif dan tidak digunakan pada transaksi baru.';
                    return;
                }

                const firstEligible = operator.value === 'gt' ? min + 1 : min;
                const discount = Math.round((firstEligible * percent / 100 + Number.EPSILON) * 100) / 100;
                preview.textContent = 'Pembelian ' + (operator.value === 'gt' ? 'lebih dari ' : 'minimal ') +
                    rupiah(min) + ' memperoleh diskon ' + percent + '% (contoh nominal ' +
                    rupiah(discount) + ').';
            }

            [active, operator, minimum, percentage].forEach(input => input.addEventListener('input', updatePreview));
            form.addEventListener('submit', function() {
                document.getElementById('save-discount-settings').disabled = true;
            });
            updatePreview();
        });
    </script>
@endpush
