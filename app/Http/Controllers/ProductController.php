<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function autocomplete(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        $searchLower = mb_strtolower($search);
        $includeInactive = $request->boolean('include_inactive');
        $activeOnly = !$includeInactive && !in_array($request->input('status'), ['all', 'inactive'], true);

        $query = Product::query()
            ->with('category:id,nama_kategori')
            ->when($activeOnly, fn ($q) => $q->where('aktif', true))
            ->when($request->boolean('available_only'), fn ($q) => $q->where('stok', '>', 0))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('aktif', false))
            ->when($request->input('category_id'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->input('merk'), fn ($q, $brand) => $q->where('merk', $brand))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('kode_produk', 'like', $like)
                        ->orWhere('nama_produk', 'like', $like)
                        ->orWhere('merk', 'like', $like);
                });
            });

        if ($search !== '') {
            $query->orderByRaw(
                'CASE WHEN LOWER(kode_produk) = ? THEN 0 WHEN LOWER(kode_produk) LIKE ? THEN 1 WHEN LOWER(nama_produk) LIKE ? THEN 2 ELSE 3 END',
                [$searchLower, $searchLower . '%', $searchLower . '%']
            );
        }

        $products = $query
            ->orderBy('nama_produk')
            ->limit(10)
            ->get();

        $isOwner = Auth::check() && Auth::user()->isOwner();

        return response()->json($products->map(fn (Product $product) => [
            'id' => $product->id,
            'code' => $product->kode_produk,
            'name' => $product->nama_produk,
            'merk' => $product->merk,
            'category' => $product->category?->nama_kategori,
            'stock' => (int) $product->stok,
            ...($isOwner ? ['buy_price' => (float) $product->harga_beli] : []),
            'sell_price' => (float) $product->harga_jual,
            'unit' => $product->satuan,
            'display' => $product->kode_produk . ' — ' . $product->nama_produk,
            'extra' => implode(' · ', array_filter([
                $product->category?->nama_kategori,
                $product->merk,
                'Stok ' . $product->stok . ' ' . $product->satuan,
                $isOwner ? 'Harga beli Rp ' . \App\Support\Rupiah::format($product->harga_beli) : null,
                'Harga jual Rp ' . \App\Support\Rupiah::format($product->harga_jual),
            ])),
        ]));
    }

    public function brandAutocomplete(Request $request)
    {
        $search = trim((string) $request->input('q', ''));

        $brands = Product::query()
            ->whereNotNull('merk')
            ->where('merk', '<>', '')
            ->when($search !== '', fn ($q) => $q->where('merk', 'like', '%' . $search . '%'))
            ->select('merk')
            ->distinct()
            ->orderBy('merk')
            ->limit(50)
            ->pluck('merk')
            ->map(fn (string $name) => ['name' => $name])
            ->values();

        return response()->json($brands);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'merk' => ['nullable', 'string', 'max:255'],
        ]);

        $columns = ['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'stok', 'stok_minimum', 'harga_jual', 'aktif'];
        if (Auth::user()->isOwner()) {
            $columns[] = 'harga_beli';
        }

        $products = Product::query()
            ->select($columns)
            ->with('category')
            ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
            ->when($filters['merk'] ?? null, fn ($query, $merk) => $query->whereRaw('LOWER(merk) = ?', [mb_strtolower($merk)]))
            ->when(($filters['status'] ?? 'active') !== 'all', function ($query) use ($filters) {
                $query->where('aktif', ($filters['status'] ?? 'active') === 'active');
            })
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%' . trim($search) . '%';
                $query->where(function ($sub) use ($like) {
                    $sub->where('kode_produk', 'like', $like)
                        ->orWhere('nama_produk', 'like', $like)
                        ->orWhere('merk', 'like', $like);
                });
            })
            ->orderBy('nama_produk')
            ->paginate(25)
            ->withQueryString();

        $categories = Category::query()->orderBy('nama_kategori')->get(['id', 'nama_kategori']);
        $brands = Product::query()
            ->whereNotNull('merk')
            ->where('merk', '<>', '')
            ->select('merk')
            ->distinct()
            ->orderBy('merk')
            ->pluck('merk');

        $statusCounts = [
            'all' => Product::count(),
            'active' => Product::where('aktif', true)->count(),
            'inactive' => Product::where('aktif', false)->count(),
        ];

        return view('produk.index', compact('products', 'filters', 'categories', 'brands', 'statusCounts'));
    }

    public function show(Product $product)
    {
        $columns = ['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'stok', 'stok_minimum', 'harga_jual', 'deskripsi', 'aktif', 'created_at', 'updated_at'];
        if (Auth::user()->isOwner()) {
            $columns[] = 'harga_beli';
        }

        $product = Product::query()->select($columns)->findOrFail($product->id);
        $product->load([
            'category',
            'priceHistories' => fn ($query) => $query->with('user')->when(!Auth::user()->isOwner(), fn ($q) => $q->where('jenis_harga', 'jual'))->latest(),
            'stockMovements' => fn ($query) => $query->with('user')->latest()->limit(20),
        ]);

        return view('produk.show', compact('product'));
    }

    public function create()
    {
        $existingProducts = Product::query()
            ->with('category:id,nama_kategori')
            ->where('aktif', true)
            ->orderBy('nama_produk')
            ->get(['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'harga_jual']);

        return view('produk.create', [
            'categories' => Category::whereHas('products', fn ($query) => $query->where('aktif', true))
                ->orderBy('nama_kategori')
                ->get(),
            'existingProducts' => $existingProducts,
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'kode_dasar' => strtolower(preg_replace('/\s+/', '', (string) $request->input('kode_dasar'))),
            'merk' => trim((string) $request->input('merk', '')) ?: null,
            'harga_beli' => Auth::user()->isOwner() ? $this->normalizePrice($request->input('harga_beli')) : 0,
            'harga_jual' => $this->normalizePrice($request->input('harga_jual')),
        ]);

        $validated = $request->validate([
            'kode_dasar' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+$/'],
            'nama_produk' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'merk' => ['nullable', 'string', 'max:255'],
            'satuan' => ['required', Rule::in(config('terapos.product_units'))],
            'stok_minimum' => ['required', 'integer', 'min:0'],
            'harga_beli' => ['required', 'numeric', 'min:0'],
            'harga_jual' => ['required', 'numeric', 'min:0'],
            'deskripsi' => ['nullable', 'string'],
        ]);

        $duplicateName = Product::query()
            ->whereRaw('LOWER(nama_produk) = ?', [mb_strtolower(trim($validated['nama_produk']))])
            ->first();

        if ($duplicateName) {
            throw ValidationException::withMessages([
                'nama_produk' => "Nama barang sudah digunakan oleh {$duplicateName->kode_produk} ({$duplicateName->nama_produk}).",
            ]);
        }

        $code = $this->codeFromBaseAndPrice($validated['kode_dasar'], $validated['harga_jual']);
        unset($validated['kode_dasar']);

        try {
            DB::transaction(function () use ($validated, $code): void {
                if (Product::query()->where('kode_produk', $code)->exists()) {
                    throw ValidationException::withMessages([
                        'kode_dasar' => 'Kode barang tersebut sudah digunakan untuk harga jual ini.',
                    ]);
                }

                Product::create(array_merge($validated, [
                    'kode_produk' => $code,
                    'stok' => 0,
                    'aktif' => true,
                ]));
            });
        } catch (QueryException $exception) {
            if (!$this->isProductCodeCollision($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'kode_dasar' => 'Kode barang tersebut sudah digunakan untuk harga jual ini.',
            ]);
        }

        return redirect()->route('produk.index')
            ->with('success', "Data barang {$code} berhasil disimpan.");
    }

    public function edit(Product $product)
    {
        if (!Auth::user()->isOwner()) {
            $product = Product::query()
                ->select(['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'stok', 'stok_minimum', 'harga_jual', 'deskripsi', 'aktif'])
                ->findOrFail($product->id);
        }

        return view('produk.edit', [
            'product' => $product,
            'categories' => Category::where(function ($query) use ($product) {
                $query->whereHas('products', fn ($productQuery) => $productQuery->where('aktif', true))
                    ->orWhereKey($product->category_id);
            })
                ->orderBy('nama_kategori')
                ->get(),
            'existingProducts' => Product::query()->with('category:id,nama_kategori')->orderBy('nama_produk')->get(['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'harga_jual']),
            'codeBase' => $this->codeBase($product->kode_produk),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $request->merge([
            'merk' => trim((string) $request->input('merk', '')) ?: null,
            'harga_beli' => $this->normalizePrice($request->input('harga_beli', $product->harga_beli)),
            'harga_jual' => $this->normalizePrice($request->input('harga_jual')),
        ]);

        $validated = $request->validate([
            'category_id' => ['nullable', 'exists:categories,id'],
            'nama_produk' => ['required', 'string', 'max:255'],
            'merk' => ['nullable', 'string', 'max:255'],
            'satuan' => ['required', Rule::in(array_merge(
                config('terapos.product_units'),
                [$product->satuan]
            ))],
            'stok_minimum' => ['required', 'integer', 'min:0'],
            'harga_beli' => ['required', 'numeric', 'min:0'],
            'harga_jual' => ['required', 'numeric', 'min:0'],
            'deskripsi' => ['nullable', 'string'],
        ]);

        $newSalePrice = (float) $validated['harga_jual'];
        $newBuyPrice = (float) $validated['harga_beli'];
        [$belowBuyPrice, $oldCode, $updatedCode] = DB::transaction(function () use ($product, $validated, $newSalePrice, $newBuyPrice) {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $oldCode = $lockedProduct->kode_produk;
            $oldSalePrice = (float) $lockedProduct->harga_jual;
            $oldBuyPrice = (float) $lockedProduct->harga_beli;
            if ($oldSalePrice !== $newSalePrice && !Auth::user()->isOwner()) {
                abort(403, 'Hanya Owner yang dapat mengubah harga jual.');
            }
            if ($oldBuyPrice !== $newBuyPrice && !Auth::user()->isOwner()) {
                abort(403, 'Hanya Owner yang dapat mengubah harga beli.');
            }

            if ($oldSalePrice !== $newSalePrice) {
                $base = $this->codeBase($lockedProduct->kode_produk);
                $newCode = $this->codeFromBaseAndPrice($base, $newSalePrice);

                if (Product::query()->where('kode_produk', $newCode)->where('id', '<>', $lockedProduct->id)->exists()) {
                    throw ValidationException::withMessages([
                        'harga_jual' => "Kode baru {$newCode} sudah digunakan produk lain.",
                    ]);
                }

                $validated['kode_produk'] = $newCode;
            }

            $lockedProduct->update($validated);
            if ($oldBuyPrice !== $newBuyPrice) {
                ProductPriceHistory::create([
                    'product_id' => $lockedProduct->id,
                    'jenis_harga' => 'beli',
                    'harga_lama' => $oldBuyPrice,
                    'harga_baru' => $newBuyPrice,
                    'user_id' => Auth::id(),
                    'keterangan' => 'Perubahan Manual melalui Edit Barang',
                ]);
            }
            if ($oldSalePrice !== $newSalePrice) {
                ProductPriceHistory::create([
                    'product_id' => $lockedProduct->id,
                    'jenis_harga' => 'jual',
                    'harga_lama' => $oldSalePrice,
                    'harga_baru' => $newSalePrice,
                    'user_id' => Auth::id(),
                    'keterangan' => 'Perubahan Manual melalui Edit Barang',
                ]);
            }

            return [Auth::user()->isOwner() && $newSalePrice < $newBuyPrice, $oldCode, $lockedProduct->kode_produk];
        });

        $warning = $belowBuyPrice
            ? ' Peringatan: harga jual berada di bawah harga beli terakhir. Pastikan harga ini merupakan keputusan Owner/subsidi silang.'
            : '';

        $context = \App\Support\ProductNavigation::context();
        $entry = request()->input('entry');
        $message = 'Data barang berhasil diperbarui.' . $warning;

        if ($entry === 'detail') {
            return redirect()->route('produk.show', ['product' => $product] + $context)
                ->with('success', $message);
        }

        $filters = $context['origin'];
        if ($oldCode !== $updatedCode && isset($filters['search']) && mb_strtolower($filters['search']) === mb_strtolower($oldCode)) {
            unset($filters['search'], $filters['page']);
            $message .= ' Kata kunci kode lama dihapus dari filter agar barang tetap terlihat dengan kode barunya.';
        }

        return redirect()->route(\App\Support\ProductNavigation::ROUTES[$context['source']], $filters)
            ->with('success', $message);
    }

    public function toggleStatus(Product $product)
    {
        abort_unless(Auth::user()->isOwner(), 403);
        DB::transaction(function () use ($product) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            if (!$locked->aktif && (trim($locked->kode_produk) === '' || trim($locked->satuan) === '' || $locked->stok < 0 || Product::where('kode_produk', $locked->kode_produk)->whereKeyNot($locked->id)->exists())) {
                throw ValidationException::withMessages(['status' => 'Kode, satuan, atau stok barang tidak layak untuk diaktifkan.']);
            }
            $locked->update(['aktif' => !$locked->aktif]);
        });
        $product->refresh();
        $message = $product->aktif ? 'Barang berhasil diaktifkan kembali.' : 'Barang berhasil dinonaktifkan. Barang dapat ditemukan kembali pada daftar Barang Nonaktif.';

        return redirect()->route('produk.index', ['status' => $product->aktif ? 'active' : 'inactive'])->with('success', $message);
    }

    public function destroy(Product $product)
    {
        abort_unless(Auth::user()->isOwner(), 403);
        $hasHistory = $product->detailPenjualans()->exists()
            || $product->detailPenerimaanBarangs()->exists()
            || $product->stockMovements()->exists()
            || $product->priceHistories()->exists();

        if ($hasHistory) {
            $product->update(['aktif' => false]);

            return redirect()->route('produk.index')
                ->with('success', 'Barang yang memiliki histori telah dinonaktifkan, bukan dihapus.');
        }

        $product->delete();

        return redirect()->route('produk.index')->with('success', 'Barang berhasil dihapus.');
    }

    private function codeBase(string $code): string
    {
        $separator = strrpos($code, '-');
        $suffix = $separator === false ? '' : substr($code, $separator + 1);
        $base = $separator === false ? $code : substr($code, 0, $separator);
        $base = strtolower(preg_replace('/\s+/', '', $base));

        if (
            $separator !== false
            && preg_match('/^\d+(?:\.\d+)?$/', $suffix)
            && preg_match('/^[a-z0-9]+$/', $base)
        ) {
            return $base;
        }

        if (!preg_match('/^[a-z0-9]+$/', $base)) {
            $base = strtolower(preg_replace('/[^a-z0-9]/i', '', $code));
        }

        if ($base === '') {
            throw new \RuntimeException('Basis kode produk saat ini tidak dapat digunakan untuk membentuk kode baru.');
        }

        return $base;
    }

    private function codeFromBaseAndPrice(string $base, mixed $price): string
    {
        $cents = (int) round((float) $price * 100);
        $thousands = intdiv($cents, 100000);
        $fraction = $cents % 100000;
        $suffix = (string) $thousands;

        if ($fraction !== 0) {
            $suffix .= '.' . rtrim(str_pad((string) $fraction, 5, '0', STR_PAD_LEFT), '0');
        }

        return $base . '-' . $suffix;
    }

    private function normalizePrice(mixed $value): mixed
    {
        return \App\Support\Rupiah::normalize($value);
    }

    private function isProductCodeCollision(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $message = strtolower($exception->getPrevious()?->getMessage() ?? $exception->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            && str_contains($message, 'kode_produk');
    }
}