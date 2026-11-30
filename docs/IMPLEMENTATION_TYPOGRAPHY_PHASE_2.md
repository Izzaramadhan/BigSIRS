# IMPLEMENTATION TYPOGRAPHY — PHASE 2 (FOUNDATION & PILOT POLIKLINIK)

**Tanggal:** 2026-11-28  
**Acuan:** Spesifikasi Teknis `Typography Design System BigSIRS — v1.0 (draft)` (NHS-inspired typography untuk pilot opt-in)  
**Cakupan Eksekusi:** **Hanya Phase 2** (Foundation di `tokens.css` + mekanisme opt-in komponen UI + pilot pada **Master Data Poliklinik**). Tidak ada migrasi global dan tidak ada perubahan backend, API, DB, routing, business logic, format cetak, maupun dependensi baru.

---

## 1. Validasi Asumsi terhadap Workspace Aktual (Baseline)

| Komponen / Lingkungan | Temuan Aktual Sebelum Perubahan | Penyesuaian di Phase 2 |
| :--- | :--- | :--- |
| **Container & Runtime** | Node `v24.22.3`, npm `11.19.1`, Vite `8.3.5`, Vue `^3.5.44`, `@tailwindcss/vite` `4.3.5`. | Seluruh build, lint, dan test dijalankan lewat container `frontend`. |
| **`tokens.css`** | Menggunakan blok `@theme static` (`--color-*: initial;` dan `--font-sans: 'Inter', ...`), belum memiliki `--font-nhs-pilot`, `--font-type-mono`, maupun `--text-type-*`. | Token pilot ditambahkan di `@theme static` agar variabel `:root` selalu ter-emit dan utility Tailwind terbentuk saat terpakai di `@source`. `--font-sans` existing tetap dipertahankan. |
| **`index.css` & Cascade** | `@layer theme, base, legacy, components, utilities;` dengan `utilities.css source(none)` + daftar `@source` eksplisit (`components/ui`, `components/master-data/polyclinics`, `PolyclinicView.vue` sudah termasuk). `main.css` & `base.css` (`body { font-size: 15px; line-height: 1.6 }`) berada di `layer(legacy)`. | `index.css`, `main.css`, dan `base.css` tidak diubah. Layer `utilities` menang di atas `layer(legacy)` tanpa perlu `!important`. |
| **Komponen UI & Teleport** | `BaseButton`, `fieldControlClass`, dan `BasePagination` menanam `font-sans` serta `text-sm`/`text-xs` secara eksplisit; `BaseModal` memakai `<Teleport to="body">` dan `ToastViewport` berada di `App.vue` (di luar `PolyclinicView.vue`). | Dibuat `useTypographyScope.js` (`provide`/`inject` + prop opt-in `typography`) dan opsi `useToast({ typography: 'pilot' })` agar komponen dalam subtree Poliklinik, modal Teleported, dan toast Poliklinik mendapat `font-nhs-pilot` tanpa memengaruhi halaman lain. |
| **Lint & Build Baseline** | Scoped lint Poliklinik + `components/ui`: `0` error. `vite build`: `2.434` modul (`18,60 s`). Vitest Poliklinik: `3` file (`30` test) lulus; full Vitest suite: `158` file (`1.295` test) lulus. *(Catatan global repo di luar pilot masih memiliki `3` error `oxlint` dan `210` error `eslint` pada modul lama/`mocks`.)* | Scoped lint & test tetap dijaga `0` error; perubahan tidak menyentuh modul di luar pilot. |

---

## 2. Daftar Perubahan File

### Foundation & Core Opt-In
1. `frontend/src/assets/styles/tokens.css` — Menambahkan `--font-nhs-pilot`, `--font-type-mono`, serta 9 skala ukuran + line-height (`--text-type-caption` s.d. `--text-type-statistic`).
2. `frontend/src/composables/core/useTypographyScope.js` *(baru)* — Helper `provideTypographyScope` dan `useTypographyScope` (`provide`/`inject` + prop `typography`) untuk isolasi mode `pilot` vs `default`.
3. `frontend/src/composables/core/useToast.js` — Menambahkan opsi opsional `useToast({ typography: 'pilot' })` (default tetap `'default'`).
4. `frontend/src/components/ui/ToastViewport.vue` — Menerapkan `font-nhs-pilot`, `text-type-ui font-bold` (judul), dan `text-type-ui font-normal` (pesan) hanya untuk item toast ber-scope `'pilot'`.
5. `frontend/src/components/ui/fieldControlClass.js` — Menambahkan opsi `typography = 'default'`; mode `'pilot'` memakai `font-nhs-pilot text-type-body font-normal`.

### Komponen UI Bersama (Mode Opt-In, Default Tidak Berubah)
6. `frontend/src/components/ui/BasePageHeader.vue` — Pilot: breadcrumb `text-type-secondary font-normal` (aktif `font-bold text-primary`), `h1` `text-type-page font-bold`, deskripsi `text-type-ui font-normal`.
7. `frontend/src/components/ui/BaseButton.vue` — Pilot: `font-nhs-pilot font-bold`, `md` menggunakan `text-type-ui`, `sm` menggunakan `text-type-caption`.
8. `frontend/src/components/ui/BaseField.vue` — Pilot: `<label>` `text-type-ui font-bold`, pesan `error` `text-type-ui font-normal`, pesan `hint` `text-type-secondary font-normal`.
9. `frontend/src/components/ui/BaseInput.vue` — Meneruskan `typography: scope` ke `fieldControlClass`.
10. `frontend/src/components/ui/BaseTextarea.vue` — Meneruskan `typography: scope` ke `fieldControlClass`.
11. `frontend/src/components/ui/BaseSearchInput.vue` — Meneruskan `typography: scope` ke `fieldControlClass`.
12. `frontend/src/components/ui/BaseDataTable.vue` — Pilot: `font-nhs-pilot`, `th` `text-type-ui font-bold` (sentence case untuk keterbacaan pada `14px` tanpa pembesaran lebar kolom), `td` `text-type-ui font-normal`.
13. `frontend/src/components/ui/BasePagination.vue` — Pilot: `font-nhs-pilot text-type-ui font-normal tabular-nums`, halaman aktif `font-bold`.
14. `frontend/src/components/ui/BaseModal.vue` — Teleported wrapper menerima `font-nhs-pilot` saat `isPilot`, `h2` `text-type-section font-bold`, deskripsi `text-type-ui font-normal`.
15. `frontend/src/components/ui/BaseConfirmDialog.vue` — Meneruskan `typography` ke `BaseModal` dan `BaseButton`; pesan utama `text-type-body font-normal`, catatan sekunder `text-type-secondary font-normal`.
16. `frontend/src/components/ui/BaseEmptyState.vue` — Pilot: `font-nhs-pilot`, `h3` `text-type-card font-bold`, deskripsi `text-type-ui font-normal`.
17. `frontend/src/components/ui/BaseAlert.vue` — Pilot: `font-nhs-pilot text-type-ui font-normal`.
18. `frontend/src/components/ui/BaseBadge.vue` — Pilot: `font-nhs-pilot font-bold`, `sm` `text-type-caption` (`12px`), `md` `text-type-ui` (`14px`).

### Pilot Master Data Poliklinik & Unit Test
19. `frontend/src/views/master-data/PolyclinicView.vue` — Menyediakan scope `provideTypographyScope('pilot')`, `useToast({ typography: 'pilot' })`, kelas `font-nhs-pilot` pada root halaman, dan `typography="pilot"` pada `BaseConfirmDialog`.
20. `frontend/src/components/master-data/polyclinics/PolyclinicFilters.vue` — Scope `pilot` dan `fieldControlClass({ typography: 'pilot' })` (`16px`) pada `<select>` filter status.
21. `frontend/src/components/master-data/polyclinics/PolyclinicTable.vue` — Scope `pilot`, kolom `code` memakai `font-type-mono text-type-ui font-normal`, sel teks memakai `text-type-ui font-normal`, serta kolom kuantitatif `quota` dan `jkn_quota` memakai `align: 'right'` + `tabular-nums`.
22. `frontend/src/components/master-data/polyclinics/PolyclinicFormModal.vue` — Scope `pilot` eksplisit pada `<BaseModal typography="pilot">`, `fieldControlClass({ typography: 'pilot' })` pada `<select>`, `font-type-mono` pada kode Poliklinik/BPJS, `text-type-ui font-bold` pada judul grup tampilan, `text-type-ui font-normal` pada label checkbox, serta `tabular-nums` pada input kuota.
23. `frontend/src/components/master-data/polyclinics/PolyclinicStatusBadge.vue` — Meneruskan `typography="pilot"` ke `BaseBadge`.
24. `frontend/src/components/ui/__tests__/ui.spec.js` — Menambah test isolasi mode default vs pilot (termasuk Teleported `BaseModal` dan `ToastViewport`).
25. `frontend/src/views/master-data/__tests__/PolyclinicView.spec.js` — Menambah test verifikasi kelas tipografi pilot, `font-type-mono`, perataan kanan + `tabular-nums` kolom kuota, modal Teleported, dan payload `toast.typography === 'pilot'`.

**Backend:** Tidak ada file yang diubah (`git status -s backend` kosong).

---

## 3. Penyesuaian Minimum yang Dilakukan (Beserta Alasan)

1. **Header tabel Poliklinik pada mode pilot (`BaseDataTable.vue`) tidak memakai `uppercase` & `tracking-wide`:**  
   Pada spesifikasi target (`Section 07`), header tabel menggunakan `text-type-ui font-bold` (`14px` bold). Menambahkan `uppercase tracking-wide` pada `14px` bold berisiko membuat header kolom seperti `Kuota JKN` (`w-28`) terlalu lebar atau terpotong; sentence case menjaga keterbacaan dan muat tanpa mengubah lebar kolom/layout. Warna (`text-fg-muted`) dan padding (`px-5 py-3`) tetap dipertahankan.
2. **Kolom `Kuota` & `Kuota JKN` pada `PolyclinicTable.vue` diubah dari `align: 'center'` menjadi `align: 'right'` (`text-right`) + `tabular-nums`:**  
   Menindaklanjuti aturan `Section 07`: *"Gunakan tabular-nums dan text-right untuk nilai kuantitatif"*. Kode poliklinik (`POLI-01`) tetap memakai string `font-type-mono` tanpa dikonversi ke angka.

---

## 4. Hasil Verifikasi Aktual

| Pemeriksaan | Perintah | Hasil |
| :--- | :--- | :--- |
| **Oxlint (scoped)** | `npx oxlint src/composables/core src/components/ui src/components/master-data/polyclinics src/views/master-data/PolyclinicView.vue src/views/master-data/__tests__/PolyclinicView.spec.js` | **PASS** — `0` warning, `0` error (`33` file). |
| **ESLint (scoped)** | `npx eslint ... --no-cache` (daftar file sama di atas) | **PASS** — Exit `0`, `0` error, `0` warning (rule `vue/no-restricted-block`, `no-static-inline-styles`, `require-default-prop`, `no-unused-properties` terpenuhi). |
| **Vitest (pilot & pembanding)** | `npx vitest run src/components/ui/__tests__/ui.spec.js src/components/master-data/polyclinics/__tests__ src/views/master-data/__tests__/PolyclinicView.spec.js src/views/master-data/__tests__/bed/BedView.spec.js` | **PASS** — `5` file (`59` test) lulus semua (`BedView` tetap kompatibel tanpa regresi). |
| **Vitest (full suite)** | `npx vitest run --pool=threads` | **PASS** — `158` file (`1.298` test) lulus semua (`0` gagal). |
| **Production Build** | `npx vite build` | **PASS** — `2.435` modul ditransformasi, selesai dalam `15,84 s`. |
| **Inspeksi Compiled CSS** | Pemeriksaan `dist/assets/index-D5BC0eZL.css` | **PASS** — Seluruh 11 token (`--font-nhs-pilot`, `--font-type-mono`, 9× `--text-type-*` + `--line-height`) hadir di `:root`; rule utility `.font-nhs-pilot`, `.font-type-mono`, `.text-type-caption`, `.text-type-secondary`, `.text-type-ui`, `.text-type-body`, `.text-type-card`, `.text-type-section`, `.text-type-page`, `.tabular-nums` ter-generate. `.text-type-display` dan `.text-type-statistic` di-tree-shake oleh Tailwind v4 karena memang belum dipakai di pilot Poliklinik. |
| **Chrome DevTools Visual Check** | Navigasi ke `http://127.0.0.1:5173/master-data/polyclinics` via `chrome-devtools` | **NOT TESTED** — Koneksi Chrome MCP gagal (`DevToolsActivePort` tidak aktif / remote debugging Chrome belum dinyalakan), dan rute terproteksi auth di balik halaman `/login` dengan CAPTCHA sehingga verifikasi visual browser langsung (computed font di Chrome, modal interaktif, zoom 200%, viewport `1280/1366/1440/1920/narrow`) belum dijalankan oleh agent. |

---

## 5. Evaluasi Acceptance Criteria (`AC-01` – `AC-08`)

| ID | Status | Bukti / Alasan |
| :--- | :---: | :--- |
| **AC-01** | **PASS** | Seluruh token font (`--font-nhs-pilot`, `--font-type-mono`) dan 9 token skala ukuran + line-height terpusat di `tokens.css` (`:root` production build terverifikasi), tanpa konflik nama atau token undefined. |
| **AC-02** | **PASS** *(unit/CSS)* / **NOT TESTED** *(live Chrome)* | Secara kode, test unit `ui.spec.js` & `PolyclinicView.spec.js`, serta compiled CSS, `font-nhs-pilot` aktif pada root Poliklinik, Teleported `BaseModal`/`BaseConfirmDialog`, dan toast pilot `ToastViewport`; halaman non-pilot tetap memakai styling default. Computed style langsung di Chrome tertunda kendala debugging port & CAPTCHA login. |
| **AC-03** | **PASS** | Seluruh elemen Poliklinik (header, breadcrumb, filter, tabel header/body/code/quota/badge, form modal, dialog arsip, state kosong/error, pagination, alert, toast) mengikuti tabel mapping `Section 06–07`. |
| **AC-04** | **PASS** | Ukuran terkecil pada pilot adalah `text-type-caption` (`0.75rem` / `12px`); input, select, textarea, dan teks konfirmasi dialog memakai `text-type-body` (`1rem` / `16px`). |
| **AC-05** | **NOT TESTED** | Zoom 200% dan pengujian lintas viewport (`1280/1366/1440/1920px` + layar sempit) memerlukan review visual langsung di browser setelah Chrome debugging / sesi login tersedia oleh developer. |
| **AC-06** | **PASS** | Production `npx vite build` berhasil tanpa error baru maupun perubahan dependensi; utility CSS pilot terverifikasi ada dalam `dist/assets/*.css`. |
| **AC-07** | **PASS** *(automated)* | `PolyclinicView.spec.js`, `PolyclinicFormModal.spec.js`, `BedView.spec.js`, dan seluruh `158` test file (`1.298` test) lulus tanpa regresi. |
| **AC-08** | **PASS** | Tidak ada perubahan backend, API, DB, maupun `git commit` / `git push`; daftar file, diff, hasil test, dan keterbatasan terdokumentasi di laporan ini. |

---

## 6. Risiko, Keterbatasan, & Rencana Fase Berikutnya

1. **Keterbatasan Uji Visual Live:** Developer perlu memeriksa halaman `/master-data/polyclinics` secara langsung di browser (memastikan `Arial` aktif di computed style pada tabel, form modal, confirm dialog, toast, serta responsivitas di zoom 200% dan viewport sempit hingga `1920px`).
2. **Kompatibilitas `layer(legacy)` vs Tailwind:** Pada elemen input/select yang masih berada dalam kontainer legacy jika kelak dimigrasikan, `fieldControlClass({ typography: 'pilot' })` memastikan `font-nhs-pilot` & `text-type-body` dipasang langsung di kontrol sehingga tidak kalah oleh rule warisan `body` atau `*`.
3. **Catatan Fase Lanjutan (menunggu persetujuan developer setelah review pilot):**
   - **Phase 3:** Audit & finalisasi opt-in/standar pada reusable components lain (`SearchableSelect`, dsb.).
   - **Phase 4:** Migrasi seluruh modul Master Data ke standar typography terpusat.
   - **Phase 5:** Migrasi Rawat Jalan, Dashboard (memanfaatkan `text-type-display` & `text-type-statistic`), Billing, Logistik.
   - **Phase 6:** Legacy CSS cleanup (termasuk `base.css`, `--font-sans` -> standar terpusat setelah disetujui, penghapusan `.font-mono` manual).
   - **Phase 7:** Pengujian regresi visual/fungsional penuh & dokumentasi akhir.
