# DompetKu — Phase 10 Supabase Integration & Deployment Preparation

Date: 2026-12-15

## 1. Ringkasan

Persiapan dual database telah dilakukan tanpa membuat koneksi Supabase. SQLite tetap menjadi default untuk development lokal; konfigurasi koneksi PostgreSQL Laravel sudah tersedia dan dapat dipilih lewat environment variables. `pdo_pgsql` tersedia pada PHP 8.3.33 di environment kerja.

**Phase 10 belum selesai untuk integrasi database.** Supabase project/endpoint dan kredensial database belum diberikan, sehingga koneksi, migration PostgreSQL, dan regression suite PostgreSQL belum dijalankan. Tidak ada deployment.

## 2. Konfigurasi SQLite

- `.env` lokal saat audit memakai `DB_CONNECTION=sqlite`; nilainya tidak diubah.
- Fallback `config/database.php` sekarang `sqlite`, sehingga konfigurasi tanpa `DB_CONNECTION` tidak memilih PostgreSQL secara tidak sengaja.
- `.env.example` sekarang memakai `DB_CONNECTION=sqlite` dan `DB_DATABASE=database/database.sqlite` untuk penggunaan lokal.
- Test suite tetap menggunakan SQLite `:memory:` sesuai `phpunit.xml`.
- Ekstensi runtime yang ditemukan: `PDO`, `pdo_sqlite`, `pdo_pgsql`, `pgsql`, dan `pdo_mysql`.

## 3. Konfigurasi PostgreSQL dan Supabase

- Laravel config memiliki koneksi `pgsql` dengan `DB_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, dan `DB_SSLMODE`. `DB_SSLMODE` diteruskan ke koneksi PostgreSQL; default konfigurasi Laravel saat ini `prefer`.
- `.env.example` memuat contoh variabel PostgreSQL sebagai baris komentar tanpa host, username, atau password rekaan. Isi hanya pada environment staging/deployment memakai nilai yang disalin dari Supabase Dashboard.
- Gunakan secret store provider untuk nilai rahasia. Jangan menambahkan Supabase service role key/database password ke source atau bundle Vite.
- Supabase mendokumentasikan koneksi langsung, shared pooler mode session, dan shared pooler mode transaction. Host, port, dan user pooler diambil persis dari tombol Connect project karena nilainya khusus project. Untuk backend Laravel persisten/migration, pilih direct atau session pooler sesuai dukungan jaringan; jangan memilih transaction pooler tanpa memeriksa batasan koneksi driver dan migration. Referensi: [Supabase: Connect to your database](https://supabase.com/docs/guides/database/connecting-to-postgres), [Supabase: SSL enforcement](https://supabase.com/docs/guides/platform/ssl-enforcement).

## 4. Perubahan kode dan migration

- `config/database.php`: fallback koneksi default diubah dari `pgsql` menjadi `sqlite` agar sesuai dengan dual-environment development.
- `.env.example`: contoh lokal SQLite dan template environment PostgreSQL opsional ditambahkan.
- Tidak ada perubahan migration, model, seeder, query, auth, atau business logic.
- Tidak ada migration yang dijalankan, data disalin, atau database lokal diubah pada tahap ini.

## 5. Compatibility audit SQLite/PostgreSQL

- Skema menggunakan foreign key, cascade/null-on-delete, unique constraint, dan index eksplisit. Nominal disimpan sebagai `BIGINT`; tanggal transaksi/saldo awal bertipe `DATE`, timestamps menggunakan Laravel timestamps.
- Query aplikasi memakai Eloquent/query builder, parameter binding, `SUM`, `CASE`, `COALESCE`, `LIKE`, date comparison, dan `whereDate`. Tidak ditemukan fungsi SQL khusus SQLite pada kode aplikasi yang ditinjau.
- Validasi sorting menggunakan allow-list. Kolom tanggal, tipe transaksi, owner scope, dan kategori tetap dibatasi server-side.
- Migration yang memanggil `change()` dan unique index kategori telah berjalan pada SQLite lokal. Keberhasilannya **tidak membuktikan** hasil yang sama pada PostgreSQL.
- Risiko kompatibilitas yang masih perlu diuji nyata: pembuatan/alter index/constraint PostgreSQL, perbedaan case-sensitivity/LIKE, `SUM(BIGINT)` menghasilkan numeric pada PostgreSQL, transaction/locking, sequence identity, dan tipe hasil agregat/cast PHP. Tidak ada migration baru yang ditambahkan hanya untuk persiapan.

## 6. Data isolation dan Supabase security

- Route aplikasi dan endpoint export tetap memakai autentikasi Laravel; query dan policy membatasi data menurut user Laravel aktif.
- Tidak ada Supabase Auth atau Supabase client/API key yang ditambahkan ke browser.
- Supabase belum dihubungkan, maka akses Data API, exposure schema, RLS, database role least-privilege, dan perilaku nyata antar-user di PostgreSQL belum diuji. Sebelum membuka tabel lewat Supabase Data API, putuskan apakah API diperlukan; bila iya, tetapkan dan uji RLS. Jangan menganggap RLS berlaku hanya karena aplikasi Laravel menggunakan koneksi PostgreSQL.
- Kredensial Supabase tidak tersedia. Koneksi sengaja tidak dicoba.

## 7. Koneksi Supabase dan migration

| Item | Status |
| --- | --- |
| Ekstensi `pdo_pgsql` tersedia di environment ini | Berhasil diverifikasi |
| Konfigurasi koneksi PostgreSQL Laravel | Tersedia; menggunakan environment variables |
| Detail koneksi Supabase (host/port/database/user/password/mode) | Menunggu pengguna |
| Koneksi nyata dan SSL Supabase | Belum diverifikasi |
| Database staging kosong/terpisah dan target migration | Menunggu pengguna |
| Migration PostgreSQL | Belum dijalankan |
| Pemindahan data SQLite ke Supabase | Tidak dilakukan; memerlukan rencana dan persetujuan terpisah |

## 8. Hasil test dan pemeriksaan

Pemeriksaan terakhir sebelum integrasi:

- SQLite Pest suite: **98 test, 739 assertion lulus**.
- Vite production build: berhasil.
- Laravel Pint pada `app`, `tests/Feature`: berhasil.
- `composer validate --no-check-publish`: valid; terdapat peringatan exact version constraint untuk Dompdf dan PhpSpreadsheet.
- `composer audit`: tidak menemukan security advisory.
- `php -l` seluruh PHP di `app`, `routes`, `database/migrations`, `tests`: berhasil.
- `node --check resources/js/app.js` dan `node --check public/sw.js`: berhasil.
- Route/middleware dan `php artisan migrate:status`: diperiksa; migration SQLite yang tersedia berstatus Ran.

Hasil tersebut memverifikasi SQLite lokal dan source statis, **bukan** PostgreSQL.

## 9. Regression matrix untuk staging PostgreSQL

Setelah endpoint dan staging database disediakan, jalankan migration pada database staging yang terkonfirmasi kosong/khusus pengujian, lalu jalankan seluruh suite dengan konfigurasi PostgreSQL terisolasi. Minimal buktikan: register/login/logout/session; financial setting; transaksi tambah/edit/hapus; kategori; dashboard; riwayat; filter; laporan; PDF/XLSX; profil/password/saldo/hapus akun; multi-user isolation; dan hasil perhitungan yang sama terhadap SQLite. Jangan gunakan `migrate:fresh`, `db:wipe`, atau database lokal pengguna.

## 10. Deployment preparation

- Tidak ditemukan konfigurasi deployment/provider pada root project dan tidak ada provider yang dipilih. Tidak ada Dockerfile/app platform config yang disiapkan karena provider belum disetujui.
- Persyaratan environment produksi: PHP 8.3+, ekstensi Composer termasuk `pdo_pgsql`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` unik, HTTPS, DB secret melalui secret store, filesystem/logging/session/cache yang persisten dan sesuai provider, izin `storage`/`bootstrap/cache`, serta document root ke `public`.
- Jalankan `composer install --no-dev --optimize-autoloader`, `npm ci`, dan `npm run build` pada pipeline provider yang dipilih. Migrasi deployment harus memakai proses release yang menargetkan database yang sudah dikonfirmasi dan dicadangkan.
- Backup/recovery, trusted proxy, HTTPS termination, session driver, queue/cache backend, storage, dan health/monitoring perlu disesuaikan setelah provider dipilih.
- Supabase database dan aplikasi belum di-deploy; tidak ada layanan berbayar atau kartu pembayaran yang dibuat.

## 11. Git, dokumentasi, dan perubahan file

- Direktori kerja tidak memiliki metadata `.git`; `git status`/`git rev-parse` gagal dengan “not a git repository”. Tidak ada repository yang diinisialisasi, remote dibuat, atau push dilakukan.
- Phase 9 report diperiksa. Tidak ada dokumen Phase 1–8 lain pada folder `docs` saat audit.
- File yang diubah pada Phase 10:
  - `.env.example`
  - `config/database.php`
  - `docs/PHASE_10_SUPABASE_INTEGRATION_REPORT.md`

## 12. Risiko tersisa dan checkpoint pengguna

1. PostgreSQL/Supabase belum terkoneksi atau diuji; jangan menyatakan kompatibilitas atau integrasi berhasil.
2. Butuh Supabase project dan database staging yang memang disiapkan untuk tes, berikut mode koneksi yang dipilih. Detail host/port/user/database/SSL dapat dimasukkan langsung ke secret store/runtime environment; jangan kirim password melalui chat atau commit file.
3. Untuk memilih direct vs session/transaction pooler diperlukan konteks hosting (persistent PHP worker atau serverless, serta IPv4/IPv6). Migration dan application connection mungkin perlu mode yang berbeda.
4. Perlu keputusan apakah tabel akan diakses melalui Supabase Data API. Jika iya, desain dan uji RLS secara terpisah dari otorisasi Laravel.
5. Deployment provider belum dipilih; konfigurasi provider dan URL deployment menunggu persetujuan dan checkpoint tersendiri.

**Status:** persiapan dual-database selesai; integrasi Supabase, pengujian PostgreSQL, dan deployment belum selesai. Tahap berikutnya baru dapat dilakukan setelah ada staging Supabase yang aman dan pilihan koneksi/hosting.
