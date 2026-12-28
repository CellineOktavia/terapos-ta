<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['semua', 'aman', 'menipis', 'habis'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $products = Product::query()
            ->where('aktif', true)
            ->with('category')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->searchCatalog($search))
            ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
            ->when(($filters['status'] ?? 'semua') !== 'semua', function ($query) use ($filters): void {
                match ($filters['status']) {
                    'habis' => $query->stockOut(),
                    'menipis' => $query->stockLow(),
                    'aman' => $query->stockSafe(),
                    default => null,
                };
            })
            ->orderBy('nama_produk')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::query()->orderBy('nama_kategori')->get(['id', 'nama_kategori']);

        return view('stok.index', compact('products', 'categories', 'filters'));
    }

    public function critical(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'condition' => ['nullable', Rule::in(['semua', 'habis', 'menipis'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $products = Product::query()
            ->where('aktif', true)
            ->stockCritical()
            ->with('category')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->searchCatalog($search))
            ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
            ->when(($filters['condition'] ?? 'semua') === 'habis', fn ($query) => $query->stockOut())
            ->when(($filters['condition'] ?? 'semua') === 'menipis', fn ($query) => $query->stockLow())
            ->orderByRaw('CASE WHEN stok = 0 THEN 0 ELSE 1 END')
            ->orderBy('stok')
            ->orderBy('nama_produk')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::query()->orderBy('nama_kategori')->get(['id', 'nama_kategori']);

        return view('stok.kritis', compact('products', 'categories', 'filters'));
    }
}
