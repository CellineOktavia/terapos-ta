<?php

namespace App\Support;

class ProductNavigation
{
    public const ROUTES = [
        'products' => 'produk.index',
        'stock' => 'stok.index',
        'critical-stock' => 'stok.kritis',
        'stock-history' => 'stok.riwayat',
    ];

    public static function context(?string $source = null): array
    {
        $source ??= request()->input('source', 'products');
        if (!array_key_exists($source, self::ROUTES)) {
            $source = 'products';
        }

        $filters = request()->has('origin') ? request()->input('origin') : request()->query();
        if (!is_array($filters)) {
            $filters = [];
        }

        $allowedFilters = ['search', 'category_id', 'merk', 'status', 'page', 'jenis', 'mulai', 'sampai'];
        $filters = array_filter(
            array_intersect_key($filters, array_flip($allowedFilters)),
            fn ($value) => is_scalar($value)
        );

        return ['source' => $source, 'origin' => $filters];
    }

    public static function editContext(?string $entry): array
    {
        $context = self::context();
        $context['entry'] = in_array($entry, ['list', 'detail'], true) ? $entry : 'list';

        return $context;
    }

    public static function backFromEdit(int $productId): string
    {
        $context = self::context();
        $entry = request()->input('entry');

        if ($entry === 'detail') {
            return route('produk.show', ['product' => $productId] + $context);
        }

        return route(self::ROUTES[$context['source']], $context['origin']);
    }

    public static function backFromDetail(): string
    {
        $context = self::context();

        return route(self::ROUTES[$context['source']], $context['origin']);
    }
}
