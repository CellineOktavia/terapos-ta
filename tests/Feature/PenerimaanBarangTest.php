<?php

namespace Tests\Feature;

use App\Models\PenerimaanBarang;
use App\Models\DetailPenerimaanBarang;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenerimaanBarangTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_receipt_increments_stock_and_records_movements(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $firstProduct = Product::factory()->create(['stok' => 2]);
        $secondProduct = Product::factory()->create(['stok' => 7]);

        PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000004',
            'user_id' => $owner->id,
            'tanggal' => '2026-11-12',
        ]);

        $response = $this->actingAs($owner)->post(route('penerimaan.store'), [
            'tanggal' => '2026-11-12',
            'keterangan' => 'Barang masuk',
            'items' => [
                ['product_id' => $firstProduct->id, 'qty' => 10, 'harga_beli' => $firstProduct->harga_beli],
                ['product_id' => $secondProduct->id, 'qty' => 5, 'harga_beli' => $secondProduct->harga_beli + 100],
            ],
        ]);

        $receiptId = PenerimaanBarang::where('nomor_penerimaan', 'TRM000005')->value('id');
        $response->assertRedirect(route('penerimaan.show', $receiptId));
        $response->assertSessionHas('success', 'Penerimaan TRM000005 berhasil. Stok 2 barang telah diperbarui.');
        $this->assertDatabaseHas('penerimaan_barangs', [
            'nomor_penerimaan' => 'TRM000005',
            'user_id' => $owner->id,
        ]);
        $this->assertSame(12, $firstProduct->fresh()->stok);
        $this->assertSame(12, $secondProduct->fresh()->stok);
        $this->assertDatabaseCount('detail_penerimaan_barangs', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $firstProduct->id,
            'jenis' => 'masuk',
            'qty' => 10,
            'keterangan' => 'Penerimaan Barang TRM000005',
        ]);
        $this->assertDatabaseHas('detail_penerimaan_barangs', [
            'product_id' => $firstProduct->id,
            'harga_beli' => $firstProduct->harga_beli,
            'stok_sebelum' => 2,
            'stok_sesudah' => 12,
        ]);
        $this->assertSame((float) $secondProduct->harga_beli + 100, (float) $secondProduct->fresh()->harga_beli);
        $this->assertDatabaseHas('product_price_histories', [
            'product_id' => $secondProduct->id,
            'jenis_harga' => 'beli',
            'harga_lama' => $secondProduct->harga_beli,
            'harga_baru' => $secondProduct->harga_beli + 100,
        ]);
    }

    public function test_co_owner_cannot_create_a_receipt(): void
    {
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $product = Product::factory()->create(['stok' => 2]);

        $response = $this->actingAs($coOwner)->post(route('penerimaan.store'), [
            'tanggal' => '2026-11-12',
            'items' => [
                ['product_id' => $product->id, 'qty' => 3],
            ],
        ]);

        $response->assertForbidden();
        $this->assertSame(2, $product->fresh()->stok);
        $this->assertDatabaseCount('penerimaan_barangs', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_inactive_product_cannot_be_received(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['aktif' => false, 'stok' => 3]);

        $response = $this->actingAs($owner)->post(route('penerimaan.store'), [
            'tanggal' => '2026-11-12',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'harga_beli' => $product->harga_beli,
            ]],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertSame(3, $product->fresh()->stok);
        $this->assertDatabaseCount('penerimaan_barangs', 0);
    }

    public function test_zero_or_empty_new_buy_price_uses_the_existing_price_without_creating_price_history(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create([
            'stok' => 0,
            'harga_beli' => 65000,
        ]);

        foreach (['0', ''] as $index => $newPrice) {
            $this->actingAs($owner)->post(route('penerimaan.store'), [
                'tanggal' => '2026-12-12',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => 1,
                    'harga_beli' => $newPrice,
                ]],
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(2, $product->fresh()->stok);
        $this->assertSame(65000.0, (float) $product->fresh()->harga_beli);
        $this->assertDatabaseCount('product_price_histories', 0);
        $this->assertDatabaseCount('detail_penerimaan_barangs', 2);
        $this->assertDatabaseHas('detail_penerimaan_barangs', [
            'product_id' => $product->id,
            'harga_beli' => 65000,
        ]);
    }

    public function test_positive_new_buy_price_updates_the_master_and_receipt_snapshot(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['harga_beli' => 65000, 'stok' => 0]);

        $this->actingAs($owner)->post(route('penerimaan.store'), [
            'tanggal' => '2026-12-12',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 5,
                'harga_beli' => 68000,
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(5, $product->fresh()->stok);
        $this->assertSame(68000.0, (float) $product->fresh()->harga_beli);
        $this->assertDatabaseHas('detail_penerimaan_barangs', [
            'product_id' => $product->id,
            'qty' => 5,
            'harga_beli' => 68000,
        ]);
        $this->assertDatabaseHas('product_price_histories', [
            'product_id' => $product->id,
            'harga_lama' => 65000,
            'harga_baru' => 68000,
        ]);
    }

    public function test_invalid_or_unavailable_buy_price_rejects_receipt_without_changing_stock_or_price(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $pricedProduct = Product::factory()->create(['harga_beli' => 65000, 'stok' => 3]);
        $unpricedProduct = Product::factory()->create(['harga_beli' => 0, 'stok' => 4]);

        $this->from(route('penerimaan.create'))->actingAs($owner)->post(route('penerimaan.store'), [
            'tanggal' => '2026-12-12',
            'items' => [[
                'product_id' => $pricedProduct->id,
                'qty' => 2,
                'harga_beli' => -1,
            ]],
        ])->assertSessionHasErrors('items.0.harga_beli');

        $this->from(route('penerimaan.create'))->post(route('penerimaan.store'), [
            'tanggal' => '2026-12-12',
            'items' => [[
                'product_id' => $unpricedProduct->id,
                'qty' => 2,
                'harga_beli' => 0,
            ]],
        ])->assertSessionHasErrors('items.0.harga_beli');

        $this->assertSame(3, $pricedProduct->fresh()->stok);
        $this->assertSame(65000.0, (float) $pricedProduct->fresh()->harga_beli);
        $this->assertSame(4, $unpricedProduct->fresh()->stok);
        $this->assertSame(0.0, (float) $unpricedProduct->fresh()->harga_beli);
        $this->assertDatabaseCount('penerimaan_barangs', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_owner_edits_receipt_using_only_the_quantity_delta_and_records_history(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['stok' => 12, 'harga_beli' => 65000]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000101',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
            'keterangan' => 'Awal',
        ]);
        DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $product->id,
            'qty' => 20,
            'harga_beli' => 65000,
            'stok_sebelum' => 0,
            'stok_sesudah' => 20,
        ]);
        $editVersion = $receipt->fresh()->edit_version;

        $this->actingAs($owner)->get(route('penerimaan.edit', $receipt))
            ->assertOk()
            ->assertSee('Edit Penerimaan Barang')
            ->assertSee('TRM000101');

        $this->put(route('penerimaan.update', $receipt), [
            'edit_version' => $editVersion,
            'tanggal' => '2026-12-01',
            'keterangan' => 'Diperbaiki',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 25,
                'harga_beli' => 0,
            ]],
        ])->assertRedirect(route('penerimaan.show', $receipt));

        $this->assertSame($receipt->id, $receipt->fresh()->id);
        $this->assertSame('TRM000101', $receipt->fresh()->nomor_penerimaan);
        $this->assertSame('Diperbaiki', $receipt->fresh()->keterangan);
        $this->assertSame(17, $product->fresh()->stok);
        $this->assertDatabaseHas('detail_penerimaan_barangs', [
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $product->id,
            'qty' => 25,
            'harga_beli' => 65000,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'jenis' => 'masuk',
            'qty' => 5,
            'stock_before' => 12,
            'stock_after' => 17,
            'reference_number' => 'TRM000101',
            'keterangan' => 'Edit Penerimaan Barang TRM000101 (selisih)',
        ]);
        $this->assertDatabaseHas('penerimaan_barang_histories', [
            'penerimaan_barang_id' => $receipt->id,
            'user_id' => $owner->id,
        ]);
        $this->assertDatabaseCount('product_price_histories', 0);
    }

    public function test_receipt_edit_that_would_make_stock_negative_is_rolled_back(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['stok' => 10, 'harga_beli' => 65000]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000102',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
        ]);
        $detail = DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $product->id,
            'qty' => 20,
            'harga_beli' => 65000,
            'stok_sebelum' => 0,
            'stok_sesudah' => 20,
        ]);
        $editVersion = $receipt->fresh()->edit_version;

        $this->actingAs($owner)->from(route('penerimaan.edit', $receipt))
            ->put(route('penerimaan.update', $receipt), [
                'edit_version' => $editVersion,
                'tanggal' => '2026-12-01',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => 5,
                    'harga_beli' => 0,
                ]],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame(10, $product->fresh()->stok);
        $this->assertSame(20, $detail->fresh()->qty);
        $this->assertSame($editVersion, $receipt->fresh()->edit_version);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('penerimaan_barang_histories', 0);
    }

    public function test_editing_an_older_receipt_updates_its_price_snapshot_without_overwriting_newer_master_price(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['stok' => 30, 'harga_beli' => 70000]);
        $olderReceipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000103',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
        ]);
        $detail = DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $olderReceipt->id,
            'product_id' => $product->id,
            'qty' => 20,
            'harga_beli' => 65000,
            'stok_sebelum' => 0,
            'stok_sesudah' => 20,
        ]);
        $laterReceipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000104',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-05',
        ]);
        ProductPriceHistory::create([
            'product_id' => $product->id,
            'jenis_harga' => 'beli',
            'harga_lama' => 65000,
            'harga_baru' => 70000,
            'reference_type' => PenerimaanBarang::class,
            'reference_id' => $laterReceipt->id,
            'user_id' => $owner->id,
        ]);
        $editVersion = $olderReceipt->fresh()->edit_version;

        $this->actingAs($owner)->put(route('penerimaan.update', $olderReceipt), [
            'edit_version' => $editVersion,
            'tanggal' => '2026-12-01',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 20,
                'harga_beli' => 66000,
            ]],
        ])->assertRedirect(route('penerimaan.show', $olderReceipt))
            ->assertSessionHas('success', function (string $message): bool {
                return str_contains(mb_strtolower($message), 'harga modal master');
            });

        $this->assertSame(70000.0, (float) $product->fresh()->harga_beli);
        $this->assertSame(66000.0, (float) $detail->fresh()->harga_beli);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('product_price_histories', 1);
        $this->assertDatabaseCount('penerimaan_barang_histories', 1);
    }

    public function test_co_owner_cannot_view_or_update_receipt_edit_routes(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000105',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
        ]);

        $this->actingAs($coOwner)->get(route('penerimaan.edit', $receipt))->assertForbidden();
        $this->put(route('penerimaan.update', $receipt), [])->assertForbidden();
    }

    public function test_qty_reduction_and_price_only_edits_record_only_real_deltas(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['stok' => 12, 'harga_beli' => 65000]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000106',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
        ]);
        DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $product->id,
            'qty' => 20,
            'harga_beli' => 65000,
            'stok_sebelum' => 0,
            'stok_sesudah' => 20,
        ]);

        $this->actingAs($owner)->put(route('penerimaan.update', $receipt), [
            'edit_version' => $receipt->fresh()->edit_version,
            'tanggal' => '2026-12-01',
            'items' => [['product_id' => $product->id, 'qty' => 15, 'harga_beli' => 0]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(7, $product->fresh()->stok);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'jenis' => 'keluar',
            'qty' => 5,
            'stock_before' => 12,
            'stock_after' => 7,
        ]);

        $receipt->refresh();
        $this->put(route('penerimaan.update', $receipt), [
            'edit_version' => $receipt->fresh()->edit_version,
            'tanggal' => '2026-12-01',
            'items' => [['product_id' => $product->id, 'qty' => 15, 'harga_beli' => 68000]],
        ])->assertRedirect();

        $this->assertSame(7, $product->fresh()->stok);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(68000.0, (float) $receipt->detailPenerimaanBarangs()->sole()->harga_beli);
        $this->assertDatabaseCount('penerimaan_barang_histories', 2);
    }

    public function test_replacing_a_receipt_product_reverses_old_and_adds_new_stock_in_one_transaction(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $oldProduct = Product::factory()->create(['stok' => 15, 'harga_beli' => 30000]);
        $newProduct = Product::factory()->create(['stok' => 5, 'harga_beli' => 40000]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000107',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
        ]);
        DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $oldProduct->id,
            'qty' => 10,
            'harga_beli' => 30000,
            'stok_sebelum' => 0,
            'stok_sesudah' => 10,
        ]);

        $this->actingAs($owner)->put(route('penerimaan.update', $receipt), [
            'edit_version' => $receipt->fresh()->edit_version,
            'tanggal' => '2026-12-01',
            'items' => [['product_id' => $newProduct->id, 'qty' => 6, 'harga_beli' => 0]],
        ])->assertRedirect();

        $this->assertSame(5, $oldProduct->fresh()->stok);
        $this->assertSame(11, $newProduct->fresh()->stok);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $oldProduct->id,
            'jenis' => 'keluar',
            'qty' => 10,
            'reference_number' => 'TRM000107',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $newProduct->id,
            'jenis' => 'masuk',
            'qty' => 6,
            'reference_number' => 'TRM000107',
        ]);
        $this->assertDatabaseMissing('detail_penerimaan_barangs', [
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $oldProduct->id,
        ]);
        $this->assertDatabaseHas('detail_penerimaan_barangs', [
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $newProduct->id,
            'qty' => 6,
            'harga_beli' => 40000,
        ]);
    }

    public function test_unchanged_receipt_edit_is_idempotent_and_does_not_create_history_or_movement(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['stok' => 8, 'harga_beli' => 20000]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000108',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
            'keterangan' => 'Tetap',
        ]);
        DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $product->id,
            'qty' => 4,
            'harga_beli' => 20000,
            'stok_sebelum' => 4,
            'stok_sesudah' => 8,
        ]);
        $version = $receipt->fresh()->edit_version;
        $data = [
            'edit_version' => $version,
            'tanggal' => '2026-12-01',
            'keterangan' => 'Tetap',
            'items' => [['product_id' => $product->id, 'qty' => 4, 'harga_beli' => 0]],
        ];

        $this->actingAs($owner)->put(route('penerimaan.update', $receipt), $data)->assertRedirect();
        $this->put(route('penerimaan.update', $receipt), $data)->assertRedirect();

        $this->assertSame(8, $product->fresh()->stok);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('penerimaan_barang_histories', 0);
    }

    public function test_stale_edit_version_cannot_apply_a_second_stock_delta(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::factory()->create(['stok' => 10, 'harga_beli' => 20000]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000109',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
        ]);
        DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $product->id,
            'qty' => 5,
            'harga_beli' => 20000,
            'stok_sebelum' => 5,
            'stok_sesudah' => 10,
        ]);
        $version = $receipt->fresh()->edit_version;
        $this->actingAs($owner)->put(route('penerimaan.update', $receipt), [
            'edit_version' => $version,
            'tanggal' => '2026-12-01',
            'items' => [['product_id' => $product->id, 'qty' => 6, 'harga_beli' => 0]],
        ])->assertRedirect();

        $this->from(route('penerimaan.edit', $receipt))->put(route('penerimaan.update', $receipt), [
            'edit_version' => $version,
            'tanggal' => '2026-12-01',
            'items' => [['product_id' => $product->id, 'qty' => 7, 'harga_beli' => 0]],
        ])->assertSessionHasErrors('edit_version');

        $this->assertSame(11, $product->fresh()->stok);
        $this->assertSame(6, $receipt->detailPenerimaanBarangs()->sole()->qty);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('penerimaan_barang_histories', 1);
    }

    public function test_replacing_item_rolls_back_both_stock_changes_when_old_product_cannot_be_reversed(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $newProduct = Product::factory()->create(['stok' => 5, 'harga_beli' => 40000]);
        $oldProduct = Product::factory()->create(['stok' => 3, 'harga_beli' => 30000]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM000110',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-01',
        ]);
        $detail = DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $oldProduct->id,
            'qty' => 10,
            'harga_beli' => 30000,
            'stok_sebelum' => 0,
            'stok_sesudah' => 10,
        ]);

        $this->actingAs($owner)->from(route('penerimaan.edit', $receipt))
            ->put(route('penerimaan.update', $receipt), [
                'edit_version' => $receipt->fresh()->edit_version,
                'tanggal' => '2026-12-01',
                'items' => [['product_id' => $newProduct->id, 'qty' => 6, 'harga_beli' => 0]],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame(3, $oldProduct->fresh()->stok);
        $this->assertSame(5, $newProduct->fresh()->stok);
        $this->assertSame(10, $detail->fresh()->qty);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('penerimaan_barang_histories', 0);
    }
}
