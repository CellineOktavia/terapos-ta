<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductPriceValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_barcode_is_removed_from_the_active_product_schema(): void
    {
        $this->assertFalse(Schema::hasColumn('products', 'barcode'));
    }

    public function test_create_allows_sell_price_below_buy_price(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner']));

        $response = $this->post(route('produk.store'), [
            'kode_dasar' => ' lampu uji ',
            'nama_produk' => 'Lampu Uji',
            'satuan' => 'pcs',
            'stok_minimum' => 5,
            'harga_beli' => '1.870.000',
            'harga_jual' => '1.800.000',
        ]);

        $response->assertRedirect(route('produk.index'));
        $this->assertDatabaseHas('products', [
            'kode_produk' => 'lampuuji-1800',
            'harga_beli' => 1870000,
            'harga_jual' => 1800000,
        ]);
    }

    public function test_owner_update_allows_subsidy_crossing_and_records_sale_price_history(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner);
        $product = Product::factory()->create([
            'kode_produk' => 'test-60',
            'harga_beli' => 50000,
            'harga_jual' => 60000,
        ]);

        $response = $this->put(route('produk.update', $product), [
            'nama_produk' => $product->nama_produk,
            'satuan' => $product->satuan,
            'stok_minimum' => $product->stok_minimum,
            'harga_beli' => '50.000',
            'harga_jual' => '45.000',
        ]);

        $response->assertRedirect(route('produk.index'));
        $response->assertSessionHas('success', fn (string $message) => str_contains($message, 'subsidi silang'));
        $this->assertSame(45000.0, (float) $product->fresh()->harga_jual);
        $this->assertSame('test-45', $product->fresh()->kode_produk);
        $this->assertSame($product->id, $product->fresh()->id);
        $this->assertDatabaseHas('product_price_histories', [
            'product_id' => $product->id,
            'jenis_harga' => 'jual',
            'harga_lama' => 60000,
            'harga_baru' => 45000,
            'user_id' => $owner->id,
        ]);
    }

    public function test_legacy_product_code_with_multiple_hyphens_remains_editable(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create([
            'kode_produk' => 'UAT-D-001',
            'harga_beli' => 8000,
            'harga_jual' => 12000,
            'stok' => 23,
        ]);
        $this->actingAs($owner);

        $this->get(route('produk.edit', $product))
            ->assertOk()
            ->assertSee('UAT-D-001');

        $this->put(route('produk.update', $product), [
            'nama_produk' => $product->nama_produk,
            'satuan' => $product->satuan,
            'stok_minimum' => $product->stok_minimum,
            'harga_beli' => '8.000',
            'harga_jual' => '12.000',
        ])->assertRedirect(route('produk.index'));

        $this->assertSame('UAT-D-001', $product->fresh()->kode_produk);
        $this->assertSame(23, $product->fresh()->stok);
        $this->assertDatabaseMissing('product_price_histories', [
            'product_id' => $product->id,
            'jenis_harga' => 'jual',
        ]);

        $this->put(route('produk.update', $product), [
            'nama_produk' => $product->nama_produk,
            'satuan' => $product->satuan,
            'stok_minimum' => $product->stok_minimum,
            'harga_beli' => '8.000',
            'harga_jual' => '15.000',
        ])->assertRedirect(route('produk.index'));

        $this->assertSame('uatd001-15', $product->fresh()->kode_produk);
        $this->assertSame(23, $product->fresh()->stok);
    }

    public function test_co_owner_cannot_change_sale_price(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'co_owner']));
        $product = Product::factory()->create(['harga_beli' => 50000, 'harga_jual' => 60000]);

        $response = $this->put(route('produk.update', $product), [
            'nama_produk' => $product->nama_produk,
            'satuan' => $product->satuan,
            'stok_minimum' => $product->stok_minimum,
            'harga_beli' => $product->harga_beli,
            'harga_jual' => 45000,
        ]);

        $response->assertForbidden();
        $this->assertSame(60000.0, (float) $product->fresh()->harga_jual);
    }

    public function test_co_owner_cannot_set_purchase_price_when_creating_a_product(): void
    {
        $coOwner = User::factory()->create(['role' => 'co_owner']);

        $this->actingAs($coOwner)->get(route('produk.create'))
            ->assertOk()
            ->assertDontSee('Harga Beli (Modal)');

        $this->post(route('produk.store'), [
            'kode_dasar' => 'barangcoowner',
            'nama_produk' => 'Barang Baru Co-Owner',
            'satuan' => 'pcs',
            'stok_minimum' => 5,
            'harga_beli' => '9.876.543',
            'harga_jual' => '20.000',
        ])->assertRedirect(route('produk.index'));

        $this->assertDatabaseHas('products', [
            'kode_produk' => 'barangcoowner-20',
            'nama_produk' => 'Barang Baru Co-Owner',
            'harga_beli' => 0,
            'harga_jual' => 20000,
        ]);
    }

    public function test_co_owner_can_edit_other_product_fields_without_receiving_margin_warning(): void
    {
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $product = Product::factory()->create([
            'harga_beli' => 50000,
            'harga_jual' => 40000,
        ]);

        $this->actingAs($coOwner)->put(route('produk.update', $product), [
            'nama_produk' => 'Nama Barang Diubah',
            'satuan' => $product->satuan,
            'stok_minimum' => $product->stok_minimum + 1,
            'harga_jual' => 40000,
        ])->assertRedirect(route('produk.index'))
            ->assertSessionHas('success', fn (string $message) => !str_contains($message, 'subsidi silang'));

        $this->assertSame('Nama Barang Diubah', $product->fresh()->nama_produk);
        $this->assertSame(50000.0, (float) $product->fresh()->harga_beli);
    }

    public function test_product_with_stock_history_is_deactivated_instead_of_deleted(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create();
        StockMovement::create([
            'product_id' => $product->id,
            'jenis' => 'masuk',
            'qty' => 1,
            'keterangan' => 'Riwayat uji',
        ]);

        $this->actingAs($owner)->delete(route('produk.destroy', $product))
            ->assertRedirect(route('produk.index'));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'aktif' => false]);
    }

    public function test_new_product_uses_the_base_code_and_sale_price_suffix(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->get(route('produk.create'))
            ->assertOk()
            ->assertSee('Kode Dasar')
            ->assertSee('kode-preview', false);

        $this->post(route('produk.store'), [
            'kode_dasar' => 'snc3w',
            'nama_produk' => 'Lampu Sonic 3W Baru',
            'satuan' => 'pcs',
            'stok_minimum' => 5,
            'harga_beli' => 9500,
            'harga_jual' => 15000,
        ])->assertRedirect(route('produk.index'));

        $this->assertDatabaseHas('products', [
            'kode_produk' => 'snc3w-15',
            'nama_produk' => 'Lampu Sonic 3W Baru',
        ]);

        $this->post(route('produk.store'), [
            'kode_dasar' => 'nya15m',
            'nama_produk' => 'Kabel NYA 1.5 Baru',
            'satuan' => 'meter',
            'stok_minimum' => 5,
            'harga_beli' => 5000,
            'harga_jual' => 7500,
        ])->assertRedirect(route('produk.index'));

        $this->assertDatabaseHas('products', [
            'kode_produk' => 'nya15m-7.5',
            'nama_produk' => 'Kabel NYA 1.5 Baru',
        ]);
    }

    public function test_duplicate_code_and_negative_prices_are_rejected(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        Product::factory()->create(['kode_produk' => 'snc3w-15']);

        $this->actingAs($owner)->from(route('produk.create'))->post(route('produk.store'), [
            'kode_dasar' => 'snc3w',
            'nama_produk' => 'Lampu Sonic Duplikat',
            'satuan' => 'pcs',
            'stok_minimum' => 5,
            'harga_beli' => '9500',
            'harga_jual' => '15.000',
        ])->assertRedirect(route('produk.create'))
            ->assertSessionHasErrors('kode_dasar');

        $this->from(route('produk.create'))->post(route('produk.store'), [
            'kode_dasar' => 'snc3wnew',
            'nama_produk' => 'Lampu Harga Negatif',
            'satuan' => 'pcs',
            'stok_minimum' => 5,
            'harga_beli' => '-9500',
            'harga_jual' => '15.000',
        ])->assertRedirect(route('produk.create'))
            ->assertSessionHasErrors('harga_beli');
    }
}
