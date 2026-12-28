<?php

namespace App\Http\Controllers;

use App\Models\DiscountSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DiscountSettingController extends Controller
{
    public function edit()
    {
        $settings = DiscountSetting::query()
            ->with('updatedBy')
            ->withCount('histories')
            ->orderBy('id')
            ->get();
        $summary = [
            'total' => $settings->count(),
            'active' => $settings->where('is_active', true)->count(),
            'inactive' => $settings->where('is_active', false)->count(),
        ];

        return view('diskon.index', compact('settings', 'summary'));
    }

    public function create()
    {
        return view('diskon.edit', ['setting' => new DiscountSetting([
            'nama_kebijakan' => '',
            'is_active' => true,
            'minimum_purchase' => 0,
            'percentage' => 5,
            'condition_operator' => 'gt',
        ])]);
    }

    public function store(Request $request)
    {
        $validated = $this->validatedInput($request);

        $setting = DB::transaction(function () use ($validated): DiscountSetting {
            $this->assertNoActiveDuplicate($validated);
            $setting = DiscountSetting::create($validated + [
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);
            $setting->histories()->create([
                'user_id' => Auth::id(),
                'jenis_perubahan' => 'Dibuat',
                'data_sebelum' => null,
                'data_sesudah' => $this->snapshot($setting),
            ]);

            return $setting;
        }, 5);

        return redirect()->route('diskon.show', $setting)
            ->with('success', 'Kebijakan diskon berhasil dibuat.');
    }

    public function show(DiscountSetting $discountSetting)
    {
        $discountSetting->load(['updatedBy', 'histories.user']);

        return view('diskon.show', ['setting' => $discountSetting]);
    }

    public function editRule(DiscountSetting $discountSetting)
    {
        return view('diskon.edit', ['setting' => $discountSetting]);
    }

    public function update(Request $request, DiscountSetting $discountSetting)
    {
        $validated = $this->validatedInput($request);

        DB::transaction(function () use ($validated, $discountSetting): void {
            $setting = DiscountSetting::query()
                ->whereKey($discountSetting->id)
                ->lockForUpdate()
                ->firstOrFail();
            $before = $this->snapshot($setting);
            $this->assertNoActiveDuplicate($validated, $setting->id);
            $after = [
                'nama_kebijakan' => $validated['nama_kebijakan'],
                'minimum_purchase' => (int) $validated['minimum_purchase'],
                'condition_operator' => $validated['condition_operator'],
                'percentage' => (float) $validated['percentage'],
                'is_active' => (bool) $validated['is_active'],
            ];
            if ($before === $after) {
                return;
            }

            $setting->update($validated + ['updated_by' => Auth::id()]);
            $setting->histories()->create([
                'user_id' => Auth::id(),
                'jenis_perubahan' => 'Diperbarui',
                'data_sebelum' => $before,
                'data_sesudah' => $this->snapshot($setting->fresh()),
            ]);
        }, 5);

        return redirect()->route('diskon.show', $discountSetting)
            ->with('success', 'Kebijakan diskon berhasil diperbarui.');
    }

    public function toggleStatus(DiscountSetting $discountSetting)
    {
        DB::transaction(function () use ($discountSetting): void {
            $setting = DiscountSetting::query()
                ->whereKey($discountSetting->id)
                ->lockForUpdate()
                ->firstOrFail();
            $next = $this->snapshot($setting);
            $next['is_active'] = !$setting->is_active;
            if ($next['is_active']) {
                $this->assertNoActiveDuplicate($next, $setting->id);
            }

            $before = $this->snapshot($setting);
            $setting->update([
                'is_active' => $next['is_active'],
                'updated_by' => Auth::id(),
            ]);
            $setting->histories()->create([
                'user_id' => Auth::id(),
                'jenis_perubahan' => $next['is_active'] ? 'Diaktifkan kembali' : 'Dinonaktifkan',
                'data_sebelum' => $before,
                'data_sesudah' => $this->snapshot($setting->fresh()),
            ]);
        }, 5);

        return redirect()->route('diskon.show', $discountSetting)
            ->with('success', $discountSetting->fresh()->is_active
                ? 'Kebijakan diskon berhasil diaktifkan kembali.'
                : 'Kebijakan diskon berhasil dinonaktifkan.');
    }

    private function validatedInput(Request $request): array
    {
        $request->merge([
            'minimum_purchase' => \App\Support\Rupiah::normalize($request->input('minimum_purchase')),
        ]);

        return $request->validate([
            'nama_kebijakan' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'condition_operator' => ['required', Rule::in(['gt', 'gte'])],
            'minimum_purchase' => ['required', 'integer', 'min:0'],
            'percentage' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);
    }

    private function assertNoActiveDuplicate(array $data, ?int $exceptId = null): void
    {
        if (!(bool) $data['is_active']) {
            return;
        }

        $duplicate = DiscountSetting::query()
            ->where('is_active', true)
            ->where('minimum_purchase', $data['minimum_purchase'])
            ->where('condition_operator', $data['condition_operator'])
            ->where('percentage', $data['percentage'])
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'minimum_purchase' => 'Kebijakan aktif dengan operator, minimum pembelian, dan persentase yang sama sudah tersedia.',
            ]);
        }
    }

    private function snapshot(DiscountSetting $setting): array
    {
        return [
            'nama_kebijakan' => $setting->nama_kebijakan,
            'minimum_purchase' => (int) $setting->minimum_purchase,
            'condition_operator' => $setting->condition_operator,
            'percentage' => (float) $setting->percentage,
            'is_active' => (bool) $setting->is_active,
        ];
    }
}
