# Peta pemindahan data SIMRS ke MySQL utama BigSIRS

## Keputusan skema

- Jalur aplikasi tetap **Vue → API Laravel → koneksi MySQL utama**. Target lokal adalah `bigsirs_dev` melalui koneksi `mysql`.
- Pertahankan nama tabel `ref_*`, `trx_*`, `map_*`, `lgs_*`, dan `master_person_index` yang dipakai fitur saat ini. Pada kelompok yang masih memiliki tabel fallback berbahasa Inggris, skema kanonis SIMRS menjadi tujuan tunggal. Sepakati pemetaan kolom dan ID sebelum menggabungkan data dari kedua skema.
- Gunakan dump tersamarkan [backup_db_simrs_masking-202609101406.sql](../../database/backup_db_simrs_masking-202609101406.sql) sebagai sumber latihan dan pembanding struktur. Saat peralihan layanan, gunakan backup final dari sumber operasional yang telah disetujui beserta perubahan terakhir yang perlu dipertahankan.
- Lingkup awal mengikuti rute yang dipakai BigSIRS. Inventaris dump menjadi acuan untuk memilih tabel referensi dan transaksi beserta tabel induknya. [Rute backend](../../backend/routes/api.php)

## Peta tabel dan urutan impor

Semua nama tabel tujuan di bawah berada di MySQL utama. Nama yang sama ditemukan pada dump sumber, kecuali tabel autentikasi dan audit Laravel yang sudah dikelola BigSIRS.

1. **Akun, izin, dan audit.** Gunakan `users`, `personal_access_tokens`, dan `master_data_audit_logs` yang sudah ada di skema aplikasi. Baca `tbl_user`, `tbl_user_group`, `tbl_user_privileges`, `tbl_user_access_privileges`, dan `tbl_user_modul` dari sumber untuk memetakan identitas serta izin per aksi dan menu setelah ditinjau. Pertahankan hash akun Laravel yang sudah aktif. Gunakan arsip terpisah untuk audit historis `log_user` bila diperlukan. Tabel sumber izin boleh dipakai saat impor dan rekonsiliasi. [Mapper izin SIMRS](../../backend/app/Support/LegacyUserPermissionMapper.php) · [Pencatatan audit](../../backend/app/Support/MasterDataAuditLogger.php)
2. **Data Dasar dan Wilayah.** Impor `ref_pendidikan`, `ref_pekerjaan`, `ref_jabatan`, `ref_jenis_layanan`, `ref_jenis_diet`, `ref_jenis_kegiatan`, `ref_jenis_surat`, `ref_penanganan_lanjutan`, dan `ref_jenis_asuransi`. Pada `ref_jenis_kegiatan`, muat induk sebelum anak. Untuk wilayah, ikuti `ref_provinsi → ref_kabupaten → ref_kecamatan → ref_kelurahan`. Pertahankan ID dan kode wilayah sebagai teks. Siapkan `ref_asal_rujukan` terpisah sebelum Admisi. [Importir Data Dasar dan Wilayah](../../backend/app/Support/SimrsBasicDataAndRegionBackupImporter.php)
3. **Kamar dan Fasilitas.** Impor `ref_gedung → ref_lantai → ref_bangsal`, lalu `ref_kelas → ref_kamar → ref_bed`. Kamar mengacu ke bangsal dan kelas, sedangkan Bed mengacu ke kamar. Bawa ID, status, penanda hapus, dan penanda sinkronisasi BPJS/SIRS. Kode kamar yang kosong tetap `NULL`. Kelompok ini menjadi pilot pengalihan koneksi. [Pola acuan Fasilitas](pola_acuan_kamar_fasilitas.md) · [Importir Fasilitas](../../backend/app/Support/SimrsFacilityBackupImporter.php)
4. **SDM dan Poliklinik.** Setelah Data Dasar, Wilayah, dan Fasilitas tersedia, siapkan `master_person_index`, `ref_pegawai`, `ref_spesialisasi`, lalu `ref_dokter`. Muat `ref_gudang` sebelum `ref_poliklinik` bila `id_gudang` terisi. Impor `trx_jadwal_dokter` setelah Dokter dan Poliklinik. Gunakan satu ID MPI untuk satu orang sesuai pemetaan sumber dan pertahankan tanda tangan beserta referensi filenya. Skema dengan nama tersebut sudah ada dari migrasi aplikasi, tetapi kesetaraan kolom sumber dan importir SDM perlu diverifikasi tersendiri. [Migrasi SDM dan Poliklinik](../../backend/database/migrations/2026_12_03_000013_refactor_sdm_and_polyclinic_tables_to_simrs_schema.php)
5. **Master Farmasi, Tindakan, ICD, Lab, dan Radiologi.**
   - Farmasi dan Logistik memakai `ref_gudang`, `ref_supplier`, `ref_generik`, `ref_kategori_obat`, `ref_obat_golongan`, `ref_satuan_obat`, `ref_obat_jalur_masuk`, dan `ref_signa` sebelum `ref_obat`, `ref_paket_obat`, dan `map_paket_obat`.
   - Tindakan memakai `ref_komponen`, `ref_jenis_tarif`, `ref_kategori_tindakan`, `ref_report_group`, `ref_tarif_tindakan`, dan `ref_paket_tindakan`. Muat tabel relasi setelah induknya, termasuk `map_jenis_tarif_komponen`, `map_tarif_tindakan_komponen`, `map_tarif_tindakan_poliklinik`, `map_tindakan_kelompok_laporan`, `map_ref_tindakan_user`, dan `map_paket_tindakan`. ICD memakai `ref_diagnosa` dan `ref_icd_9`. Pertahankan pasangan kode dan ID yang dipakai transaksi.
   - Lab memakai `ref_kategori_lab`, `ref_grup_lab`, `ref_item_lab`, dan `map_grup_item_lab`. Radiologi memakai `ref_kategori_rad`, `ref_tipe_rad`, `ref_kelompok_item_rad`, `ref_item_rad`, `ref_grup_rad`, dan `map_grup_kelompok_rad`. Muat katalog dan pemetaan sebelum order dan rinciannya. [Rute Master Data dan Lookups](../../backend/routes/api.php)
6. **Pendaftaran dan Admisi.** Gunakan `master_person_index → ref_pasien → trx_admisi → trx_visit`, lalu `trx_antrian` dan `trx_bed` untuk relasi yang terisi. Impor MPI sekali untuk pasien dan SDM. Pastikan penjamin dan rujukan tersedia sebelum Admisi. Pertahankan `ref_pasien.no_rm` serta relasi `ref_pasien.id_mpi`, `trx_admisi.id_pasien`, dan `trx_visit.id_admisi`. `trx_antrian` menyimpan referensi ke admisi dan kunjungan. [Pendaftaran](../../backend/app/Services/Registration/PatientWriteService.php) · [Admisi](../../backend/app/Http/Controllers/Api/V1/Admission/AdmissionController.php)
7. **Transaksi Logistik Farmasi.** Muat `lgs_faktur → lgs_faktur_detail → lgs_log_stok` setelah gudang, supplier, dan obat. Lanjutkan dengan pasangan header dan detail `lgs_mutasi`, `lgs_stok_opname`, serta `lgs_pengeluaran`; sertakan retur `lgs_retur` dan `lgs_detail_retur` jika dipakai untuk saldo atau riwayat. Penjualan Bebas dan Pengeluaran Barang memakai tabel `lgs_pengeluaran` dan `lgs_pengeluaran_detail` yang sama di sumber, dengan filter transaksi yang berbeda. Pertahankan hubungan batch kedaluwarsa dari detail faktur ke `lgs_log_stok`, lalu cocokkan saldo per obat, gudang, dan batch. [Model mutasi stok](../../backend/app/Models/Legacy/LegacyStockLog.php) · [Klasifikasi transaksi](../../backend/app/Models/Legacy/LegacyGoodsIssue.php#L333)
8. **Pemeriksaan, order, dan Billing.** Setelah kunjungan tersedia, muat `trx_vital_sign`, `trx_pemeriksaan`, `trx_pemeriksaan_keperawatan`, `trx_diagnosa`, `trx_icd_9`, dan `trx_tindakan`. Muat `trx_resep → trx_resep_detail`, `trx_lab → trx_lab_detail_pemeriksaan`, dan `trx_rad → trx_rad_detail_pemeriksaan` setelah katalog, serta referensi stok bila ada. `trx_racikan`, `trx_jadwal_operasi`, dan `ibs_laporan_operasi` ditemukan di dump dan masuk pemetaan fitur lanjutan. Muat `trx_billing → trx_billing_detail` terakhir setelah referensi tindakan, resep, dan lab. Cocokkan total, diskon, dan pembayaran per kunjungan serta histori antar-kunjungan. [Pengambilan detail Pemeriksaan](../../backend/app/Http/Controllers/Api/V1/Examination/ExaminationController.php#L225) · [Detail Billing](../../backend/app/Http/Controllers/Api/V1/Billing/BillingController.php#L266)

9. **Dashboard.** Setelah alur kunjungan, Billing, dan stok tersedia, ganti sumber mock Dashboard dengan agregat dari API yang membaca MySQL utama. [Konfigurasi Dashboard lokal](../../docker-compose.yml)

## Aturan pemetaan ID dan data historis

- Untuk target kosong, pertahankan PK dari sumber dan periksa nilai `AUTO_INCREMENT` berikutnya setelah data masuk. Untuk target berisi data, bandingkan nilai pada ID yang sama. Pakai pemetaan `ID sumber → ID tujuan` bila data berbeda, lalu rekonsiliasi seluruh FK dan referensi bisnis sebelum impor disetujui.
- Verifikasi relasi logis melalui kueri walaupun DDL sumber belum memasang FK. Catat nilai kosong, kunci yatim, dan perbedaan tipe sebagai pengecualian. Pertahankan makna penanda hapus sesuai tabel, termasuk tanggal nol pada tabel yang memakainya.
- Cocokkan `tbl_user.id → users.id` menggunakan username yang terverifikasi dan periksa akun nonaktif serta duplikasi. Simpan ID aktor historis dari dump di peta impor, lalu gunakan `users.id` sebagai aktor audit untuk penulisan baru. Izin yang belum terverifikasi masuk tinjauan.
- Gunakan log impor berupa agregat dan laporan selisih. Perlakukan dump tersamarkan sebagai data terbatas, dan simpan hasil uji tanpa isi rekam medis atau kredensial.

## Hasil uji terisolasi

Dump berasal dari MySQL 5.7.44 dan berhasil direstore di MySQL 8.4.13 pada `simrs_source_test`. Skema `bigsirs_target_test` dibuat lewat seluruh migrasi Laravel di kontainer MySQL yang sama dan terisolasi, dengan akses langsung ke SIMRS dimatikan. Sumber dan target uji dibuat untuk rehearsal ini.

- Sumber berisi **306 tabel dan 1 view**. Skema Laravel hasil migrasi berisi **84 tabel**, dengan **25 nama tabel yang juga ada di sumber**. Kecocokan nama merupakan daftar kandidat untuk pemeriksaan kolom dan tipe. Sumber memiliki 302 tabel InnoDB, dua MyISAM, dua CSV, dan satu trigger. Tentukan kebutuhan tabel non-InnoDB dan trigger sebelum memindahkan modul yang menggunakannya.
- Dua perintah impor dijalankan **dua kali** dari dump. **19 tabel, 83.102 baris** memiliki jumlah serta himpunan ID yang sama dengan sumber. Enam tabel Fasilitas menyumbang **175** baris, sedangkan 13 tabel Data Dasar dan Wilayah menyumbang **82.927** baris.
- Pada Fasilitas, hasilnya adalah 19 Gedung, 10 Lantai, 13 Bangsal, 11 Kelas, 27 Kamar, dan 95 Bed. Nilai kode kamar serta kedua penanda sinkronisasi BPJS/SIRS cocok per ID. Terdapat satu kamar aktif berkode `NULL` di kedua skema.
- Dari delapan relasi Fasilitas dan Wilayah yang diperiksa, `ref_lantai.id_gedung` memiliki **satu referensi yatim yang sudah ada di sumber dan ikut tersalin**. Tujuh relasi lain memiliki nol referensi yatim untuk ID nonkosong dan nonnol. Catat keputusan atas relasi tersebut sebelum memberlakukan FK yang lebih ketat.
- Beberapa tabel tujuan kunci yang belum terbentuk oleh migrasi saat uji antara lain `ref_pasien`, `trx_admisi`, `trx_visit`, `trx_pemeriksaan`, `trx_resep`, `trx_billing`, `ref_obat`, dan `lgs_log_stok`. Kelompok ini memerlukan migrasi skema dan importir sendiri sebelum koneksi runtime dialihkan.
- Tes jalur backup, CRUD Fasilitas, dan pengaman migrasi lulus di SQLite terisolasi dengan 12 tes dan 158 assertion. Hasil ini melengkapi perbandingan data MySQL.

### Baseline sebelum impor transaksi

Sumber memuat 204.465 baris MPI, 364 pasien, 536 admisi, dan 730 kunjungan. Hubungan pasien ke MPI lengkap pada ID nonkosong dan nonnol yang diperiksa. Hubungan historis lain sudah memiliki pengecualian:

- 10 admisi menunjuk pasien yang tidak ada, dua kunjungan menunjuk admisi yang tidak ada, serta masing-masing dua antrian dan dua transaksi bed menunjuk kunjungan yang tidak ada.
- Empat catatan pemeriksaan dan tiga resep menunjuk kunjungan yang tidak ada. Header Billing yang diperiksa memiliki rujukan kunjungan lengkap, dan rincian Billing memiliki header lengkap.
- Satu baris `lgs_log_stok` menunjuk rincian faktur yang tidak ada. Dump berisi nol header `lgs_stok_opname`, sehingga alur impor dan rekonsiliasi Stok Opname perlu fixture sintetis berisi data.

Untuk delapan hubungan Fasilitas dan Wilayah yang diuji, nilai kolom rujukan sama pada setiap ID sebelum dan sesudah impor. Baseline transaksi di atas diukur dari sumber. Verifikasi pengisian tabel transaksi tujuan merupakan bagian dari implementasi masing-masing modul.

Perintah di bawah digunakan dengan `DB_DATABASE=bigsirs_target_test` dan dump terpasang baca-saja pada kontainer uji.

```sh
php artisan migrate --force
php artisan simrs:import-facilities --path=/audit/database/masked.sql --connection=mysql
php artisan simrs:import-basic-data-and-regions --path=/audit/database/masked.sql --connection=mysql
```

Sebelum peralihan kelompok, cocokkan PK, FK, status, dan nilai yang memengaruhi operasional. Kedua importir yang ada melakukan upsert, sehingga benturan ID dengan data tujuan berbeda perlu diselesaikan sebelum impor ke database terisi. Uji CRUD, izin, dropdown, dan alur transaksi dengan koneksi utama saja. Jadikan hasil pemeriksaan stok dan Billing sebagai syarat peralihan pada modul tersebut. [Implementasi upsert](../../backend/app/Support/SimrsSqlBackupImporter.php)
