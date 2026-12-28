<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_product_search_filters_partial_terms_case_insensitively_by_category_and_brand(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $lighting = Category::query()->create(['nama_kategori' => 'Lampu Hannochs Sonic']);
        $downlight = Category::query()->create(['nama_kategori' => 'Lampu Gepeng / Downlight']);
        $matching = Product::factory()->create([
            'kode_produk' => 'snc3w-15',
            'nama_produk' => 'Lampu Hannochs Sonic 3W',
            'merk' => 'Hannochs',
            'category_id' => $lighting->id,
        ]);
        Product::factory()->create([
            'kode_produk' => 'dlmts6w-50',
            'nama_produk' => 'Downlight Mitsuyama 6W',
            'merk' => 'Mitsuyama',
            'category_id' => $downlight->id,
        ]);

        $this->actingAs($owner)->get(route('produk.index', [
            'search' => 'SONIC',
            'category_id' => $lighting->id,
            'merk' => 'hAnNoChS',
        ]))->assertOk()
            ->assertSee($matching->kode_produk)
            ->assertDontSee('dlmts6w-50');
    }

    public function test_product_creation_suggests_existing_active_products_and_rejects_duplicate_names(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create([
            'kode_produk' => 'snc3w-15',
            'nama_produk' => 'Lampu Hannochs Sonic 3W',
        ]);
        Product::factory()->create(['kode_produk' => 'old-inactive-1', 'aktif' => false]);

        $this->actingAs($owner)->get(route('produk.create'))
            ->assertOk()
            ->assertSee('product-suggestions', false)
            ->assertSee($product->kode_produk)
            ->assertDontSee('old-inactive-1');

        $this->post(route('produk.store'), [
            'kode_dasar' => 'lampusonic3wbaru',
            'nama_produk' => 'lampu hannochs sonic 3W',
            'category_id' => $product->category_id,
            'merk' => 'Hannochs',
            'satuan' => 'pcs',
            'stok_minimum' => 5,
            'harga_beli' => 9000,
            'harga_jual' => 15000,
        ])->assertSessionHasErrors('nama_produk');

        $this->assertSame(2, Product::query()->count());
    }

    public function test_sale_and_receipt_search_catalogs_include_only_active_products_with_search_fields(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $category = Category::query()->create(['nama_kategori' => 'Lampu Hannochs Sonic']);
        $active = Product::factory()->create([
            'kode_produk' => 'snc3w-15',
            'nama_produk' => 'Lampu Hannochs Sonic 3W',
            'category_id' => $category->id,
            'merk' => 'Hannochs',
            'stok' => 3,
        ]);
        Product::factory()->create([
            'kode_produk' => 'inactive-1',
            'aktif' => false,
        ]);

        $this->actingAs($owner)->get(route('penjualan.create'))
            ->assertOk()
            ->assertSee('data-code="' . $active->kode_produk . '"', false)
            ->assertSee('data-brand="Hannochs"', false)
            ->assertSee('data-category="Lampu Hannochs Sonic"', false)
            ->assertDontSee('inactive-1');

        $this->get(route('penerimaan.create'))
            ->assertOk()
            ->assertSee('receipt-product-results', false)
            ->assertSee('data-code="' . $active->kode_produk . '"', false)
            ->assertSee('data-brand="Hannochs"', false)
            ->assertSee('data-category="Lampu Hannochs Sonic"', false)
            ->assertSee('data-stock="3"', false)
            ->assertSee('data-unit="' . $active->satuan . '"', false)
            ->assertDontSee('inactive-1');
    }

    public function test_brand_autocomplete_is_case_insensitive_and_deduplicates_trimmed_brand_names(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        Product::factory()->create(['merk' => 'Sonic']);
        Product::factory()->create(['merk' => ' sonic ']);
        Product::factory()->create(['merk' => 'SONIC']);
        Product::factory()->create(['merk' => 'Hannochs']);

        $response = $this->actingAs($owner)->getJson(route('search.brands', ['q' => 's']));

        $response->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['name' => 'SONIC']);
    }

    public function test_product_forms_offer_approved_units_and_allow_a_new_free_text_brand(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->get(route('produk.create'))
            ->assertOk()
            ->assertSee('data-autocomplete-url="' . route('search.brands') . '"', false)
            ->assertSee('value="meter"', false)
            ->assertSee('value="roll"', false)
            ->assertDontSee('value="botol"', false)
            ->assertDontSee('value="liter"', false);

        $this->post(route('produk.store'), [
            'kode_dasar' => 'newbrandlamp',
            'nama_produk' => 'Lampu Merk Baru',
            'merk' => '  Brand Baru  ',
            'satuan' => 'pcs',
            'stok_minimum' => 5,
            'harga_beli' => 65000,
            'harga_jual' => 80000,
        ])->assertRedirect(route('produk.index'));

        $this->assertDatabaseHas('products', [
            'nama_produk' => 'Lampu Merk Baru',
            'merk' => 'Brand Baru',
            'satuan' => 'pcs',
            'stok' => 0,
        ]);
    }

    public function test_legacy_unit_is_preserved_when_editing_other_product_attributes(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['satuan' => 'kg']);

        $this->actingAs($owner)->put(route('produk.update', $product), [
            'nama_produk' => $product->nama_produk,
            'merk' => $product->merk,
            'satuan' => 'kg',
            'stok_minimum' => $product->stok_minimum,
            'harga_beli' => $product->harga_beli,
            'harga_jual' => $product->harga_jual,
            'deskripsi' => $product->deskripsi,
        ])->assertRedirect(route('produk.index'));

        $this->assertSame('kg', $product->fresh()->satuan);

        $this->from(route('produk.create'))->post(route('produk.store'), [
            'kode_dasar' => 'invalidunititem',
            'nama_produk' => 'Barang Satuan Tidak Diizinkan',
            'satuan' => 'kg',
            'stok_minimum' => 0,
            'harga_beli' => 1000,
            'harga_jual' => 1500,
        ])->assertSessionHasErrors('satuan');
    }

    public function test_edit_product_navigation_preserves_list_and_detail_origin_without_open_redirects(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $category = Category::query()->create(['nama_kategori' => 'Lampu']);
        for ($index = 1; $index <= 25; $index++) {
            Product::factory()->create([
                'category_id' => $category->id,
                'nama_produk' => sprintf('Sonic Item %02d', $index),
                'merk' => 'Sonic',
                'aktif' => true,
            ]);
        }
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'nama_produk' => 'Sonic Target',
            'merk' => 'Sonic',
            'aktif' => true,
        ]);
        $filters = [
            'search' => 'Sonic',
            'category_id' => $category->id,
            'merk' => 'Sonic',
            'status' => 'active',
            'page' => 2,
        ];

        $this->actingAs($owner)->get(route('produk.index', $filters))
            ->assertOk()
            ->assertSee(e(route('produk.edit', [
                'product' => $product,
                'source' => 'products',
                'origin' => $filters,
                'entry' => 'list',
            ])), false);

        $listEdit = [
            'product' => $product,
            'source' => 'products',
            'entry' => 'list',
            'origin' => $filters,
        ];
        $this->get(route('produk.edit', $listEdit))
            ->assertOk()
            ->assertSee(e(route('produk.index', $filters)), false);

        $detailArgs = [
            'product' => $product,
            'source' => 'critical-stock',
            'origin' => ['search' => 'Lampu', 'page' => 3],
        ];
        $this->get(route('produk.show', $detailArgs))
            ->assertOk()
            ->assertSee(e(route('produk.edit', $detailArgs + ['entry' => 'detail'])), false);
        $this->get(route('produk.edit', $detailArgs + ['entry' => 'detail']))
            ->assertOk()
            ->assertSee(e(route('produk.show', $detailArgs)), false);

        $this->get(route('produk.edit', $product))
            ->assertOk()
            ->assertSee(route('produk.index'), false);
    }

    public function test_price_edit_returns_to_list_and_clears_only_the_old_code_search(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $category = Category::query()->create(['nama_kategori' => 'Lampu']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'kode_produk' => 'sonic-70',
            'harga_jual' => 70000,
        ]);
        $filters = [
            'search' => 'sonic-70',
            'category_id' => $category->id,
            'merk' => $product->merk,
            'status' => 'active',
            'page' => 4,
        ];

        $this->actingAs($owner)->put(route('produk.update', [
            'product' => $product,
            'source' => 'products',
            'entry' => 'list',
            'origin' => $filters,
        ]), [
            'nama_produk' => $product->nama_produk,
            'satuan' => $product->satuan,
            'stok_minimum' => $product->stok_minimum,
            'harga_beli' => $product->harga_beli,
            'harga_jual' => 85000,
        ])->assertRedirect(route('produk.index', [
            'category_id' => $category->id,
            'merk' => $product->merk,
            'status' => 'active',
        ]))
            ->assertSessionHas('success', fn (string $message) => str_contains(mb_strtolower($message), 'kata kunci kode lama'));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'kode_produk' => 'sonic-85',
            'stok' => $product->stok,
        ]);
    }
}
