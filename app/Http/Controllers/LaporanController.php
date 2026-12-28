<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DetailPenerimaanBarang;
use App\Models\PenerimaanBarang;
use App\Models\Penjualan;
use App\Models\Product;
use App\Models\StockMovement;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LaporanController extends Controller
{
    public function index()
    {
        return view('laporan.index');
    }

    public function produk()
    {
        $isOwner = Auth::user()->isOwner();
        $products = $this->productReportQuery($isOwner)->latest()->get();

        return view('laporan.produk', compact('products', 'isOwner'));
    }

    public function penjualan(Request $request)
    {
        $period = $this->resolvePeriod($request);
        $query = $this->saleQuery($period['start'], $period['end']);

        $penjualans = (clone $query)
            ->with(['user', 'detailPenjualans'])
            ->withCount('detailPenjualans')
            ->withSum('detailPenjualans', 'qty')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $summary = $this->saleSummary($period['start'], $period['end']);

        return view('laporan.penjualan', [
            'penjualans' => $penjualans,
            'summary' => $summary,
            'period' => $period,
        ]);
    }

    public function stok(Request $request)
    {
        $filters = $this->validateStockFilters($request);
        $period = $this->resolvePeriod($request);
        $isOwner = Auth::user()->isOwner();
        $productsQuery = $this->stockQuery($filters);

        $products = $this->stockReportProductsQuery($filters, $period, $isOwner)
            ->when(($filters['status'] ?? 'all') === 'critical', fn($q) => $q->orderBy('stok', 'asc'))
            ->orderBy('nama_produk')
            ->paginate(25)
            ->withQueryString();

        $summary = $this->stockSummary($productsQuery, $period, $isOwner);

        $categories = Category::orderBy('nama_kategori')->get();

        return view('laporan.stok', compact('products', 'summary', 'filters', 'categories', 'period', 'isOwner'));
    }

    public function stokKritis(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'type' => ['nullable', Rule::in(['all', 'out', 'low'])],
        ]);

        $period = $this->resolvePeriod($request);
        $isOwner = Auth::user()->isOwner();
        $baseQuery = $this->criticalStockQuery($filters);

        $productsQuery = (clone $baseQuery)
            ->when(($filters['type'] ?? 'all') === 'out', fn (Builder $query) => $query->stockOut())
            ->when(($filters['type'] ?? 'all') === 'low', function (Builder $query) {
                $query->stockLow();
            });

        $products = $this->criticalReportProductsQuery($productsQuery, $period, $isOwner)
            ->orderBy('stok', 'asc')
            ->orderBy('nama_produk')
            ->paginate(25)
            ->withQueryString();

        $summary = [
            'critical' => (clone $baseQuery)->count(),
            'out' => (clone $baseQuery)->stockOut()->count(),
            'low' => (clone $baseQuery)->stockLow()->count(),
            'periodIn' => $this->movementTotal($productsQuery, $period, 'masuk'),
            'periodOut' => $this->movementTotal($productsQuery, $period, 'keluar'),
        ];
        if ($isOwner) {
            $summary['restockEstimate'] = (float) (clone $productsQuery)
                ->selectRaw('COALESCE(SUM((CASE WHEN (stok_minimum - stok) > 1 THEN (stok_minimum - stok) ELSE 1 END) * harga_beli), 0) as restock_cost')
                ->value('restock_cost');
        }

        $categories = Category::orderBy('nama_kategori')->get();

        return view('laporan.stok-kritis', compact('products', 'summary', 'filters', 'categories', 'period', 'isOwner'));
    }

    public function produkPdf()
    {
        $isOwner = Auth::user()->isOwner();
        $products = $this->productReportQuery($isOwner)->latest()->get();
        $pdf = Pdf::loadView('laporan.pdf.produk', compact('products', 'isOwner'))
            ->setPaper('a4', 'portrait');

        return $pdf->download('laporan-produk.pdf');
    }

    public function penjualanPdf(Request $request)
    {
        $period = $this->resolvePeriod($request);
        $penjualans = $this->saleQuery($period['start'], $period['end'])
            ->with(['user', 'detailPenjualans.product:id,kode_produk,nama_produk,satuan'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();
        $summary = $this->saleSummary($period['start'], $period['end']);

        return Pdf::loadView('laporan.pdf.penjualan', compact('penjualans', 'summary', 'period'))
            ->setPaper('a4', 'portrait')
            ->download('laporan-penjualan.pdf');
    }

    public function barangMasuk(Request $request)
    {
        $period = $this->resolvePeriod($request);
        $isOwner = Auth::user()->isOwner();
        $details = $this->receiptDetailQuery($period['start'], $period['end'], $isOwner)
            ->with(['penerimaanBarang.user', 'product:id,kode_produk,nama_produk,satuan'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();
        $summary = $this->receiptSummary($period['start'], $period['end'], $isOwner);

        return view('laporan.barang-masuk', compact('details', 'summary', 'period', 'isOwner'));
    }

    public function barangMasukPdf(Request $request)
    {
        $period = $this->resolvePeriod($request);
        $isOwner = Auth::user()->isOwner();
        $details = $this->receiptDetailQuery($period['start'], $period['end'], $isOwner)
            ->with(['penerimaanBarang.user', 'product:id,kode_produk,nama_produk,satuan'])
            ->orderByDesc('id')
            ->get();
        $summary = $this->receiptSummary($period['start'], $period['end'], $isOwner);

        return Pdf::loadView('laporan.pdf.barang-masuk', compact('details', 'summary', 'period', 'isOwner'))
            ->setPaper('a4', 'landscape')
            ->download('laporan-barang-masuk.pdf');
    }

    public function stokPdf(Request $request)
    {
        $filters = $this->validateStockFilters($request);
        $period = $this->resolvePeriod($request);
        $isOwner = Auth::user()->isOwner();
        $productsQuery = $this->stockQuery($filters);
        $products = $this->stockReportProductsQuery($filters, $period, $isOwner)
            ->when(($filters['status'] ?? 'all') === 'critical', fn($q) => $q->orderBy('stok', 'asc'))
            ->orderBy('nama_produk')
            ->get();

        $summary = $this->stockSummary($productsQuery, $period, $isOwner);

        return Pdf::loadView('laporan.pdf.stok', compact('products', 'summary', 'filters', 'period', 'isOwner'))
            ->setPaper('a4', 'portrait')
            ->download('laporan-stok.pdf');
    }

    public function stokKritisPdf(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'type' => ['nullable', Rule::in(['all', 'out', 'low'])],
        ]);

        $period = $this->resolvePeriod($request);
        $isOwner = Auth::user()->isOwner();
        $baseQuery = $this->criticalStockQuery($filters);
        $productsQuery = (clone $baseQuery)
            ->when(($filters['type'] ?? 'all') === 'out', fn (Builder $query) => $query->stockOut())
            ->when(($filters['type'] ?? 'all') === 'low', fn (Builder $query) => $query->stockLow());
        $products = $this->criticalReportProductsQuery($productsQuery, $period, $isOwner)
            ->orderBy('stok', 'asc')
            ->orderBy('nama_produk')
            ->get();

        $summary = [
            'critical' => (clone $baseQuery)->count(),
            'out' => (clone $baseQuery)->stockOut()->count(),
            'low' => (clone $baseQuery)->stockLow()->count(),
            'periodIn' => $this->movementTotal($productsQuery, $period, 'masuk'),
            'periodOut' => $this->movementTotal($productsQuery, $period, 'keluar'),
        ];
        if ($isOwner) {
            $summary['restockEstimate'] = (float) (clone $productsQuery)
                ->selectRaw('COALESCE(SUM((CASE WHEN (stok_minimum - stok) > 1 THEN (stok_minimum - stok) ELSE 1 END) * harga_beli), 0) as restock_cost')
                ->value('restock_cost');
        }

        return Pdf::loadView('laporan.pdf.stok-kritis', compact('products', 'summary', 'filters', 'period', 'isOwner'))
            ->setPaper('a4', 'portrait')
            ->download('laporan-stok-kritis.pdf');
    }

    private function resolvePeriod(Request $request): array
    {
        return \App\Support\BusinessTime::period($request);
    }

    private function saleQuery(Carbon $start, Carbon $end): Builder
    {
        return Penjualan::query()
            ->whereDate('tanggal', '>=', $start->toDateString())->whereDate('tanggal', '<=', $end->toDateString());
    }

    private function saleSummary(Carbon $start, Carbon $end): array
    {
        $query = $this->saleQuery($start, $end);
        $dateRange = [$start->toDateString(), $end->toDateString()];
        $netTotal = DB::table('penjualans as p')
            ->whereDate('p.tanggal', '>=', $dateRange[0])->whereDate('p.tanggal', '<=', $dateRange[1])
            ->selectRaw('COALESCE(SUM(p.total), 0) as net_total')
            ->value('net_total');
        $netQuantity = DB::table('detail_penjualans as d')
            ->join('penjualans as p', 'd.penjualan_id', '=', 'p.id')
            ->whereDate('p.tanggal', '>=', $dateRange[0])->whereDate('p.tanggal', '<=', $dateRange[1])
            ->selectRaw('COALESCE(SUM(d.qty), 0) as net_quantity')
            ->value('net_quantity');

        return [
            'total' => (float) $netTotal,
            'discount' => (float) (clone $query)->sum('diskon_nominal'),
            'transactions' => (clone $query)->count(),
            'qty' => (int) $netQuantity,
        ];
    }

    private function receiptDetailQuery(Carbon $start, Carbon $end, bool $isOwner): Builder
    {
        $query = DetailPenerimaanBarang::query();
        if (!$isOwner) {
            $query->select(['id', 'penerimaan_barang_id', 'product_id', 'qty']);
        }

        return $query
            ->whereHas('penerimaanBarang', fn (Builder $query) => $query
                ->whereDate('tanggal', '>=', $start->toDateString())->whereDate('tanggal', '<=', $end->toDateString()));
    }

    private function receiptSummary(Carbon $start, Carbon $end, bool $isOwner): array
    {
        $query = DB::table('detail_penerimaan_barangs')
            ->join('penerimaan_barangs', 'detail_penerimaan_barangs.penerimaan_barang_id', '=', 'penerimaan_barangs.id')
            ->whereDate('penerimaan_barangs.tanggal', '>=', $start->toDateString())->whereDate('penerimaan_barangs.tanggal', '<=', $end->toDateString());

        $summary = [
            'receipts' => (clone $query)->distinct('penerimaan_barangs.id')->count('penerimaan_barangs.id'),
            'qty' => (int) (clone $query)->sum('detail_penerimaan_barangs.qty'),
        ];
        if ($isOwner) {
            $summary += [
            'value' => (float) (clone $query)
                ->whereNotNull('detail_penerimaan_barangs.harga_beli')
                ->selectRaw('COALESCE(SUM(detail_penerimaan_barangs.qty * detail_penerimaan_barangs.harga_beli), 0) as total_value')
                ->first()
                ->total_value,
            'unknown_value_rows' => (int) (clone $query)
                ->whereNull('detail_penerimaan_barangs.harga_beli')
                ->count(),
            'known_value_rows' => (int) (clone $query)
                ->whereNotNull('detail_penerimaan_barangs.harga_beli')
                ->count(),
            ];
        }

        return $summary;
    }

    private function validateStockFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'status' => ['nullable', Rule::in(['all', 'safe', 'low', 'out', 'critical'])],
        ]);
    }

    private function stockQuery(array $filters): Builder
    {
        return Product::query()
            ->where('aktif', true)
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->searchCatalog($search))
            ->when($filters['category_id'] ?? null, function (Builder $query, $categoryId) {
                $query->where('category_id', $categoryId);
            })
            ->when(($filters['status'] ?? 'all') !== 'all', function (Builder $query) use ($filters) {
                match ($filters['status']) {
                    'out' => $query->stockOut(),
                    'low' => $query->stockLow(),
                    'critical' => $query->stockCritical(),
                    'safe' => $query->stockSafe(),
                };
            });
    }

    private function productReportQuery(bool $isOwner): Builder
    {
        $columns = ['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'stok', 'stok_minimum', 'harga_jual', 'aktif'];
        if ($isOwner) {
            $columns[] = 'harga_beli';
        }

        return Product::query()->select($columns);
    }

    private function criticalStockQuery(array $filters): Builder
    {
        return Product::query()
            ->where('aktif', true)
            ->stockCritical()
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->searchCatalog($search))
            ->when($filters['category_id'] ?? null, fn (Builder $query, $categoryId) => $query->where('category_id', $categoryId));
    }

    private function stockReportProductsQuery(array $filters, array $period, bool $isOwner): Builder
    {
        $columns = ['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'stok', 'stok_minimum', 'harga_jual', 'aktif'];
        if ($isOwner) {
            $columns[] = 'harga_beli';
        }
        $withinPeriod = fn (Builder $query) => $query
            ->where('created_at', '>=', $period['utc_start'])
            ->where('created_at', '<', $period['utc_end']);

        return $this->stockQuery($filters)
            ->select($columns)
            ->with('category:id,nama_kategori')
            ->withSum(['stockMovements as period_in' => fn (Builder $query) => $withinPeriod($query->where('jenis', 'masuk'))], 'qty')
            ->withSum(['stockMovements as period_out' => fn (Builder $query) => $withinPeriod($query->where('jenis', 'keluar'))], 'qty');
    }

    private function criticalReportProductsQuery(Builder $query, array $period, bool $isOwner): Builder
    {
        $columns = ['id', 'category_id', 'kode_produk', 'nama_produk', 'merk', 'satuan', 'stok', 'stok_minimum', 'harga_jual', 'aktif'];
        if ($isOwner) {
            $columns[] = 'harga_beli';
        }
        $withinPeriod = fn (Builder $movementQuery) => $movementQuery
            ->where('created_at', '>=', $period['utc_start'])
            ->where('created_at', '<', $period['utc_end']);

        return $query
            ->select($columns)
            ->with('category:id,nama_kategori')
            ->withSum(['stockMovements as period_in' => fn (Builder $movementQuery) => $withinPeriod($movementQuery->where('jenis', 'masuk'))], 'qty')
            ->withSum(['stockMovements as period_out' => fn (Builder $movementQuery) => $withinPeriod($movementQuery->where('jenis', 'keluar'))], 'qty');
    }

    private function stockSummary(Builder $productsQuery, array $period, bool $isOwner): array
    {
        $summary = [
            'products' => (clone $productsQuery)->count(),
            'critical' => (clone $productsQuery)->stockCritical()->count(),
            'periodIn' => $this->movementTotal($productsQuery, $period, 'masuk'),
            'periodOut' => $this->movementTotal($productsQuery, $period, 'keluar'),
        ];
        if ($isOwner) {
            $summary['inventoryValue'] = (float) (clone $productsQuery)
                ->selectRaw('COALESCE(SUM(stok * harga_beli), 0) as inventory_value')
                ->value('inventory_value');
        }

        return $summary;
    }

    private function movementTotal(Builder $productsQuery, array $period, string $type): int
    {
        return (int) StockMovement::query()
            ->where('jenis', $type)
            ->where('created_at', '>=', $period['utc_start'])
            ->where('created_at', '<', $period['utc_end'])
            ->whereIn('product_id', (clone $productsQuery)->select('products.id'))
            ->sum('qty');
    }
}
