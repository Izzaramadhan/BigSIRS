<?php

namespace Tests\Feature\Api\V1\Logistics;

use App\Models\Legacy\LegacyInvoice;
use App\Models\Legacy\LegacyStockLog;
use App\Models\User;
use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LegacyLogisticsCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $authUser;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        LegacyAccess::clearCache();

        // 1. Create lgs_faktur & lgs_faktur_detail
        DB::connection('legacy')->statement('
            CREATE TABLE lgs_faktur (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nomor VARCHAR(50) NOT NULL,
                id_supplier INTEGER NOT NULL,
                tanggal DATE NOT NULL,
                jumlah DOUBLE DEFAULT 0,
                diskon DOUBLE DEFAULT 0,
                ppn DOUBLE DEFAULT 0,
                total DOUBLE DEFAULT 0,
                lunas SMALLINT DEFAULT 0,
                jatuh_tempo DATE NULL,
                keterangan TEXT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                id_user INTEGER NOT NULL,
                status TINYINT DEFAULT 1,
                tanggal_lunas DATE NULL,
                jumlah_bayar DOUBLE NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE lgs_faktur_detail (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_lgs_faktur INTEGER NOT NULL,
                id_obat INTEGER NOT NULL,
                qty INTEGER NOT NULL,
                harga_beli DOUBLE NOT NULL,
                diskon TEXT NULL,
                ed DATE NOT NULL,
                batch VARCHAR(50) NOT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                id_user INTEGER NOT NULL,
                status TINYINT DEFAULT 1,
                qty_send INTEGER NULL,
                repackaged_status SMALLINT DEFAULT 0
            )
        ');

        // 2. Create lgs_log_stok
        DB::connection('legacy')->statement('
            CREATE TABLE lgs_log_stok (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_lgs_faktur_detail INTEGER NOT NULL,
                id_gudang INTEGER NOT NULL,
                qty INTEGER NOT NULL,
                tanggal_transaksi DATETIME NOT NULL,
                harga_jual DOUBLE NOT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                id_user INTEGER NOT NULL,
                status TINYINT DEFAULT 1
            )
        ');

        // 3. Create lgs_pengeluaran & lgs_pengeluaran_detail
        DB::connection('legacy')->statement('
            CREATE TABLE lgs_pengeluaran (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tanggal DATE NOT NULL,
                id_pegawai INTEGER NOT NULL,
                keperluan VARCHAR(255) NULL,
                status_lunas VARCHAR(20) NULL,
                kode_billing VARCHAR(50) NULL,
                cara_bayar VARCHAR(20) NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                status INTEGER DEFAULT 1,
                id_user INTEGER NOT NULL,
                pembeli TEXT NULL,
                flag VARCHAR(50) NULL,
                tanggal_bayar DATE NULL,
                bankjateng_transaction_id VARCHAR(20) NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE lgs_pengeluaran_detail (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_lgs_pengeluaran INTEGER NOT NULL,
                id_lgs_log_stok INTEGER NOT NULL,
                status_lunas VARCHAR(20) NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                id_user INTEGER NOT NULL,
                status INTEGER DEFAULT 1,
                jumlah FLOAT NULL,
                bankjateng_channel VARCHAR(20) NULL,
                bankjateng_device VARCHAR(20) NULL,
                bankjateng_noreff VARCHAR(20) NULL
            )
        ');

        // 4. Create lgs_mutasi & lgs_mutasi_detail
        DB::connection('legacy')->statement('
            CREATE TABLE lgs_mutasi (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_gudang_asal INTEGER NOT NULL,
                id_gudang_tujuan INTEGER NOT NULL,
                note VARCHAR(255) NOT NULL,
                tanggal DATE NOT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                id_user INTEGER NOT NULL,
                status TINYINT DEFAULT 1
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE lgs_mutasi_detail (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_mutasi INTEGER NOT NULL,
                id_lgs_faktur_detail INTEGER NOT NULL,
                qty INTEGER NOT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                id_user INTEGER NOT NULL,
                status TINYINT DEFAULT 1
            )
        ');

        // 5. Create lgs_stok_opname & lgs_stok_opname_detail
        DB::connection('legacy')->statement('
            CREATE TABLE lgs_stok_opname (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tanggal DATE NULL,
                id_gudang INTEGER NULL,
                id_user INTEGER NULL,
                status INTEGER DEFAULT 1,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                tanggal_pindah_stok DATE NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE lgs_stok_opname_detail (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_lgs_stok_opname INTEGER NULL,
                id_lgs_log_stok INTEGER NULL,
                stok_awal FLOAT NULL,
                pemasukan FLOAT NULL,
                pengeluaran FLOAT NULL,
                stok_akhir FLOAT NULL,
                selisih FLOAT NULL,
                fisik FLOAT NULL,
                id_user INTEGER NULL,
                status INTEGER DEFAULT 1,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        // 6. Master references
        DB::connection('legacy')->statement('
            CREATE TABLE ref_supplier (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(150) NOT NULL,
                alamat TEXT NULL,
                telepon VARCHAR(50) NULL,
                status TINYINT DEFAULT 1,
                deleted_at DATETIME NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE ref_gudang (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(150) NOT NULL,
                kode VARCHAR(50) NULL,
                status TINYINT DEFAULT 1,
                deleted_at DATETIME NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE ref_satuan_obat (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(50) NOT NULL,
                status TINYINT DEFAULT 1,
                deleted_at DATETIME NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE ref_obat (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode VARCHAR(50) NOT NULL,
                nama VARCHAR(150) NOT NULL,
                id_satuan INTEGER NULL,
                harga_beli DOUBLE DEFAULT 0,
                harga_jual DOUBLE DEFAULT 0,
                status TINYINT DEFAULT 1,
                deleted_at DATETIME NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE tbl_user (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username VARCHAR(50) NOT NULL,
                id_pegawai INTEGER NULL,
                status VARCHAR(1) DEFAULT "1",
                deleted_at DATETIME NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE master_person_index (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(150) NOT NULL,
                no_ktp VARCHAR(50) NULL,
                no_hp VARCHAR(50) NULL,
                status TINYINT DEFAULT 1,
                deleted_at DATETIME NULL
            )
        ');

        DB::connection('legacy')->statement('
            CREATE TABLE ref_pegawai (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_mpi INTEGER NULL,
                nip VARCHAR(50) NULL,
                nama VARCHAR(150) NULL,
                status TINYINT DEFAULT 1,
                deleted_at DATETIME NULL
            )
        ');

        // Seed master reference rows
        DB::connection('legacy')->table('master_person_index')->insert([
            'id' => 1,
            'nama' => 'Petugas Logistik',
            'no_ktp' => '3301010101010001',
            'no_hp' => '08123456789',
            'status' => 1,
        ]);

        DB::connection('legacy')->table('ref_pegawai')->insert([
            'id' => 1,
            'id_mpi' => 1,
            'nip' => 'PEG-001',
            'nama' => 'Petugas Logistik',
            'status' => 1,
        ]);

        DB::connection('legacy')->table('ref_supplier')->insert([
            'id' => 1,
            'nama' => 'PT Kimia Farma Trading',
            'alamat' => 'Jakarta Barat',
            'telepon' => '021-1234567',
            'status' => 1,
        ]);

        DB::connection('legacy')->table('ref_gudang')->insert([
            ['id' => 1, 'nama' => 'Gudang Utama', 'kode' => 'GU', 'status' => 1],
            ['id' => 2, 'nama' => 'Apotek Rawat Jalan', 'kode' => 'ARJ', 'status' => 1],
        ]);

        DB::connection('legacy')->table('ref_satuan_obat')->insert([
            'id' => 1,
            'nama' => 'Tablet',
            'status' => 1,
        ]);

        DB::connection('legacy')->table('ref_obat')->insert([
            ['id' => 1, 'kode' => 'OBT001', 'nama' => 'Paracetamol 500mg', 'id_satuan' => 1, 'harga_beli' => 500, 'harga_jual' => 700, 'status' => 1],
            ['id' => 2, 'kode' => 'OBT002', 'nama' => 'Amoxicillin 500mg', 'id_satuan' => 1, 'harga_beli' => 1000, 'harga_jual' => 1400, 'status' => 1],
        ]);

        DB::connection('legacy')->table('tbl_user')->insert([
            'id' => 101,
            'username' => 'admin.legacy',
            'id_pegawai' => 1,
            'status' => '1',
        ]);

        $this->authUser = User::factory()->create([
            'username' => 'admin.legacy',
            'email' => 'admin.legacy@example.com',
        ]);

        Sanctum::actingAs($this->authUser);
    }

    /**
     * Test 1: Direct CRUD for Invoices & Stock Log initialization.
     */
    public function test_can_create_invoice_and_initializes_stock_log(): void
    {
        $payload = [
            'invoice_number' => 'INV-LEGACY-001',
            'invoice_date' => '2026-11-09',
            'due_date' => '2026-12-09',
            'supplier_id' => 1,
            'warehouse_id' => 1,
            'status' => 'Belum Lunas',
            'items' => [
                [
                    'medicine_id' => 1,
                    'quantity' => 100,
                    'price' => 500,
                    'margin' => 0.28,
                    'batch_number' => 'BATCH-A1',
                    'expired_date' => '2028-12-31',
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/logistics/invoices', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.invoice_number', 'INV-LEGACY-001')
            ->assertJsonPath('data.status', 'Belum Lunas');

        // Verify written to legacy tables
        $this->assertDatabaseHas('lgs_faktur', [
            'nomor' => 'INV-LEGACY-001',
            'id_supplier' => 1,
            'total' => 50000,
            'lunas' => 0,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_faktur_detail', [
            'id_obat' => 1,
            'qty' => 100,
            'batch' => 'BATCH-A1',
        ], 'legacy');

        $this->assertDatabaseHas('lgs_log_stok', [
            'id_gudang' => 1,
            'qty' => 100,
        ], 'legacy');

        // Test listing & summary
        $indexResponse = $this->getJson('/api/v1/logistics/invoices');
        $indexResponse->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $summaryResponse = $this->getJson('/api/v1/logistics/invoices/summary');
        $summaryResponse->assertStatus(200)
            ->assertJsonPath('totalCount', 1)
            ->assertJsonPath('unpaidCount', 1);
    }

    /**
     * Test 2: Stock Opname direct update on lgs_log_stok.
     */
    public function test_can_read_and_update_stock_opname_directly(): void
    {
        // Seed an invoice detail and stock log
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 10,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 50,
            'harga_beli' => 500,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-SO',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 20,
            'id_lgs_faktur_detail' => 10,
            'id_gudang' => 1,
            'qty' => 50,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 700,
            'id_user' => 101,
            'status' => 1,
        ]);

        $listResponse = $this->getJson('/api/v1/logistics/stock-opnames');
        $listResponse->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $updateResponse = $this->putJson('/api/v1/logistics/stock-opnames/20', [
            'stock' => 45,
            'selling_price' => 750,
            'expiration_date' => '2029-01-01',
        ]);

        $updateResponse->assertStatus(200)
            ->assertJsonPath('data.stock', 45)
            ->assertJsonPath('data.selling_price', 750)
            ->assertJsonPath('message', 'Stok opname berhasil diperbarui.');

        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 20,
            'qty' => 45,
            'harga_jual' => 750,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_stok_opname', [
            'id_gudang' => 1,
            'status' => 3,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_stok_opname_detail', [
            'id_lgs_log_stok' => 20,
            'stok_awal' => 50,
            'pemasukan' => 0,
            'pengeluaran' => 5,
            'stok_akhir' => 45,
            'selisih' => -5,
            'fisik' => 45,
        ], 'legacy');

        // Empty expiration_date on legacy preserves existing faktur detail date (`ed` is NOT NULL)
        $emptyDateResponse = $this->patchJson('/api/v1/logistics/stock-opnames/20', [
            'stock' => 40,
            'selling_price' => 800,
            'expiration_date' => null,
        ]);

        $emptyDateResponse->assertStatus(200)
            ->assertJsonPath('data.stock', 40)
            ->assertJsonPath('data.selling_price', 800)
            ->assertJsonPath('data.expiration_date', '2029-01-01');

        $this->assertDatabaseHas('lgs_faktur_detail', [
            'id' => 10,
            'ed' => '2029-01-01',
        ], 'legacy');

        // Upward stock adjustment audit check (40 -> 58)
        $increaseResponse = $this->patchJson('/api/v1/logistics/stock-opnames/20', [
            'stock' => 58,
            'selling_price' => 850,
            'expiration_date' => '2029-01-01',
        ]);

        $increaseResponse->assertStatus(200)
            ->assertJsonPath('data.stock', 58);

        $this->assertDatabaseHas('lgs_stok_opname_detail', [
            'id_lgs_log_stok' => 20,
            'stok_awal' => 40,
            'pemasukan' => 18,
            'pengeluaran' => 0,
            'stok_akhir' => 58,
            'selisih' => 18,
            'fisik' => 58,
        ], 'legacy');
    }

    /**
     * Test 3: Goods Issue direct operation on lgs_pengeluaran and stock deduction.
     */
    public function test_can_create_and_cancel_goods_issue_directly(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 11,
            'id_lgs_faktur' => 1,
            'id_obat' => 2,
            'qty' => 100,
            'harga_beli' => 1000,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-GI',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 21,
            'id_lgs_faktur_detail' => 11,
            'id_gudang' => 1,
            'qty' => 100,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 1400,
            'id_user' => 101,
            'status' => 1,
        ]);

        // Check available stocks endpoint
        $stocksRes = $this->getJson('/api/v1/logistics/warehouses/1/available-stocks');
        $stocksRes->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Create finalized Goods Issue
        $payload = [
            'issue_date' => '2026-11-09',
            'warehouse_id' => 1,
            'purpose' => 'Barang Rusak',
            'notes' => 'Pecah saat pemindahan',
            'officer_id' => 1,
            'items' => [
                [
                    'medicine_id' => 2,
                    'warehouse_stock_id' => 21,
                    'quantity' => 10,
                ],
            ],
        ];

        $createRes = $this->postJson('/api/v1/logistics/goods-issues', $payload);
        $createRes->assertStatus(201)
            ->assertJsonPath('data.status', 'Selesai');

        $issueId = $createRes->json('data.id');

        // Stock in lgs_log_stok should be deducted from 100 to 90
        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 21,
            'qty' => 90,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_pengeluaran', [
            'id' => $issueId,
            'flag' => 'pengeluaran',
            'status' => 1,
        ], 'legacy');

        // Cancel Goods Issue -> Stock restored to 100
        $cancelRes = $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/cancel", [
            'reason' => 'Salah input',
        ]);
        $cancelRes->assertStatus(200)
            ->assertJsonPath('data.status', 'Dibatalkan');

        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 21,
            'qty' => 100,
        ], 'legacy');
    }

    public function test_legacy_goods_issue_distinguishes_draft_completed_and_preserves_old_cancelled_docs(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 13,
            'id_lgs_faktur' => 1,
            'id_obat' => 2,
            'qty' => 100,
            'harga_beli' => 1000,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-STAT-1',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 23,
            'id_lgs_faktur_detail' => 13,
            'id_gudang' => 1,
            'qty' => 100,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 1500,
            'id_user' => 101,
            'status' => 1,
        ]);

        // Historical legacy cancelled row (status = 0 without status_lunas)
        $oldCancelledId = DB::connection('legacy')->table('lgs_pengeluaran')->insertGetId([
            'tanggal' => '2026-10-01 08:00:00',
            'id_pegawai' => 1,
            'keperluan' => 'Dokumen Batal Lama',
            'flag' => 'pengeluaran',
            'status' => 0,
            'status_lunas' => null,
            'id_user' => 101,
        ]);

        // Create Draft via API with items -> must NOT become Dibatalkan and must NOT deduct stock
        $draftRes = $this->postJson('/api/v1/logistics/goods-issues', [
            'issue_date' => '2026-11-10',
            'warehouse_id' => 1,
            'purpose' => 'Kebutuhan Internal',
            'notes' => 'Draft Baru',
            'officer_id' => 1,
            'is_draft' => true,
            'items' => [
                [
                    'medicine_id' => 2,
                    'warehouse_stock_id' => 23,
                    'quantity' => 12,
                ],
            ],
        ]);
        $draftRes->assertStatus(201)
            ->assertJsonPath('data.status', 'Draft')
            ->assertJsonPath('data.statusCode', 'draft');

        $draftId = $draftRes->json('data.id');

        // Header-only creation without items also defaults to Draft
        $headerDraftRes = $this->postJson('/api/v1/logistics/goods-issues', [
            'issue_date' => '2026-11-10',
            'officer_id' => 1,
            'notes' => 'Header Tanpa Item',
        ]);
        $headerDraftRes->assertStatus(201)
            ->assertJsonPath('data.status', 'Draft');

        // Stock must remain untouched for Draft
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 23, 'qty' => 100], 'legacy');

        // Filtering distinguishes Draft vs historical Dibatalkan
        $draftList = $this->getJson('/api/v1/logistics/goods-issues?status=draft');
        $draftList->assertStatus(200);
        $draftIds = collect($draftList->json('data'))->pluck('id')->all();
        $this->assertContains($draftId, $draftIds);
        $this->assertNotContains($oldCancelledId, $draftIds);

        $cancelledList = $this->getJson('/api/v1/logistics/goods-issues?status=cancelled');
        $cancelledList->assertStatus(200);
        $cancelledIds = collect($cancelledList->json('data'))->pluck('id')->all();
        $this->assertContains($oldCancelledId, $cancelledIds);
        $this->assertNotContains($draftId, $cancelledIds);
        $oldCancelledRow = collect($cancelledList->json('data'))->firstWhere('id', $oldCancelledId);
        $this->assertSame('Dibatalkan', $oldCancelledRow['status']);

        $summaryRes = $this->getJson('/api/v1/logistics/goods-issues/summary');
        $summaryRes->assertStatus(200)
            ->assertJsonPath('data.total_draft_issues', 2)
            ->assertJsonPath('data.total_cancelled_issues', 1)
            ->assertJsonPath('data.total_completed_issues', 0);
    }

    public function test_legacy_goods_issue_partial_failure_rolls_back_atomically_on_store_and_finalize(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 14,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 100,
                'harga_beli' => 500,
                'ed' => '2028-12-31',
                'batch' => 'BATCH-ROLL-1',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 15,
                'id_lgs_faktur' => 1,
                'id_obat' => 2,
                'qty' => 10,
                'harga_beli' => 800,
                'ed' => '2028-12-31',
                'batch' => 'BATCH-ROLL-2',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 24,
                'id_lgs_faktur_detail' => 14,
                'id_gudang' => 1,
                'qty' => 100,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 700,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 25,
                'id_lgs_faktur_detail' => 15,
                'id_gudang' => 1,
                'qty' => 5,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 1100,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        // Direct store finalized with valid item 1 and insufficient item 2 -> 422 + full rollback
        $failStore = $this->postJson('/api/v1/logistics/goods-issues', [
            'issue_date' => '2026-11-10',
            'warehouse_id' => 1,
            'purpose' => 'Kebutuhan Internal',
            'officer_id' => 1,
            'items' => [
                ['medicine_id' => 1, 'warehouse_stock_id' => 24, 'quantity' => 15],
                ['medicine_id' => 2, 'warehouse_stock_id' => 25, 'quantity' => 50],
            ],
        ]);
        $failStore->assertStatus(422);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 24, 'qty' => 100], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 25, 'qty' => 5], 'legacy');
        $this->assertSame(0, DB::connection('legacy')->table('lgs_pengeluaran')->where('flag', 'pengeluaran')->count());

        // Create Draft header + add both valid items (item 2 fits qty 5)
        $draftRes = $this->postJson('/api/v1/logistics/goods-issues', [
            'issue_date' => '2026-11-10',
            'officer_id' => 1,
            'notes' => 'Draft Rollback',
        ]);
        $draftId = $draftRes->json('data.id');

        $this->postJson("/api/v1/logistics/goods-issues/{$draftId}/items", [
            'warehouse_id' => 1,
            'warehouse_stock_id' => 24,
            'medicine_id' => 1,
            'quantity' => 15,
        ])->assertStatus(201);

        $this->postJson("/api/v1/logistics/goods-issues/{$draftId}/items", [
            'warehouse_id' => 1,
            'warehouse_stock_id' => 25,
            'medicine_id' => 2,
            'quantity' => 5,
        ])->assertStatus(201);

        // Shrink stock 25 concurrently before finalization
        DB::connection('legacy')->table('lgs_log_stok')->where('id', 25)->update(['qty' => 2]);

        $failFinalize = $this->postJson("/api/v1/logistics/goods-issues/{$draftId}/finalize");
        $failFinalize->assertStatus(422);

        // Stock 24 must NOT be deducted and doc remains Draft
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 24, 'qty' => 100], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 25, 'qty' => 2], 'legacy');
        $this->getJson("/api/v1/logistics/goods-issues/{$draftId}")
            ->assertJsonPath('data.status', 'Draft');
    }

    public function test_legacy_goods_issue_guards_status_actions_and_prevents_double_deduction_or_restore(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 16,
                'id_lgs_faktur' => 1,
                'id_obat' => 2,
                'qty' => 50,
                'harga_beli' => 1000,
                'ed' => '2028-12-31',
                'batch' => 'BATCH-G1',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 17,
                'id_lgs_faktur' => 1,
                'id_obat' => 2,
                'qty' => 50,
                'harga_beli' => 1000,
                'ed' => '2023-01-01',
                'batch' => 'BATCH-EXP',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 26,
                'id_lgs_faktur_detail' => 16,
                'id_gudang' => 1,
                'qty' => 50,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 1500,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 27,
                'id_lgs_faktur_detail' => 17,
                'id_gudang' => 2,
                'qty' => 20,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 1500,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        $draftRes = $this->postJson('/api/v1/logistics/goods-issues', [
            'issue_date' => '2026-11-10',
            'officer_id' => 1,
            'notes' => 'Uji Guard',
        ]);
        $issueId = $draftRes->json('data.id');

        // Empty Draft cannot be finalized
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/finalize")->assertStatus(422);

        // Wrong warehouse stock or expired batch rejected with 422
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/items", [
            'warehouse_id' => 1,
            'warehouse_stock_id' => 27,
            'medicine_id' => 2,
            'quantity' => 5,
        ])->assertStatus(422);

        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/items", [
            'warehouse_id' => 2,
            'warehouse_stock_id' => 27,
            'medicine_id' => 2,
            'quantity' => 5,
        ])->assertStatus(422);

        // Wrong medicine rejected with 422
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/items", [
            'warehouse_id' => 1,
            'warehouse_stock_id' => 26,
            'medicine_id' => 1,
            'quantity' => 5,
        ])->assertStatus(422);

        // Add valid item to Draft -> stock untouched until finalization
        $addItem = $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/items", [
            'warehouse_id' => 1,
            'warehouse_stock_id' => 26,
            'medicine_id' => 2,
            'quantity' => 10,
        ]);
        $addItem->assertStatus(201);
        $itemId = $addItem->json('data.id');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 50], 'legacy');

        // Finalize Draft -> deducts stock once (50 -> 40)
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/finalize")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'Selesai');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 40], 'legacy');

        // Completed document blocks duplicate finalize, edit header, delete, and item add/edit/delete
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/finalize")->assertStatus(403);
        $this->putJson("/api/v1/logistics/goods-issues/{$issueId}", ['notes' => 'Ubah'])->assertStatus(403);
        $this->deleteJson("/api/v1/logistics/goods-issues/{$issueId}")->assertStatus(403);
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/items", [
            'warehouse_id' => 1,
            'warehouse_stock_id' => 26,
            'medicine_id' => 2,
            'quantity' => 1,
        ])->assertStatus(403);
        $this->putJson("/api/v1/logistics/goods-issues/{$issueId}/items/{$itemId}", ['quantity' => 5])->assertStatus(403);
        $this->deleteJson("/api/v1/logistics/goods-issues/{$issueId}/items/{$itemId}")->assertStatus(403);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 40], 'legacy');

        // Cancel completed doc -> restores stock once (40 -> 50)
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/cancel", ['reason' => 'Batal final'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'Dibatalkan');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 50], 'legacy');

        // Cancelled document blocks repeat cancel, finalize, edit, delete, and item mutations
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/cancel", ['reason' => 'Ulangi'])->assertStatus(403);
        $this->postJson("/api/v1/logistics/goods-issues/{$issueId}/finalize")->assertStatus(403);
        $this->deleteJson("/api/v1/logistics/goods-issues/{$issueId}")->assertStatus(403);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 50], 'legacy');

        // Cancelling a Draft must NOT increase/restore stock
        $draftToCancel = $this->postJson('/api/v1/logistics/goods-issues', [
            'issue_date' => '2026-11-10',
            'warehouse_id' => 1,
            'officer_id' => 1,
            'is_draft' => true,
            'items' => [
                ['medicine_id' => 2, 'warehouse_stock_id' => 26, 'quantity' => 10],
            ],
        ]);
        $draftToCancel->assertStatus(201)->assertJsonPath('data.status', 'Draft');
        $draftCancelId = $draftToCancel->json('data.id');

        $this->postJson("/api/v1/logistics/goods-issues/{$draftCancelId}/cancel", ['reason' => 'Batal draft'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'Dibatalkan');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 50], 'legacy');

        // Draft deletion is allowed cleanly
        $draftToDelete = $this->postJson('/api/v1/logistics/goods-issues', [
            'issue_date' => '2026-11-10',
            'officer_id' => 1,
            'notes' => 'Draft Hapus',
        ]);
        $draftDeleteId = $draftToDelete->json('data.id');
        $this->deleteJson("/api/v1/logistics/goods-issues/{$draftDeleteId}")->assertStatus(200);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 50], 'legacy');
    }

    /**
     * Test 4: POS OTC Sale direct operation on lgs_pengeluaran with flag apotek_bebas.
     */
    public function test_can_create_and_cancel_pos_sale_directly(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 12,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 50,
            'harga_beli' => 500,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-POS',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 22,
            'id_lgs_faktur_detail' => 12,
            'id_gudang' => 1,
            'qty' => 50,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 700,
            'id_user' => 101,
            'status' => 1,
        ]);

        $payload = [
            'transaction_date' => '2026-11-09',
            'customer_name' => 'Budi Sudarsono',
            'payment_method' => 'Tunai',
            'items' => [
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 22,
                    'quantity' => 5,
                ],
            ],
        ];

        $createRes = $this->postJson('/api/v1/logistics/pos-sales', $payload);
        $createRes->assertStatus(201)
            ->assertJsonPath('data.customer_name', 'Budi Sudarsono');

        $saleId = $createRes->json('data.id');

        // Stock in lgs_log_stok deducted from 50 to 45
        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 22,
            'qty' => 45,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_pengeluaran', [
            'id' => $saleId,
            'flag' => 'apotek_bebas',
            'status' => 1,
        ], 'legacy');

        // Cancel sale
        $cancelRes = $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/cancel", [
            'reason' => 'Retur pasien',
        ]);
        $cancelRes->assertStatus(200);

        // Stock restored to 50
        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 22,
            'qty' => 50,
        ], 'legacy');
    }

    public function test_pos_sale_cancel_then_repeat_cancel_and_delete_restores_legacy_stock_exactly_once(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 14,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 60,
            'harga_beli' => 500,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-REPEAT-CANCEL',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 24,
            'id_lgs_faktur_detail' => 14,
            'id_gudang' => 1,
            'qty' => 60,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 700,
            'id_user' => 101,
            'status' => 1,
        ]);

        $createRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-09',
            'customer_name' => 'Pasien Repeat Cancel',
            'items' => [
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 24,
                    'quantity' => 7,
                ],
            ],
        ]);
        $createRes->assertStatus(201);
        $saleId = $createRes->json('data.id');

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 24, 'qty' => 53], 'legacy');

        // First cancel restores stock once (53 -> 60)
        $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/cancel", [
            'reason' => 'Pembatalan pertama',
        ])->assertStatus(200);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 24, 'qty' => 60], 'legacy');

        // Repeated cancel must fail (403) and NOT restore again
        $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/cancel", [
            'reason' => 'Pembatalan ulang',
        ])->assertStatus(403);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 24, 'qty' => 60], 'legacy');

        // Mutating detail on cancelled header must also be blocked (403)
        $detailId = DB::connection('legacy')
            ->table('lgs_pengeluaran_detail')
            ->where('id_lgs_pengeluaran', $saleId)
            ->value('id');
        $this->deleteJson("/api/v1/logistics/pos-sales/{$saleId}/items/{$detailId}")
            ->assertStatus(403);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 24, 'qty' => 60], 'legacy');

        // Deleting an already cancelled sale must NOT double-restore stock (remains 60)
        $this->deleteJson("/api/v1/logistics/pos-sales/{$saleId}")
            ->assertStatus(200);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 24, 'qty' => 60], 'legacy');
    }

    public function test_pos_sale_destroy_then_repeat_destroy_and_cancel_restores_legacy_stock_exactly_once(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 15,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 40,
            'harga_beli' => 500,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-REPEAT-DEL',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 25,
            'id_lgs_faktur_detail' => 15,
            'id_gudang' => 1,
            'qty' => 40,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 700,
            'id_user' => 101,
            'status' => 1,
        ]);

        $createRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-09',
            'customer_name' => 'Pasien Repeat Delete',
            'items' => [
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 25,
                    'quantity' => 6,
                ],
            ],
        ]);
        $createRes->assertStatus(201);
        $saleId = $createRes->json('data.id');

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 25, 'qty' => 34], 'legacy');

        // First delete restores stock once (34 -> 40)
        $this->deleteJson("/api/v1/logistics/pos-sales/{$saleId}")->assertStatus(200);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 25, 'qty' => 40], 'legacy');

        // Repeated delete returns 404 and leaves stock untouched
        $this->deleteJson("/api/v1/logistics/pos-sales/{$saleId}")->assertStatus(404);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 25, 'qty' => 40], 'legacy');

        // Subsequent cancel on deleted sale returns 404 and leaves stock untouched
        $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/cancel", [
            'reason' => 'Coba cancel setelah hapus',
        ])->assertStatus(404);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 25, 'qty' => 40], 'legacy');
    }

    public function test_pos_sale_legacy_draft_destroy_or_add_item_restores_stock_accurately(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 16,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 30,
            'harga_beli' => 500,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-LEGACY-DRAFT',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 26,
            'id_lgs_faktur_detail' => 16,
            'id_gudang' => 1,
            'qty' => 30,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 700,
            'id_user' => 101,
            'status' => 1,
        ]);

        // Undeducted draft creation keeps stock at 30
        $draftRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-09',
            'customer_name' => 'Pasien Draft Legacy',
            'isDraft' => true,
            'items' => [
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 26,
                    'quantity' => 5,
                ],
            ],
        ]);
        $draftRes->assertStatus(201)
            ->assertJsonPath('data.status', 'Draft');
        $draftId = $draftRes->json('data.id');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 30], 'legacy');

        // Add deducted detail item (30 -> 26)
        $this->postJson("/api/v1/logistics/pos-sales/{$draftId}/items", [
            'medicine_id' => 1,
            'warehouse_id' => 1,
            'warehouse_stock_id' => 26,
            'quantity' => 4,
            'price' => 700,
        ])->assertStatus(201);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 26], 'legacy');

        // Delete sale: only the deducted item (+4) is restored -> 30 (NOT +9!)
        $this->deleteJson("/api/v1/logistics/pos-sales/{$draftId}")->assertStatus(200);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 26, 'qty' => 30], 'legacy');
    }

    /**
     * Test 4d: Legacy POS sale rejects insufficient stock with 422 without altering stock or creating a document.
     */
    public function test_pos_sale_legacy_rejects_excess_quantity_with_422_and_creates_no_document(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 130,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 50,
            'harga_beli' => 10000,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-POS-50',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 230,
            'id_lgs_faktur_detail' => 130,
            'id_gudang' => 1,
            'qty' => 50,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 15000,
            'id_user' => 101,
            'status' => 1,
        ]);

        $response = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-10',
            'customer_name' => 'Pembeli Gagal',
            'payment_method' => 'Tunai',
            'is_draft' => false,
            'items' => [
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 230,
                    'quantity' => 60,
                    'price' => 15000,
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 230, 'qty' => 50], 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran', 0, 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran_detail', 0, 'legacy');
    }

    /**
     * Test 4e: Legacy POS sale rolls back entire transaction and honors exact selected stock row when second item fails.
     */
    public function test_pos_sale_legacy_multi_item_partial_failure_rolls_back_atomically(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 131,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 50,
                'harga_beli' => 10000,
                'ed' => '2028-12-31',
                'batch' => 'POS-OK',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 132,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 20,
                'harga_beli' => 10000,
                'ed' => '2028-12-31',
                'batch' => 'POS-SHORT',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 133,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 100,
                'harga_beli' => 10000,
                'ed' => '2029-12-31',
                'batch' => 'POS-OTHER',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 231,
                'id_lgs_faktur_detail' => 131,
                'id_gudang' => 1,
                'qty' => 50,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 232,
                'id_lgs_faktur_detail' => 132,
                'id_gudang' => 1,
                'qty' => 20,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 233,
                'id_lgs_faktur_detail' => 133,
                'id_gudang' => 1,
                'qty' => 100,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        $response = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-10',
            'customer_name' => 'Pembeli Parsial',
            'payment_method' => 'Tunai',
            'is_draft' => false,
            'items' => [
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 231,
                    'quantity' => 10,
                    'price' => 15000,
                ],
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 232,
                    'quantity' => 30,
                    'price' => 15000,
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.quantity']);

        // First item deduction must roll back cleanly, and unrelated batch is never substituted
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 231, 'qty' => 50], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 232, 'qty' => 20], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 233, 'qty' => 100], 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran', 0, 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran_detail', 0, 'legacy');
    }

    /**
     * Test 4f: Legacy POS addItem/updateItem enforce selected stock row balance and cancellation restores stock once.
     */
    public function test_pos_sale_legacy_add_item_and_update_item_enforce_stock_and_cancel_restores_once(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 134,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 15,
                'harga_beli' => 10000,
                'ed' => '2028-12-31',
                'batch' => 'ADD-A',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 135,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 100,
                'harga_beli' => 10000,
                'ed' => '2029-12-31',
                'batch' => 'ADD-B',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 234,
                'id_lgs_faktur_detail' => 134,
                'id_gudang' => 1,
                'qty' => 15,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 235,
                'id_lgs_faktur_detail' => 135,
                'id_gudang' => 1,
                'qty' => 100,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        $saleRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-10',
            'customer_name' => 'Pembeli Detail',
            'payment_method' => 'Tunai',
            'is_draft' => false,
            'items' => [
                [
                    'medicine_id' => 1,
                    'stock_id' => 234,
                    'quantity' => 5,
                    'price' => 15000,
                ],
            ],
        ])->assertStatus(201);

        $saleId = $saleRes->json('data.id');
        $detailId = $saleRes->json('data.items.0.id');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 234, 'qty' => 10], 'legacy');

        // addItem exceeding selected stock row (12 > 10 remaining on row 234) fails with 422
        $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/items", [
            'medicine_id' => 1,
            'warehouse_id' => 1,
            'stock_id' => 234,
            'quantity' => 12,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 234, 'qty' => 10], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 235, 'qty' => 100], 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran_detail', 1, 'legacy');

        // updateItem increasing qty past remaining stock (from 5 to 20 -> diff 15 > 10) fails with 422
        $this->putJson("/api/v1/logistics/pos-sales/{$saleId}/items/{$detailId}", [
            'quantity' => 20,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 234, 'qty' => 10], 'legacy');
        $this->assertDatabaseHas('lgs_pengeluaran_detail', ['id' => $detailId, 'jumlah' => 5], 'legacy');

        // updateItem within remaining stock succeeds and deducts exact delta (5 -> 8 => 10 - 3 = 7)
        $this->putJson("/api/v1/logistics/pos-sales/{$saleId}/items/{$detailId}", [
            'quantity' => 8,
        ])->assertStatus(200);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 234, 'qty' => 7], 'legacy');
        $this->assertDatabaseHas('lgs_pengeluaran_detail', ['id' => $detailId, 'jumlah' => 8], 'legacy');

        // Valid cancel restores exact quantity once (7 + 8 = 15); repeat cancel returns 403
        $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/cancel", ['reason' => 'Batal uji'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'Dibatalkan');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 234, 'qty' => 15], 'legacy');

        $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/cancel", ['reason' => 'Batal ulang'])
            ->assertStatus(403);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 234, 'qty' => 15], 'legacy');
    }

    /**
     * Test 4g: Legacy POS draft validates cumulative stock and finalization deducts stock cleanly once.
     */
    public function test_pos_sale_legacy_draft_finalize_validates_and_restores_stock_cleanly(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 136,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 10,
            'harga_beli' => 10000,
            'ed' => '2028-12-31',
            'batch' => 'DRAFT-CHK',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 236,
            'id_lgs_faktur_detail' => 136,
            'id_gudang' => 1,
            'qty' => 10,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 15000,
            'id_user' => 101,
            'status' => 1,
        ]);

        // Cumulative reservation across two items sharing the same draft stock row fails if total > 10
        $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-10',
            'customer_name' => 'Draft Over',
            'is_draft' => true,
            'items' => [
                ['medicine_id' => 1, 'warehouse_stock_id' => 236, 'quantity' => 6],
                ['medicine_id' => 1, 'warehouse_stock_id' => 236, 'quantity' => 6],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.quantity']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 236, 'qty' => 10], 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran', 0, 'legacy');

        // Valid draft keeps stock untouched until finalized
        $draftRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-10',
            'customer_name' => 'Draft Valid',
            'is_draft' => true,
            'items' => [
                ['medicine_id' => 1, 'warehouse_stock_id' => 236, 'quantity' => 6],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'Draft');

        $draftId = $draftRes->json('data.id');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 236, 'qty' => 10], 'legacy');

        // Drop stock below drafted quantity -> finalization fails with 422 without changing stock or status
        DB::connection('legacy')->table('lgs_log_stok')->where('id', 236)->update(['qty' => 4]);

        $this->putJson("/api/v1/logistics/pos-sales/{$draftId}", [
            'is_draft' => false,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 236, 'qty' => 4], 'legacy');
        $this->assertDatabaseHas('lgs_pengeluaran', ['id' => $draftId, 'status_lunas' => 'belum bayar'], 'legacy');

        // Replenish stock -> finalize deducts once; cancel restores once
        DB::connection('legacy')->table('lgs_log_stok')->where('id', 236)->update(['qty' => 10]);

        $this->putJson("/api/v1/logistics/pos-sales/{$draftId}", [
            'is_draft' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'Lunas');

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 236, 'qty' => 4], 'legacy');

        $this->postJson("/api/v1/logistics/pos-sales/{$draftId}/cancel", ['reason' => 'Batal draft final'])
            ->assertStatus(200);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 236, 'qty' => 10], 'legacy');
    }

    /**
     * Test 4h: Legacy POS search filters by transaction date and saving/adding/updating rejects expired batches with 422.
     */
    public function test_pos_sale_legacy_rejects_expired_batch_and_available_stocks_filters_by_transaction_date(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 137,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 50,
                'harga_beli' => 10000,
                'ed' => '2026-10-31',
                'batch' => 'EXP-OLD',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 138,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 10,
                'harga_beli' => 10000,
                'ed' => '2027-05-01',
                'batch' => 'VALID-NEW',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 237,
                'id_lgs_faktur_detail' => 137,
                'id_gudang' => 1,
                'qty' => 50,
                'tanggal_transaksi' => '2026-10-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 238,
                'id_lgs_faktur_detail' => 138,
                'id_gudang' => 1,
                'qty' => 10,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        // Unified search contract filters out batch expired before issue_date
        $searchRes = $this->getJson('/api/v1/logistics/warehouses/1/available-stocks?issue_date=2026-11-30');
        $searchRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.stock_id', 238)
            ->assertJsonPath('data.0.batch_number', 'VALID-NEW');

        // Direct store with expired stock row must return 422 and leave stock at 50
        $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-30',
            'customer_name' => 'Pembeli Batch Kedaluwarsa',
            'payment_method' => 'Tunai',
            'is_draft' => false,
            'items' => [
                [
                    'medicine_id' => 1,
                    'warehouse_stock_id' => 237,
                    'quantity' => 1,
                    'price' => 15000,
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.warehouse_stock_id']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 237, 'qty' => 50], 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran', 0, 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran_detail', 0, 'legacy');

        // Multi-item sale where second item is expired rolls back first valid deduction atomically
        $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-30',
            'customer_name' => 'Pembeli Parsial Kedaluwarsa',
            'is_draft' => false,
            'items' => [
                ['medicine_id' => 1, 'warehouse_stock_id' => 238, 'quantity' => 2],
                ['medicine_id' => 1, 'warehouse_stock_id' => 237, 'quantity' => 1],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.warehouse_stock_id']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 238, 'qty' => 10], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 237, 'qty' => 50], 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran', 0, 'legacy');

        // Header creation + addItem with expired stock returns 422 without deducting stock 237
        $headerRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-30',
            'customer_name' => 'Header UI',
            'is_draft' => false,
        ])->assertStatus(201);
        $saleId = $headerRes->json('data.id');

        $this->postJson("/api/v1/logistics/pos-sales/{$saleId}/items", [
            'medicine_id' => 1,
            'warehouse_id' => 1,
            'warehouse_stock_id' => 237,
            'quantity' => 1,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['warehouse_stock_id']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 237, 'qty' => 50], 'legacy');
        $this->assertDatabaseCount('lgs_pengeluaran_detail', 0, 'legacy');

        // Draft on valid future ed cannot be finalized past ed date
        $draftRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2027-01-01',
            'customer_name' => 'Draft Masa Depan',
            'is_draft' => true,
            'items' => [
                ['medicine_id' => 1, 'warehouse_stock_id' => 238, 'quantity' => 2],
            ],
        ])->assertStatus(201);
        $draftId = $draftRes->json('data.id');

        $this->putJson("/api/v1/logistics/pos-sales/{$draftId}", [
            'transaction_date' => '2027-06-01',
            'is_draft' => false,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['warehouse_stock_id']);
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 238, 'qty' => 10], 'legacy');

        // Auto-resolve by medicine_id without stock_id picks valid batch 238 over higher-qty expired batch 237
        $autoSaleRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-30',
            'customer_name' => 'Auto FEFO Valid',
            'is_draft' => false,
            'items' => [
                ['medicine_id' => 1, 'warehouse_id' => 1, 'quantity' => 2],
            ],
        ])->assertStatus(201);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 237, 'qty' => 50], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 238, 'qty' => 8], 'legacy');

        // Updating item qty when transaction date exceeds batch expiry returns 422 and keeps stock at 8
        $autoSaleId = $autoSaleRes->json('data.id');
        $autoDetailId = $autoSaleRes->json('data.items.0.id');
        DB::connection('legacy')->table('lgs_pengeluaran')->where('id', $autoSaleId)->update(['tanggal' => '2027-06-01']);

        $this->putJson("/api/v1/logistics/pos-sales/{$autoSaleId}/items/{$autoDetailId}", [
            'quantity' => 4,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['warehouse_stock_id']);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 238, 'qty' => 8], 'legacy');
    }

    /**
     * Test 4i: Finalizing legacy POS draft validates expiry for already-deducted items without deducting stock twice.
     */
    public function test_pos_sale_legacy_draft_finalization_validates_expiry_for_already_deducted_items_without_double_deduction(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 139,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 5,
                'harga_beli' => 10000,
                'ed' => '2026-11-10',
                'batch' => 'NOV10-EXP',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 140,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 5,
                'harga_beli' => 10000,
                'ed' => '2026-12-31',
                'batch' => 'DEC31-OK',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 239,
                'id_lgs_faktur_detail' => 139,
                'id_gudang' => 1,
                'qty' => 5,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 240,
                'id_lgs_faktur_detail' => 140,
                'id_gudang' => 1,
                'qty' => 5,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 15000,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        // 1. Create Draft on Nov 9 with an undeducted future-valid item (qty 2 from stock 240)
        $draftRes = $this->postJson('/api/v1/logistics/pos-sales', [
            'transaction_date' => '2026-11-09',
            'customer_name' => 'Pasien Repro Draft',
            'is_draft' => true,
            'items' => [
                ['medicine_id' => 1, 'warehouse_stock_id' => 240, 'quantity' => 2],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'Draft');
        $draftId = $draftRes->json('data.id');

        // 2. Add full remaining stock (5) of Nov 10-expiring batch while draft is dated Nov 9 -> deducts 5 -> 0
        $this->postJson("/api/v1/logistics/pos-sales/{$draftId}/items", [
            'medicine_id' => 1,
            'warehouse_id' => 1,
            'warehouse_stock_id' => 239,
            'quantity' => 5,
        ])->assertStatus(201);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 239, 'qty' => 0], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 240, 'qty' => 5], 'legacy');

        // 3. Updating draft date alone to Nov 11 (past Nov 10 expiry) rejects with 422 and keeps draft date Nov 9
        $this->putJson("/api/v1/logistics/pos-sales/{$draftId}", [
            'transaction_date' => '2026-11-11',
            'is_draft' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['warehouse_stock_id']);

        $this->assertDatabaseHas('lgs_pengeluaran', [
            'id' => $draftId,
            'tanggal' => '2026-11-09',
            'status_lunas' => 'belum bayar',
        ], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 239, 'qty' => 0], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 240, 'qty' => 5], 'legacy');

        // 4. Finalizing draft on Nov 11 (past Nov 10 expiry of already-deducted item) rejects with 422 & atomic rollback
        $this->putJson("/api/v1/logistics/pos-sales/{$draftId}", [
            'transaction_date' => '2026-11-11',
            'is_draft' => false,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['warehouse_stock_id']);

        $this->assertDatabaseHas('lgs_pengeluaran', [
            'id' => $draftId,
            'tanggal' => '2026-11-09',
            'status_lunas' => 'belum bayar',
        ], 'legacy');
        // Neither double-deducted (< 0) nor falsely deducted undeducted item (240 still 5)
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 239, 'qty' => 0], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 240, 'qty' => 5], 'legacy');

        // 5. Finalizing on valid Nov 10 date succeeds even though already-deducted stock 239 has remaining qty 0;
        //    already-deducted item 239 stays 0 (no double deduction), undeducted item 240 deducts 2 once (5 -> 3).
        $this->putJson("/api/v1/logistics/pos-sales/{$draftId}", [
            'transaction_date' => '2026-11-10',
            'is_draft' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'Lunas');

        $this->assertDatabaseHas('lgs_pengeluaran', [
            'id' => $draftId,
            'tanggal' => '2026-11-10',
            'status_lunas' => 'sudah bayar',
        ], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 239, 'qty' => 0], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 240, 'qty' => 3], 'legacy');

        // 6. Cancelling finalized sale restores each batch exactly once (239 -> 5, 240 -> 5)
        $this->postJson("/api/v1/logistics/pos-sales/{$draftId}/cancel", [
            'reason' => 'Uji pembatalan pasca finalisasi',
        ])->assertStatus(200);

        $this->assertDatabaseHas('lgs_log_stok', ['id' => 239, 'qty' => 5], 'legacy');
        $this->assertDatabaseHas('lgs_log_stok', ['id' => 240, 'qty' => 5], 'legacy');
    }

    /**
     * Test 5: Stock Mutation direct operation on lgs_mutasi and lgs_log_stok.
     */
    public function test_can_create_stock_mutation_directly(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            'id' => 13,
            'id_lgs_faktur' => 1,
            'id_obat' => 1,
            'qty' => 80,
            'harga_beli' => 500,
            'ed' => '2028-12-31',
            'batch' => 'BATCH-MUT',
            'id_user' => 101,
            'status' => 1,
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            'id' => 23,
            'id_lgs_faktur_detail' => 13,
            'id_gudang' => 1, // Gudang Utama
            'qty' => 80,
            'tanggal_transaksi' => '2026-11-01 10:00:00',
            'harga_jual' => 700,
            'id_user' => 101,
            'status' => 1,
        ]);

        $payload = [
            'source_warehouse_id' => 1,
            'target_warehouse_id' => 2,
            'mutation_date' => '2026-11-09',
            'notes' => 'Mutasi ke apotek',
            'items' => [
                [
                    'medicine_id' => 1,
                    'quantity' => 30,
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/logistics/mutations', $payload);
        $response->assertStatus(201);

        // Source warehouse stock reduced from 80 to 50
        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 23,
            'id_gudang' => 1,
            'qty' => 50,
        ], 'legacy');

        // Target warehouse stock created with 30
        $this->assertDatabaseHas('lgs_log_stok', [
            'id_gudang' => 2,
            'id_lgs_faktur_detail' => 13,
            'qty' => 30,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_mutasi', [
            'id_gudang_asal' => 1,
            'id_gudang_tujuan' => 2,
            'note' => 'Mutasi ke apotek',
            'status' => 1,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_mutasi_detail', [
            'id_lgs_faktur_detail' => 13,
            'qty' => 30,
        ], 'legacy');
    }

    public function test_legacy_stock_mutation_rejects_missing_or_zero_stock_with_422(): void
    {
        $payload = [
            'source_warehouse_id' => 1,
            'target_warehouse_id' => 2,
            'mutation_date' => '2026-11-09',
            'notes' => 'Uji stok kosong legacy',
            'items' => [
                [
                    'medicine_id' => 2,
                    'quantity' => 5,
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/logistics/mutations', $payload);
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity']);

        $this->assertEquals(0, DB::connection('legacy')->table('lgs_mutasi')->count());
        $this->assertEquals(0, DB::connection('legacy')->table('lgs_mutasi_detail')->count());
        $this->assertEquals(0, DB::connection('legacy')->table('lgs_log_stok')->count());
    }

    public function test_legacy_stock_mutation_rolls_back_entire_transaction_when_second_item_is_short(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 13,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 80,
                'harga_beli' => 500,
                'ed' => '2028-12-31',
                'batch' => 'BATCH-ROLL-1',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 14,
                'id_lgs_faktur' => 1,
                'id_obat' => 2,
                'qty' => 5,
                'harga_beli' => 1000,
                'ed' => '2028-12-31',
                'batch' => 'BATCH-ROLL-2',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 23,
                'id_lgs_faktur_detail' => 13,
                'id_gudang' => 1,
                'qty' => 80,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 700,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 24,
                'id_lgs_faktur_detail' => 14,
                'id_gudang' => 1,
                'qty' => 5,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 1400,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        $payload = [
            'source_warehouse_id' => 1,
            'target_warehouse_id' => 2,
            'mutation_date' => '2026-11-09',
            'notes' => 'Uji rollback sebagian gagal',
            'items' => [
                [
                    'warehouse_stock_id' => 23,
                    'medicine_id' => 1,
                    'batch_number' => 'BATCH-ROLL-1',
                    'quantity' => 30,
                ],
                [
                    'warehouse_stock_id' => 24,
                    'medicine_id' => 2,
                    'batch_number' => 'BATCH-ROLL-2',
                    'quantity' => 20,
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/logistics/mutations', $payload);
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.quantity']);

        // Source balances remain untouched
        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 23,
            'id_gudang' => 1,
            'qty' => 80,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 24,
            'id_gudang' => 1,
            'qty' => 5,
        ], 'legacy');

        // Target warehouse received nothing, and no mutation header/detail persisted
        $this->assertEquals(0, DB::connection('legacy')->table('lgs_log_stok')->where('id_gudang', 2)->count());
        $this->assertEquals(0, DB::connection('legacy')->table('lgs_mutasi')->count());
        $this->assertEquals(0, DB::connection('legacy')->table('lgs_mutasi_detail')->count());
    }

    public function test_legacy_stock_mutation_honors_batch_number_with_two_batches_in_source_warehouse(): void
    {
        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 15,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 40,
                'harga_beli' => 500,
                'ed' => '2027-06-30',
                'batch' => 'BATCH-ONE',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 16,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 60,
                'harga_beli' => 520,
                'ed' => '2028-06-30',
                'batch' => 'BATCH-TWO',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_log_stok')->insert([
            [
                'id' => 25,
                'id_lgs_faktur_detail' => 15,
                'id_gudang' => 1,
                'qty' => 40,
                'tanggal_transaksi' => '2026-11-01 10:00:00',
                'harga_jual' => 700,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 26,
                'id_lgs_faktur_detail' => 16,
                'id_gudang' => 1,
                'qty' => 60,
                'tanggal_transaksi' => '2026-11-02 10:00:00',
                'harga_jual' => 750,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        // Warehouse stocks endpoint should expose both batches individually
        $stocksRes = $this->getJson('/api/v1/logistics/warehouse-stocks?warehouse_id=1&all=1');
        $stocksRes->assertStatus(200);
        $this->assertCount(2, $stocksRes->json('data'));

        // Request exceeding BATCH-ONE (40) even though total across batches is 100 must fail 422
        $exceedBatchRes = $this->postJson('/api/v1/logistics/mutations', [
            'source_warehouse_id' => 1,
            'target_warehouse_id' => 2,
            'mutation_date' => '2026-11-09',
            'items' => [
                [
                    'warehouse_stock_id' => 25,
                    'medicine_id' => 1,
                    'batch_number' => 'BATCH-ONE',
                    'quantity' => 50,
                ],
            ],
        ]);
        $exceedBatchRes->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity']);

        // Mutate specifically BATCH-TWO (even though BATCH-ONE has earlier expiry)
        $response = $this->postJson('/api/v1/logistics/mutations', [
            'source_warehouse_id' => 1,
            'target_warehouse_id' => 2,
            'mutation_date' => '2026-11-09',
            'notes' => 'Pilih batch kedua',
            'items' => [
                [
                    'warehouse_stock_id' => 26,
                    'medicine_id' => 1,
                    'batch_number' => 'BATCH-TWO',
                    'quantity' => 25,
                ],
            ],
        ]);

        $response->assertStatus(201);

        // BATCH-ONE remains 40; BATCH-TWO drops from 60 to 35
        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 25,
            'id_gudang' => 1,
            'qty' => 40,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_log_stok', [
            'id' => 26,
            'id_gudang' => 1,
            'qty' => 35,
        ], 'legacy');

        // Target warehouse receives BATCH-TWO (id_lgs_faktur_detail = 16) with qty 25
        $this->assertDatabaseHas('lgs_log_stok', [
            'id_gudang' => 2,
            'id_lgs_faktur_detail' => 16,
            'qty' => 25,
        ], 'legacy');

        $this->assertDatabaseMissing('lgs_log_stok', [
            'id_gudang' => 2,
            'id_lgs_faktur_detail' => 15,
        ], 'legacy');

        $this->assertDatabaseHas('lgs_mutasi_detail', [
            'id_lgs_faktur_detail' => 16,
            'qty' => 25,
        ], 'legacy');
    }

    public function test_legacy_stock_mutation_export_csv_applies_active_filters(): void
    {
        DB::connection('legacy')->table('ref_gudang')->insert([
            ['id' => 3, 'nama' => 'Gudang IGD', 'kode' => 'IGD', 'status' => 1],
        ]);

        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 17,
                'id_lgs_faktur' => 1,
                'id_obat' => 1,
                'qty' => 10,
                'harga_beli' => 500,
                'ed' => '2028-12-31',
                'batch' => 'EXP-B1',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 18,
                'id_lgs_faktur' => 1,
                'id_obat' => 2,
                'qty' => 10,
                'harga_beli' => 1000,
                'ed' => '2028-12-31',
                'batch' => 'EXP-B2',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_mutasi')->insert([
            [
                'id' => 101,
                'id_gudang_asal' => 1,
                'id_gudang_tujuan' => 2,
                'note' => 'Kirim rutin rajal',
                'tanggal' => '2026-11-05',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 102,
                'id_gudang_asal' => 3,
                'id_gudang_tujuan' => 2,
                'note' => 'Kirim darurat IGD',
                'tanggal' => '2026-11-15',
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 103,
                'id_gudang_asal' => 1,
                'id_gudang_tujuan' => 3,
                'note' => 'Amoxicillin stok IGD',
                'tanggal' => '2026-11-25',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_mutasi_detail')->insert([
            ['id_mutasi' => 101, 'id_lgs_faktur_detail' => 17, 'qty' => 5, 'id_user' => 101, 'status' => 1],
            ['id_mutasi' => 102, 'id_lgs_faktur_detail' => 17, 'qty' => 4, 'id_user' => 101, 'status' => 1],
            ['id_mutasi' => 103, 'id_lgs_faktur_detail' => 18, 'qty' => 6, 'id_user' => 101, 'status' => 1],
        ]);

        // Filter by source warehouse = 3 & date range -> only row 102
        $csvRes = $this->get('/api/v1/logistics/mutations/export?source_warehouse_id=3&start_date=2026-11-10&end_date=2026-11-20');
        $csvRes->assertStatus(200);
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('Kirim darurat IGD', $csvContent);
        $this->assertStringNotContainsString('Kirim rutin rajal', $csvContent);
        $this->assertStringNotContainsString('Amoxicillin stok IGD', $csvContent);

        // Filter by target warehouse = 3 & search = Amoxicillin -> only row 103
        $csvSearchRes = $this->get('/api/v1/logistics/mutations/export?target_warehouse_id=3&search=Amoxicillin');
        $csvSearchRes->assertStatus(200);
        $searchContent = $csvSearchRes->streamedContent();
        $this->assertStringContainsString('Amoxicillin stok IGD', $searchContent);
        $this->assertStringNotContainsString('Kirim rutin rajal', $searchContent);
        $this->assertStringNotContainsString('Kirim darurat IGD', $searchContent);
    }

    public function test_legacy_stock_mutation_summary_computes_real_metrics_and_marks_ledger_integrity_unavailable(): void
    {
        // Empty month returns neutral empty values rather than hardcoded warehouse names or 100%
        $emptySummary = $this->getJson('/api/v1/logistics/mutations/summary');
        $emptySummary->assertStatus(200)
            ->assertJson([
                'totalCount' => 0,
                'totalTransactions' => '0 Transaksi',
                'estimatedValue' => 'Rp0',
                'topSource' => '-',
                'topSourceCount' => '0 Transaksi',
                'topTarget' => '-',
                'topTargetCount' => '0 Transaksi',
                'integrity' => 'Belum Tersedia',
                'integrityAvailable' => false,
            ]);

        DB::connection('legacy')->table('ref_gudang')->insert([
            ['id' => 3, 'nama' => 'Gudang IGD', 'kode' => 'IGD', 'status' => 1],
            ['id' => 4, 'nama' => 'Depo Farmasi VIP', 'kode' => 'VIP', 'status' => 1],
        ]);

        DB::connection('legacy')->table('lgs_faktur_detail')->insert([
            [
                'id' => 19,
                'id_lgs_faktur' => 1,
                'id_obat' => 1, // harga_jual = 700
                'qty' => 50,
                'harga_beli' => 500,
                'ed' => '2028-12-31',
                'batch' => 'SUM-B1',
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        $today = now()->format('Y-m-d');
        $lastMonth = now()->subMonthsNoOverflow(1)->format('Y-m-d');

        DB::connection('legacy')->table('lgs_mutasi')->insert([
            [
                'id' => 201,
                'id_gudang_asal' => 3, // Gudang IGD
                'id_gudang_tujuan' => 4, // Depo Farmasi VIP
                'note' => 'Bulan ini #1',
                'tanggal' => $today,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 202,
                'id_gudang_asal' => 3, // Gudang IGD (top source: 2)
                'id_gudang_tujuan' => 4, // Depo Farmasi VIP (top target: 2)
                'note' => 'Bulan ini #2',
                'tanggal' => $today,
                'id_user' => 101,
                'status' => 1,
            ],
            [
                'id' => 203,
                'id_gudang_asal' => 1,
                'id_gudang_tujuan' => 2,
                'note' => 'Bulan lalu',
                'tanggal' => $lastMonth,
                'id_user' => 101,
                'status' => 1,
            ],
        ]);

        DB::connection('legacy')->table('lgs_mutasi_detail')->insert([
            ['id_mutasi' => 201, 'id_lgs_faktur_detail' => 19, 'qty' => 10, 'id_user' => 101, 'status' => 1],
            ['id_mutasi' => 202, 'id_lgs_faktur_detail' => 19, 'qty' => 5, 'id_user' => 101, 'status' => 1],
            ['id_mutasi' => 203, 'id_lgs_faktur_detail' => 19, 'qty' => 100, 'id_user' => 101, 'status' => 1],
        ]);

        $summary = $this->getJson('/api/v1/logistics/mutations/summary');
        $summary->assertStatus(200)
            ->assertJson([
                'totalCount' => 2,
                'totalTransactions' => '2 Transaksi',
                'estimatedValue' => 'Rp10.500', // (10 + 5) * 700
                'topSource' => 'Gudang IGD',
                'topSourceCount' => '2 Transaksi',
                'topTarget' => 'Depo Farmasi VIP',
                'topTargetCount' => '2 Transaksi',
                'integrity' => 'Belum Tersedia',
                'integrityAvailable' => false,
            ]);
    }

    public function test_legacy_invoices_support_server_pagination_search_sorting_filtered_summary_and_export(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $seq = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $day = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $isPaid = $i % 2 === 0;
            $amount = $i * 10000;

            DB::connection('legacy')->table('lgs_faktur')->insert([
                'id' => 500 + $i,
                'nomor' => "INV-BATCH-{$seq}",
                'id_supplier' => 1,
                'tanggal' => "2026-10-{$day}",
                'jumlah' => $amount,
                'diskon' => 0,
                'ppn' => 0,
                'total' => $amount,
                'lunas' => $isPaid ? 1 : 0,
                'jatuh_tempo' => $isPaid ? null : '2026-12-31',
                'keterangan' => "Keterangan faktur {$seq}",
                'id_user' => 101,
                'status' => 1,
            ]);
        }

        // Page 1 with 15 rows -> last_page: 2, total: 20
        $page1 = $this->getJson('/api/v1/logistics/invoices?per_page=15&page=1');
        $page1->assertStatus(200)
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 20)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 15);

        // Page 2 returns remaining 5 rows
        $page2 = $this->getJson('/api/v1/logistics/invoices?per_page=15&page=2');
        $page2->assertStatus(200)
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 20)
            ->assertJsonPath('meta.from', 16)
            ->assertJsonPath('meta.to', 20);

        // Invalid per_page=all normalizes cleanly to standard page size 10
        $allParam = $this->getJson('/api/v1/logistics/invoices?per_page=all&page=1');
        $allParam->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 20);

        // Searching for record #002 (otherwise on page 2 under desc sort) finds it on page 1
        $searchRes = $this->getJson('/api/v1/logistics/invoices?per_page=15&page=1&search=INV-BATCH-002');
        $searchRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('data.0.invoiceNumber', 'INV-BATCH-002');

        // Server sorting by totalAmount ascending puts smallest amount first
        $sortedAsc = $this->getJson('/api/v1/logistics/invoices?per_page=10&page=1&sortBy=totalAmount&sortDir=asc');
        $sortedAsc->assertStatus(200)
            ->assertJsonPath('data.0.invoiceNumber', 'INV-BATCH-001');

        // Summary reflects all 20 matching invoices (not truncated by page size)
        $fullSummary = $this->getJson('/api/v1/logistics/invoices/summary');
        $fullSummary->assertStatus(200)
            ->assertJsonPath('totalCount', 20)
            ->assertJsonPath('paidCount', 10)
            ->assertJsonPath('unpaidCount', 10);

        $filteredSummary = $this->getJson('/api/v1/logistics/invoices/summary?status=Lunas');
        $filteredSummary->assertStatus(200)
            ->assertJsonPath('totalCount', 10)
            ->assertJsonPath('paidCount', 10)
            ->assertJsonPath('unpaidCount', 0);

        // CSV export honors active filters
        $exportRes = $this->get('/api/v1/logistics/invoices/export?search=INV-BATCH-002');
        $exportRes->assertStatus(200);
        $csv = $exportRes->streamedContent();
        $this->assertStringContainsString('INV-BATCH-002', $csv);
        $this->assertStringNotContainsString('INV-BATCH-001', $csv);
    }
}
