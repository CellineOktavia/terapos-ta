<?php

namespace Tests\Feature;

use App\Models\DetailPenerimaanBarang;
use App\Models\PenerimaanBarang;
use App\Models\PenerimaanBarangHistory;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerCoOwnerParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_co_owner_product_and_sales_views_do_not_receive_purchase_price_data(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $product = Product::factory()->create([
            'kode_produk' => 'uat-secret-12',
            'harga_beli' => 9876543,
            'harga_jual' => 20000,
        ]);

        $this->actingAs($coOwner)->get(route('produk.index'))
            ->assertOk()
            ->assertDontSee('Harga Modal')
            ->assertDontSee('9.876.543');

        $this->get(route('produk.show', $product))
            ->assertOk()
            ->assertDontSee('Harga modal')
            ->assertDontSee('9.876.543');

        $this->get(route('produk.edit', $product))
            ->assertOk()
            ->assertDontSee('Harga Beli (Modal)')
            ->assertDontSee('Margin Kotor')
            ->assertDontSee('9.876.543');

        $this->get(route('produk.create'))
            ->assertOk()
            ->assertDontSee('Harga Beli (Modal)')
            ->assertDontSee('9.876.543');

        $autocomplete = $this->getJson(route('search.autocomplete', ['q' => 'uat-secret-12']))
            ->assertOk()
            ->json();
        $this->assertArrayNotHasKey('buy_price', $autocomplete[0]);
        $this->assertArrayNotHasKey('harga_beli', $autocomplete[0]);

        $salesForm = $this->get(route('penjualan.create'))
            ->assertOk()
            ->assertDontSee('9.876.543');
        $this->assertArrayNotHasKey('harga_beli', $salesForm->viewData('products')->first()->getAttributes());

        $ownerAutocomplete = $this->actingAs($owner)
            ->getJson(route('search.autocomplete', ['q' => 'uat-secret-12']))
            ->assertOk()
            ->json();
        $this->assertSame(9876543.0, (float) $ownerAutocomplete[0]['buy_price']);
    }

    public function test_co_owner_receipt_detail_and_reports_omit_purchase_costs(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $product = Product::factory()->create([
            'harga_beli' => 9876543,
            'harga_jual' => 20000,
            'stok' => 0,
            'stok_minimum' => 5,
        ]);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM-UAT-001',
            'user_id' => $owner->id,
            'tanggal' => '2026-12-10',
        ]);
        DetailPenerimaanBarang::create([
            'penerimaan_barang_id' => $receipt->id,
            'product_id' => $product->id,
            'qty' => 2,
            'harga_beli' => 9876543,
            'stok_sebelum' => 0,
            'stok_sesudah' => 2,
        ]);
        PenerimaanBarangHistory::create([
            'penerimaan_barang_id' => $receipt->id,
            'user_id' => $owner->id,
            'data_sebelum' => ['items' => [['kode_produk' => $product->kode_produk, 'nama_produk' => $product->nama_produk, 'satuan' => $product->satuan, 'qty' => 1, 'harga_beli' => 9876543]]],
            'data_sesudah' => ['items' => [['kode_produk' => $product->kode_produk, 'nama_produk' => $product->nama_produk, 'satuan' => $product->satuan, 'qty' => 2, 'harga_beli' => 9876543]]],
            'created_at' => '2026-12-10 10:00:00',
        ]);

        $this->actingAs($coOwner);
        $receiptPage = $this->get(route('penerimaan.show', $receipt))
            ->assertOk()
            ->assertDontSee('Harga Beli')
            ->assertDontSee('Nilai Barang')
            ->assertDontSee('9.876.543');
        $receiptDetails = $receiptPage->viewData('penerimaan')->detailPenerimaanBarangs->first();
        $this->assertArrayNotHasKey('harga_beli', $receiptDetails->getAttributes());
        $history = $receiptPage->viewData('penerimaan')->histories->first();
        $this->assertArrayNotHasKey('harga_beli', $history->data_sebelum['items'][0]);
        $this->assertArrayNotHasKey('harga_beli', $history->data_sesudah['items'][0]);

        $period = ['period' => 'custom', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        $stockReport = $this->get(route('laporan.stok', $period))
            ->assertOk()
            ->assertDontSee('Harga Beli')
            ->assertDontSee('9.876.543');
        $this->assertArrayNotHasKey('harga_beli', $stockReport->viewData('products')->first()->getAttributes());
        $this->assertArrayNotHasKey('inventoryValue', $stockReport->viewData('summary'));

        $criticalReport = $this->get(route('laporan.stok-kritis', $period))
            ->assertOk()
            ->assertDontSee('Harga Beli')
            ->assertDontSee('Est. Biaya Restock')
            ->assertDontSee('9.876.543');
        $this->assertArrayNotHasKey('harga_beli', $criticalReport->viewData('products')->first()->getAttributes());
        $this->assertArrayNotHasKey('restockEstimate', $criticalReport->viewData('summary'));

        $receiptReport = $this->get(route('laporan.barang-masuk', $period))
            ->assertOk()
            ->assertDontSee('Harga Beli Saat Itu')
            ->assertDontSee('Total Nilai Barang Masuk')
            ->assertDontSee('9.876.543');
        $this->assertArrayNotHasKey('harga_beli', $receiptReport->viewData('details')->first()->getAttributes());
        $this->assertArrayNotHasKey('value', $receiptReport->viewData('summary'));

        $this->get(route('laporan.stok.pdf', $period))->assertOk();
        $this->get(route('laporan.stok-kritis.pdf', $period))->assertOk();
        $this->get(route('laporan.barang-masuk.pdf', $period))->assertOk();
    }

    public function test_stock_report_period_changes_activity_not_current_critical_products_for_both_roles(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $withoutMovement = Product::factory()->create([
            'nama_produk' => 'UAT Critical Without Movement',
            'stok' => 0,
            'stok_minimum' => 5,
            'harga_beli' => 7654321,
        ]);
        $withMovement = Product::factory()->create([
            'nama_produk' => 'UAT Critical With Movement',
            'stok' => 2,
            'stok_minimum' => 5,
            'harga_beli' => 8765432,
        ]);
        $safe = Product::factory()->create([
            'nama_produk' => 'UAT Safe Stock',
            'stok' => 20,
            'stok_minimum' => 5,
        ]);
        StockMovement::forceCreate([
            'product_id' => $withMovement->id,
            'jenis' => 'keluar',
            'qty' => 1,
            'created_at' => '2026-12-10 10:00:00',
            'updated_at' => '2026-12-10 10:00:00',
        ]);
        StockMovement::forceCreate([
            'product_id' => $safe->id,
            'jenis' => 'masuk',
            'qty' => 4,
            'created_at' => '2026-12-10 10:00:00',
            'updated_at' => '2026-12-10 10:00:00',
        ]);

        $period = ['period' => 'custom', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        foreach ([$owner, $coOwner] as $user) {
            $response = $this->actingAs($user)->get(route('laporan.stok-kritis', $period))
                ->assertOk()
                ->assertSee($withoutMovement->nama_produk)
                ->assertSee($withMovement->nama_produk);

            $this->assertSame(2, $response->viewData('summary')['critical']);
            $this->assertSame(1, $response->viewData('summary')['periodOut']);

            $stockReport = $this->get(route('laporan.stok', $period))
                ->assertOk()
                ->assertSee($safe->nama_produk)
                ->assertSee($withoutMovement->nama_produk)
                ->assertSee($withMovement->nama_produk);
            $this->assertSame(3, $stockReport->viewData('summary')['products']);
            $this->assertSame(2, $stockReport->viewData('summary')['critical']);
            $this->assertSame(4, $stockReport->viewData('summary')['periodIn']);
            $this->assertSame(1, $stockReport->viewData('summary')['periodOut']);
        }

        $this->actingAs($owner)->get(route('owner.dashboard'))
            ->assertOk()
            ->assertViewHas('criticalStockCount', 2);
        $this->actingAs($coOwner)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('criticalStockCount', 2);
        $this->getJson(route('dashboard.realtime'))
            ->assertOk()
            ->assertJsonPath('criticalStockCount', 2);
    }

    public function test_co_owner_is_denied_owner_only_routes_and_inactive_realtime_access(): void
    {
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $receipt = PenerimaanBarang::create([
            'nomor_penerimaan' => 'TRM-UAT-002',
            'user_id' => $coOwner->id,
            'tanggal' => '2026-12-10',
        ]);

        $this->actingAs($coOwner);
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('diskon.edit'))->assertForbidden();
        $this->get(route('backup.index'))->assertForbidden();
        $this->get(route('penerimaan.create'))->assertForbidden();
        $this->get(route('penerimaan.edit', $receipt))->assertForbidden();
        $this->post(route('penerimaan.store'), [])->assertForbidden();

        $coOwner->update(['aktif' => false]);
        $this->getJson(route('dashboard.realtime'))->assertRedirect(route('login'));
    }
}
