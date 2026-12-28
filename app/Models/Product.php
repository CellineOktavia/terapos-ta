<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;

class Product extends Model
{
    use HasFactory;

    protected $attributes = [
        'aktif' => true,
    ];

    protected $fillable = [
        'kode_produk',
        'category_id',
        'nama_produk',
        'merk',
        'satuan',
        'stok',
        'stok_minimum',
        'harga_beli',
        'harga_jual',
        'deskripsi',
        'aktif',
    ];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function scopeSearchCatalog(Builder $query, string $search): Builder
    {
        $term = '%' . mb_strtolower(trim($search)) . '%';

        return $query->where(function (Builder $productQuery) use ($term): void {
            $productQuery->whereRaw('LOWER(kode_produk) LIKE ?', [$term])
                ->orWhereRaw('LOWER(nama_produk) LIKE ?', [$term])
                ->orWhereRaw("LOWER(COALESCE(merk, '')) LIKE ?", [$term])
                ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery
                    ->whereRaw('LOWER(nama_kategori) LIKE ?', [$term]));
        });
    }

    public function scopeStockCritical(Builder $query): Builder
    {
        return $query->whereColumn('stok', '<=', 'stok_minimum');
    }

    public function scopeStockOut(Builder $query): Builder
    {
        return $query->where('stok', 0);
    }

    public function scopeStockLow(Builder $query): Builder
    {
        return $query->where('stok', '>', 0)->stockCritical();
    }

    public function scopeStockSafe(Builder $query): Builder
    {
        return $query->whereColumn('stok', '>', 'stok_minimum');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(
            StockMovement::class
        );
    }

    public function detailPenjualans()
    {
        return $this->hasMany(
            DetailPenjualan::class
        );
    }

    public function detailPenerimaanBarangs()
    {
        return $this->hasMany(DetailPenerimaanBarang::class);
    }

    public function priceHistories()
    {
        return $this->hasMany(ProductPriceHistory::class);
    }
}
