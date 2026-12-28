<?php

namespace App\Http\Controllers;

use App\Models\DetailPenerimaanBarang;
use App\Models\PenerimaanBarang;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenerimaanBarangController extends Controller
{
    public function index(Request $request)
    {
        $endDateRules = ['nullable', 'date'];
        if ($request->filled('start_date')) {
            $endDateRules[] = 'after_or_equal:start_date';
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => $endDateRules,
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $penerimaans = PenerimaanBarang::query()
            ->with('user')
            ->withCount('detailPenerimaanBarangs')
            ->withSum('detailPenerimaanBarangs', 'qty')
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($receiptQuery) use ($search) {
                    $receiptQuery->where('nomor_penerimaan', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('detailPenerimaanBarangs.product', function ($productQuery) use ($search) {
                            $productQuery->where('nama_produk', 'like', "%{$search}%")
                                ->orWhere('kode_produk', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters['start_date'] ?? null, fn ($query, $date) => $query->whereDate('tanggal', '>=', $date))
            ->when($filters['end_date'] ?? null, fn ($query, $date) => $query->whereDate('tanggal', '<=', $date))
            ->when($filters['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $users = User::query()
            ->whereIn('role', ['owner', 'co_owner'])
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('penerimaan.index', compact('penerimaans', 'users', 'filters'));
    }

    public function create()
    {
        $products = Product::query()
            ->with('category:id,nama_kategori')
            ->where('aktif', true)
            ->orderBy('nama_produk')
            ->get(['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'harga_beli', 'stok']);

        return view('penerimaan.create', [
            'products' => $products,
            'generatedNumber' => $this->generateNextReceiptNumber(),
            'editing' => false,
            'oldItems' => old('items', [['product_id' => '', 'qty' => 1]]),
        ]);
    }

    public function edit(Request $request, PenerimaanBarang $penerimaanBarang)
    {
        $navigation = $this->receiptNavigation($request);
        $penerimaanBarang->load('detailPenerimaanBarangs.product.category');
        $receiptProductIds = $penerimaanBarang->detailPenerimaanBarangs->pluck('product_id');
        $products = Product::query()
            ->with('category:id,nama_kategori')
            ->where(function ($query) use ($receiptProductIds) {
                $query->where('aktif', true)->orWhereIn('id', $receiptProductIds);
            })
            ->orderBy('nama_produk')
            ->get(['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'harga_beli', 'stok', 'aktif']);

        $oldItems = old('items', $penerimaanBarang->detailPenerimaanBarangs->map(fn (DetailPenerimaanBarang $detail) => [
            'product_id' => $detail->product_id,
            'qty' => $detail->qty,
            'harga_beli' => '0',
            'original_product_id' => $detail->product_id,
            'original_qty' => $detail->qty,
            'original_buy_price' => $detail->harga_beli,
        ])->all());

        return view('penerimaan.create', [
            'products' => $products,
            'generatedNumber' => $penerimaanBarang->nomor_penerimaan,
            'editing' => true,
            'penerimaan' => $penerimaanBarang,
            'oldItems' => $oldItems,
            'navigation' => $navigation,
        ]);
    }

    public function store(Request $request)
    {
        $items = $request->input('items', []);
        foreach ($items as $index => $item) {
            if (isset($item['harga_beli'])) {
                $items[$index]['harga_beli'] = $this->normalizePrice($item['harga_beli']);
            }
        }
        $request->merge(['items' => $items]);

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.harga_beli' => ['nullable', 'numeric', 'min:0'],
        ]);

        for ($attempt = 1; ; $attempt++) {
            try {
                [$receiptId, $nomorPenerimaan] = DB::transaction(function () use ($validated) {
                    $items = collect($validated['items']);
                    $productIds = $items->pluck('product_id')
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->sort()
                        ->values();

                    $products = Product::query()
                        ->whereIn('id', $productIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    if ($products->count() !== $productIds->count()
                        || $products->contains(fn (Product $product) => !$product->aktif)) {
                        throw ValidationException::withMessages([
                            'items' => 'Salah satu barang tidak lagi aktif atau tersedia.',
                        ]);
                    }

                    $nomorPenerimaan = $this->generateNextReceiptNumber();
                    $penerimaan = PenerimaanBarang::create([
                        'nomor_penerimaan' => $nomorPenerimaan,
                        'user_id' => Auth::id(),
                        'tanggal' => $validated['tanggal'],
                        'keterangan' => $validated['keterangan'] ?? null,
                    ]);

                    foreach ($items as $loopIndex => $item) {
                        $product = $products->get((int) $item['product_id']);
                        $qty = (int) $item['qty'];
                        $stockBefore = (int) $product->stok;
                        $oldBuyPrice = (float) $product->harga_beli;
                        $inputBuyPrice = (float) ($item['harga_beli'] ?? 0);
                        $effectiveBuyPrice = $inputBuyPrice > 0 ? $inputBuyPrice : $oldBuyPrice;

                        if ($effectiveBuyPrice <= 0) {
                            throw ValidationException::withMessages([
                                "items.{$loopIndex}.harga_beli" => 'Harga beli barang belum tersedia. Masukkan harga beli yang valid sebelum menyimpan penerimaan.',
                            ]);
                        }

                        DetailPenerimaanBarang::create([
                            'penerimaan_barang_id' => $penerimaan->id,
                            'product_id' => $product->id,
                            'qty' => $qty,
                            'harga_beli' => $effectiveBuyPrice,
                            'stok_sebelum' => $stockBefore,
                            'stok_sesudah' => $stockBefore + $qty,
                        ]);

                        $product->stok += $qty;
                        $product->harga_beli = $effectiveBuyPrice;
                        $product->save();

                        if ($oldBuyPrice !== $effectiveBuyPrice) {
                            ProductPriceHistory::create([
                                'product_id' => $product->id,
                                'jenis_harga' => 'beli',
                                'harga_lama' => $oldBuyPrice,
                                'harga_baru' => $effectiveBuyPrice,
                                'reference_type' => PenerimaanBarang::class,
                                'reference_id' => $penerimaan->id,
                                'user_id' => Auth::id(),
                                'keterangan' => 'Perubahan harga beli dari Penerimaan Barang ' . $nomorPenerimaan,
                            ]);
                        }

                        StockMovement::create([
                            'product_id' => $product->id,
                            'jenis' => 'masuk',
                            'qty' => $qty,
                            'keterangan' => 'Penerimaan Barang ' . $nomorPenerimaan,
                            'stock_before' => $stockBefore, 'stock_after' => $product->stok,
                            'user_id' => Auth::id(), 'reference_number' => $nomorPenerimaan,
                        ]);
                    }

                    return [$penerimaan->id, $nomorPenerimaan];
                });

                break;
            } catch (QueryException $exception) {
                if ($attempt >= 5 || !$this->isReceiptNumberCollision($exception)) {
                    throw $exception;
                }
            }
        }

        return redirect()
            ->route('penerimaan.show', $receiptId)
            ->with('success', "Penerimaan {$nomorPenerimaan} berhasil. Stok " . count($validated['items']) . ' barang telah diperbarui.');
    }

    public function update(Request $request, PenerimaanBarang $penerimaanBarang)
    {
        abort_unless(Auth::user()->isOwner(), 403);
        $navigation = $this->receiptNavigation($request);

        $items = $request->input('items', []);
        foreach ($items as $index => $item) {
            if (isset($item['harga_beli'])) {
                $items[$index]['harga_beli'] = $this->normalizePrice($item['harga_beli']);
            }
        }
        $request->merge(['items' => $items]);

        $validated = $request->validate([
            'edit_version' => ['required', 'integer', 'min:0'],
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.harga_beli' => ['nullable', 'numeric', 'min:0'],
        ]);

        $result = DB::transaction(function () use ($validated, $penerimaanBarang): array {
            $receipt = PenerimaanBarang::query()
                ->whereKey($penerimaanBarang->id)
                ->where('edit_version', $validated['edit_version'])
                ->lockForUpdate()
                ->first();

            if (!$receipt) {
                throw ValidationException::withMessages([
                    'edit_version' => 'Penerimaan ini telah diperbarui oleh proses lain. Muat ulang halaman sebelum mengedit kembali.',
                ]);
            }

            $receipt->load('detailPenerimaanBarangs.product');
            $oldDetails = $receipt->detailPenerimaanBarangs->keyBy('product_id');
            $before = $this->receiptSnapshot($receipt, $receipt->detailPenerimaanBarangs);
            $submitted = collect($validated['items'])->keyBy(fn ($item) => (int) $item['product_id']);
            $productIds = $oldDetails->keys()
                ->merge($submitted->keys())
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values();
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages(['items' => 'Salah satu barang tidak lagi tersedia.']);
            }

            $newLines = [];
            foreach ($submitted as $productId => $item) {
                $product = $products->get((int) $productId);
                $oldDetail = $oldDetails->get((int) $productId);
                $enteredPrice = (float) ($item['harga_beli'] ?? 0);
                $effectivePrice = $enteredPrice > 0
                    ? $enteredPrice
                    : ($oldDetail ? (float) $oldDetail->harga_beli : (float) $product->harga_beli);

                if (!$product->aktif && (!$oldDetail
                    || (int) $item['qty'] !== (int) $oldDetail->qty
                    || $effectivePrice !== (float) $oldDetail->harga_beli)) {
                    throw ValidationException::withMessages([
                        'items' => "{$product->nama_produk} sudah nonaktif dan hanya dapat dipertahankan tanpa perubahan.",
                    ]);
                }

                if ($effectivePrice <= 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Harga beli barang belum tersedia. Masukkan harga beli yang valid sebelum menyimpan penerimaan.',
                    ]);
                }

                $newLines[(int) $productId] = [
                    'product' => $product,
                    'qty' => (int) $item['qty'],
                    'harga_beli' => $effectivePrice,
                    'old_detail' => $oldDetail,
                ];
            }

            foreach ($oldDetails as $productId => $oldDetail) {
                $product = $products->get((int) $productId);
                $newLine = $newLines[(int) $productId] ?? null;
                if (!$product->aktif && (!$newLine
                    || $newLine['qty'] !== (int) $oldDetail->qty
                    || $newLine['harga_beli'] !== (float) $oldDetail->harga_beli)) {
                    throw ValidationException::withMessages([
                        'items' => "{$product->nama_produk} sudah nonaktif dan tidak dapat dihapus atau diubah dari penerimaan.",
                    ]);
                }
            }

            $after = [
                'tanggal' => $validated['tanggal'],
                'keterangan' => $validated['keterangan'] ?? null,
                'items' => collect($newLines)->map(fn (array $line, int $productId) => [
                    'product_id' => $productId,
                    'kode_produk' => $line['product']->kode_produk,
                    'nama_produk' => $line['product']->nama_produk,
                    'satuan' => $line['product']->satuan,
                    'qty' => $line['qty'],
                    'harga_beli' => $line['harga_beli'],
                ])->sortBy('product_id')->values()->all(),
            ];

            if ($before === $after) {
                return ['changed' => false, 'price_warnings' => []];
            }

            $qtyByProduct = [];
            foreach ($productIds as $productId) {
                $oldQty = (int) ($oldDetails->get($productId)?->qty ?? 0);
                $newQty = (int) ($newLines[$productId]['qty'] ?? 0);
                $qtyByProduct[$productId] = $newQty - $oldQty;
            }

            $stockBeforeByProduct = [];
            foreach ($qtyByProduct as $productId => $delta) {
                if ($delta === 0) {
                    $stockBeforeByProduct[$productId] = (int) $products->get($productId)->stok;
                    continue;
                }

                $stockQuery = DB::table('products')
                    ->where('id', $productId)
                    ->where('aktif', true);
                if ($delta < 0) {
                    $stockQuery->where('stok', '>=', abs($delta));
                }
                $updatedCount = $stockQuery->update([
                    'stok' => DB::raw('stok + (' . $delta . ')'),
                    'updated_at' => now(),
                ]);

                if ($updatedCount !== 1) {
                    if ($delta < 0) {
                        throw ValidationException::withMessages([
                            'items' => 'Qty penerimaan tidak dapat dikurangi karena stok barang yang tersedia tidak mencukupi.',
                        ]);
                    }
                    throw ValidationException::withMessages([
                        'items' => 'Stok barang berubah atau barang telah dinonaktifkan. Muat ulang halaman dan coba kembali.',
                    ]);
                }

                $stockAfter = (int) DB::table('products')->where('id', $productId)->value('stok');
                $stockBeforeByProduct[$productId] = $stockAfter - $delta;
                StockMovement::create([
                    'product_id' => $productId,
                    'jenis' => $delta > 0 ? 'masuk' : 'keluar',
                    'qty' => abs($delta),
                    'keterangan' => 'Edit Penerimaan Barang ' . $receipt->nomor_penerimaan . ' (selisih)',
                    'stock_before' => $stockBeforeByProduct[$productId],
                    'stock_after' => $stockAfter,
                    'user_id' => Auth::id(),
                    'reference_number' => $receipt->nomor_penerimaan,
                ]);
            }

            $priceWarnings = [];
            foreach ($newLines as $productId => $line) {
                $oldDetail = $line['old_detail'];
                $snapshotPrice = $oldDetail ? (float) $oldDetail->harga_beli : (float) $line['product']->harga_beli;
                if ($snapshotPrice !== $line['harga_beli']) {
                    $latestPrice = ProductPriceHistory::query()
                        ->where('product_id', $productId)
                        ->where('jenis_harga', 'beli')
                        ->latest('id')
                        ->first();

                    $currentMasterPrice = (float) $line['product']->harga_beli;
                    $isLatestReceiptPrice = $latestPrice
                        && $latestPrice->reference_type === PenerimaanBarang::class
                        && (int) $latestPrice->reference_id === (int) $receipt->id
                        && (float) $latestPrice->harga_baru === $currentMasterPrice;

                    if ($isLatestReceiptPrice && $currentMasterPrice !== $line['harga_beli']) {
                        $line['product']->update(['harga_beli' => $line['harga_beli']]);
                        ProductPriceHistory::create([
                            'product_id' => $productId,
                            'jenis_harga' => 'beli',
                            'harga_lama' => $currentMasterPrice,
                            'harga_baru' => $line['harga_beli'],
                            'reference_type' => PenerimaanBarang::class,
                            'reference_id' => $receipt->id,
                            'user_id' => Auth::id(),
                            'keterangan' => 'Edit Penerimaan Barang ' . $receipt->nomor_penerimaan,
                        ]);
                    } else {
                        $priceWarnings[] = "{$line['product']->nama_produk}: harga modal master dipertahankan karena sumber harga terbaru bukan penerimaan ini.";
                    }
                }
            }

            foreach ($newLines as $productId => $line) {
                $oldDetail = $line['old_detail'];
                if ($oldDetail) {
                    $detailChanges = [
                        'qty' => $line['qty'],
                        'harga_beli' => $line['harga_beli'],
                    ];
                    if ($oldDetail->stok_sebelum !== null) {
                        $detailChanges['stok_sesudah'] = (int) $oldDetail->stok_sebelum + $line['qty'];
                    }
                    $oldDetail->update($detailChanges);
                } else {
                    $stockBefore = $stockBeforeByProduct[$productId];
                    DetailPenerimaanBarang::create([
                        'penerimaan_barang_id' => $receipt->id,
                        'product_id' => $productId,
                        'qty' => $line['qty'],
                        'harga_beli' => $line['harga_beli'],
                        'stok_sebelum' => $stockBefore,
                        'stok_sesudah' => $stockBefore + $line['qty'],
                    ]);
                }
            }

            $receipt->detailPenerimaanBarangs()
                ->whereNotIn('product_id', array_keys($newLines))
                ->delete();
            $receipt->update([
                'tanggal' => $validated['tanggal'],
                'keterangan' => $validated['keterangan'] ?? null,
                'edit_version' => $receipt->edit_version + 1,
            ]);
            $receipt->histories()->create([
                'user_id' => Auth::id(),
                'data_sebelum' => $before,
                'data_sesudah' => $after,
            ]);

            return ['changed' => true, 'price_warnings' => $priceWarnings];
        }, 5);

        $message = $result['changed']
            ? 'Penerimaan berhasil diperbarui. Stok disesuaikan berdasarkan selisih Qty.'
            : 'Tidak ada perubahan pada penerimaan.';
        if ($result['price_warnings']) {
            $message .= ' Harga modal master tertentu dipertahankan karena perubahan harga yang lebih baru atau sumber harga tidak dapat dibuktikan.';
        }

        return redirect($this->receiptEditReturnUrl($penerimaanBarang, $navigation))
            ->with('success', $message);
    }

    public function show(Request $request, PenerimaanBarang $penerimaanBarang)
    {
        $navigation = $this->receiptNavigation($request);
        $isOwner = Auth::user()->isOwner();
        $detailColumns = ['id', 'penerimaan_barang_id', 'product_id', 'qty', 'stok_sebelum', 'stok_sesudah'];
        if ($isOwner) {
            $detailColumns[] = 'harga_beli';
        }

        $penerimaanBarang->load([
            'user',
            'detailPenerimaanBarangs' => fn ($query) => $query
                ->select($detailColumns)
                ->with('product:id,kode_produk,nama_produk,satuan'),
            'histories.user',
        ]);

        if (!$isOwner) {
            foreach ($penerimaanBarang->histories as $history) {
                foreach (['data_sebelum', 'data_sesudah'] as $snapshotKey) {
                    $snapshot = $history->{$snapshotKey};
                    if (!is_array($snapshot)) {
                        continue;
                    }

                    $snapshot['items'] = array_map(function (array $item): array {
                        unset($item['harga_beli']);

                        return $item;
                    }, $snapshot['items'] ?? []);
                    $history->setAttribute($snapshotKey, $snapshot);
                }
            }
        }

        return view('penerimaan.show', ['penerimaan' => $penerimaanBarang, 'navigation' => $navigation, 'isOwner' => $isOwner]);
    }

    private function receiptNavigation(Request $request): array
    {
        $entry = $request->input('entry');
        $entry = in_array($entry, ['list', 'detail'], true)
            ? $entry
            : ($request->routeIs('penerimaan.edit', 'penerimaan.update') ? 'detail' : 'list');
        $origin = $request->input('origin', []);
        if (!is_array($origin)) {
            $origin = [];
        }

        $allowedFilters = ['search', 'start_date', 'end_date', 'user_id', 'page'];
        $origin = array_filter(
            array_intersect_key($origin, array_flip($allowedFilters)),
            fn ($value) => is_scalar($value)
        );

        return ['entry' => $entry, 'origin' => $origin];
    }

    private function receiptEditReturnUrl(PenerimaanBarang $receipt, array $navigation): string
    {
        if ($navigation['entry'] === 'detail') {
            return route('penerimaan.show', [
                'penerimaanBarang' => $receipt,
                'origin' => $navigation['origin'],
            ]);
        }

        return route('penerimaan.index', $navigation['origin']);
    }

    private function receiptSnapshot(PenerimaanBarang $receipt, $details): array
    {
        return [
            'tanggal' => $receipt->tanggal?->format('Y-m-d'),
            'keterangan' => $receipt->keterangan,
            'items' => $details->map(fn (DetailPenerimaanBarang $detail) => [
                'product_id' => (int) $detail->product_id,
                'kode_produk' => $detail->product?->kode_produk,
                'nama_produk' => $detail->product?->nama_produk,
                'satuan' => $detail->product?->satuan,
                'qty' => (int) $detail->qty,
                'harga_beli' => (float) $detail->harga_beli,
            ])->sortBy('product_id')->values()->all(),
        ];
    }

    private function generateNextReceiptNumber(): string
    {
        $largestNumber = PenerimaanBarang::query()
            ->pluck('nomor_penerimaan')
            ->reduce(function (int $largest, string $number): int {
                if (preg_match('/^TRM(\d{6})$/', $number, $matches)) {
                    return max($largest, (int) $matches[1]);
                }

                return $largest;
            }, 0);

        $sequence = $largestNumber + 1;
        if ($sequence > 999999) {
            throw new \RuntimeException('Nomor penerimaan telah mencapai batas sequence enam digit.');
        }

        do {
            $number = 'TRM' . str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
            $sequence++;
        } while (PenerimaanBarang::where('nomor_penerimaan', $number)->exists());

        return $number;
    }

    private function isReceiptNumberCollision(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $message = strtolower(
            $exception->getPrevious()?->getMessage() ?? $exception->getMessage()
        );

        return in_array($sqlState, ['23000', '23505'], true)
            && str_contains($message, 'nomor_penerimaan');
    }

    private function normalizePrice(mixed $value): mixed
    {
        return \App\Support\Rupiah::normalize($value);
    }
}
