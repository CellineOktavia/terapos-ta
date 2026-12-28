@extends('app.master')

@section('content')
    <div class="container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h2 class="fw-bold text-dark mb-1">{{ $setting->nama_kebijakan }}</h2>
                <p class="text-muted mb-0">Riwayat perubahan kebijakan diskon.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('diskon.edit') }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                <a href="{{ route('diskon.rule.edit', $setting) }}" class="btn btn-warning"><i class="bi bi-pencil-fill me-1"></i> Edit</a>
            </div>
        </div>

        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <div class="card border-0 rounded-4 shadow-sm mb-4">
            <div class="card-header bg-white fw-bold">Detail Kebijakan</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3"><span class="text-muted small d-block">Ketentuan</span>{{ $setting->condition_operator === 'gt' ? 'Lebih dari' : 'Minimal atau sama dengan' }}</div>
                    <div class="col-md-3"><span class="text-muted small d-block">Minimum Pembelian</span>Rp {{ \App\Support\Rupiah::format($setting->minimum_purchase) }}</div>
                    <div class="col-md-3"><span class="text-muted small d-block">Diskon</span>{{ \App\Support\Rupiah::format($setting->percentage) }}%</div>
                    <div class="col-md-3"><span class="text-muted small d-block">Status</span>{{ $setting->is_active ? 'Aktif' : 'Nonaktif' }}</div>
                </div>
            </div>
        </div>

        <div class="card border-0 rounded-4 shadow-sm">
            <div class="card-header bg-white fw-bold"><i class="bi bi-clock-history me-1"></i> Riwayat Perubahan</div>
            <div class="card-body">
                @forelse ($setting->histories as $history)
                    @php($before = $history->data_sebelum ?? [])
                    @php($after = $history->data_sesudah)
                    <div class="border-start border-3 border-success ps-3 mb-4">
                        <div class="fw-bold">{{ \App\Support\BusinessTime::display($history->created_at) }}</div>
                        <div class="small text-muted mb-2">{{ $history->jenis_perubahan }} oleh {{ $history->user?->name ?? 'Tidak tercatat' }}</div>
                        @foreach (['nama_kebijakan' => 'Nama Kebijakan', 'minimum_purchase' => 'Minimum Pembelian', 'condition_operator' => 'Operator', 'percentage' => 'Persentase', 'is_active' => 'Status'] as $key => $label)
                            @if (!array_key_exists($key, $before))
                                <div class="small">{{ $label }}: {{ $key === 'minimum_purchase' ? 'Rp ' . \App\Support\Rupiah::format($after[$key]) : ($key === 'percentage' ? \App\Support\Rupiah::format($after[$key]) . '%' : ($key === 'is_active' ? ($after[$key] ? 'Aktif' : 'Nonaktif') : $after[$key])) }}</div>
                            @elseif (($before[$key] ?? null) !== ($after[$key] ?? null))
                                <div class="small">{{ $label }}:
                                    @if ($key === 'minimum_purchase')
                                        Rp {{ \App\Support\Rupiah::format($before[$key]) }} → Rp {{ \App\Support\Rupiah::format($after[$key]) }}
                                    @elseif ($key === 'percentage')
                                        {{ \App\Support\Rupiah::format($before[$key]) }}% → {{ \App\Support\Rupiah::format($after[$key]) }}%
                                    @elseif ($key === 'is_active')
                                        {{ $before[$key] ? 'Aktif' : 'Nonaktif' }} → {{ $after[$key] ? 'Aktif' : 'Nonaktif' }}
                                    @else
                                        {{ $before[$key] }} → {{ $after[$key] }}
                                    @endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                @empty
                    <p class="text-muted mb-0">Belum ada riwayat perubahan.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
