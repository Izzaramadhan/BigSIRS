# Pola Acuan Kamar & Fasilitas (`ref_gedung` .. `ref_bed`)

Dokumen ini menetapkan keputusan arsitektur dan standar implementasi **Kamar & Fasilitas** sebagai pola acuan sebelum memperluas migrasi SIMRS ke modul berikutnya.

## Keputusan Desain yang Disepakati

1. **Arah Skema Tunggal SIMRS (Tanpa ETL Terpisah)**
   - Struktur tabel SIMRS dipertahankan langsung pada `ref_gedung`, `ref_lantai`, `ref_bangsal`, `ref_kelas`, `ref_kamar`, dan `ref_bed` melalui `SimrsFacilityConnection` dan trait model `UsesFacilityConnection` (beserta `HasDeletedMarker` untuk penanda aktif `'0000-00-00 00:00:00'` dan `TracksEditor`).
   - Impor data backup dari file dump SQL maupun koneksi `legacy` memakai jalur idempoten `SimrsFacilityBackupImporter` / `php artisan simrs:import-facilities` tanpa membuat skema kembar atau pipeline ETL terpisah.
   - Sumber data berelasi wajib tahan data orphan (mis. `RoomResource` mempertahankan `ward: null`, `ward_display_name: null`, `room_class: null` ketika relasi tidak ditemukan).

2. **Kode Kamar (`ref_kamar.kode`) Opsional**
   - `RoomFormRequest` memperlakukan `code` sebagai `nullable` (maksimal 10 karakter), menormalisasi nilai kosong/spasi menjadi `null`, dan mempertahankan keunikan hanya ketika nilai `code` tidak kosong di antara baris aktif (`SimrsRule::uniqueIgnoringDeleted`).
   - Frontend (`room.helpers.js`, `RoomFormModal.vue`) menandai kolom kode sebagai opsional dan mengirim `null` bila kosong.

3. **Otorisasi Ganda: Izin per Aksi + Izin per Menu SIMRS (`menu:<link_modul>`)**
   - Setiap endpoint Master Data Kamar & Fasilitas mewajibkan izin aksi (`master-data.read`, `master-data.write`, `master-data.options`, `master-data.status`, `master-data.export`) sekaligus izin menu SIMRS melalui middleware `EnsureMasterDataAccess`, gate `master-data.menu`, dan `FacilityFormRequest::authorize()`.
   - Pemetaan menu modul SIMRS (`tbl_user_modul.link_modul`):
     - `buildings` -> `menu:masterdata/gedung/`
     - `floors` -> `menu:masterdata/lantai/`
     - `wards` -> `menu:masterdata/bangsal/`
     - `room-classes` -> `menu:masterdata/kelas/`
     - `rooms` -> `menu:masterdata/kamar/`
     - `beds` -> `menu:masterdata/bed/`
   - Endpoint dropdown lintas hierarki `/api/v1/master-data/*/options` (`HandlesFacilityOptions`) menerapkan logika OR antar-menu induk dan anak (mis. `/wards/options` mengizinkan `menu:masterdata/bangsal/` atau `menu:masterdata/kamar/`, `/rooms/options` mengizinkan `menu:masterdata/kamar/` atau `menu:masterdata/bed/`).
   - Endpoint klinis `/api/v1/lookups/*` tetap mengandalkan `master-data.options` tanpa menuntut izin menu admin Master Data.
   - `LegacyUserPermissionMapper` membaca baris aktif `tbl_user_access_privileges` + `tbl_user_modul` (ketika tersedia di koneksi `legacy`) untuk menyinkronkan token `menu:<link_modul>`, dan `simrs:map-legacy-permissions --approve-local --grant-permissions=...` menerima token menu eksplisit. Admin seed lokal memakai `User::ADMIN_DEFAULT_PERMISSIONS` (`MASTER_DATA_PERMISSIONS` + `menu:*`).

4. **Verifikasi MySQL 5.7.44 & Backup SIMRS**
   - Service Compose utama `mysql` (`mysql:8.4`) dipertahankan untuk volume lokal existing, sementara service profil `mysql57` (`mysql:5.7.44`) pada `docker-compose.yml` dan job `mysql57` pada `.github/workflows/backend.yml` menjalankan pengujian langsung di MySQL 5.7.44 (`phpunit.mysql57.xml` / `composer test:mysql57`).
   - Penjaga isolasi `Tests\TestCase::ensureSafeTestingEnvironment()` hanya mengizinkan SQLite `:memory:` atau database lokal MySQL berakhiran `_test` / `_cek` (`bigsirs_test`, `simrs_legacy_test`) dan menolak koneksi ke `bigsirs_dev`, `simrs_legacy`, `simrs_legacy_full`, atau `simrs_legacy_restored`.
   - `Mysql57FacilityLifecycleTest` memverifikasi instalasi dari nol, upgrade dari skema pra-`000003`, CRUD & sinkronisasi privilege backup SIMRS live (`ref_kamar` row 17 berkode `NULL` dan `tbl_user_access_privileges`), serta impor idempoten pada MySQL 5.7.44.

## Checklist Replikasi ke Modul Berikutnya

1. Pertahankan skema & panjang kolom SIMRS melalui audit pra-migrasi sebelum `migrate`.
2. Pakai koneksi cluster bersama (`SimrsClusterConnection`) dan penanda hapus SIMRS (`HasDeletedMarker` / `DeletedMarker`).
3. Tambahkan konstanta menu `menu:<link_modul>` di `User` serta daftarkan mapping endpoint dan `/options` di `EnsureMasterDataAccess` dan FormRequest modul terkait.
4. Sediakan endpoint `/options` terstandar tanpa memicu N+1 query pada listing/dropdown.
5. Pastikan resource JSON aman terhadap relasi orphan/nullable.
6. Tambahkan skenario fresh install, upgrade skema terisi, dan backup MySQL 5.7 ke suite lifecycle & CI.
