# Deployment DompetKu ke Vercel (Docker Container)

DompetKu di-deploy ke Vercel menggunakan Container Runtime: Vercel me-build
`Dockerfile.vercel` menjadi image OCI dan menjalankannya sebagai Vercel
Function. Pola ini mengikuti deployment Sora Photobooth.

- Repository: `Nicholasdeva/DompetKu`
- Stack: Laravel 13, PHP 8.3 (Apache), PostgreSQL Supabase, Vite 8
- Development lokal tetap native Windows (`scripts/start-native-windows.ps1`)
  dan tidak berubah oleh konfigurasi deployment ini.

## File deployment

| File | Fungsi |
| --- | --- |
| `Dockerfile.vercel` | Multi-stage build: frontend (Node 22, `npm ci` + Vite build), PHP 8.3 Apache + ekstensi production (termasuk `pdo_pgsql`, `gd`, `zip`), Composer `--no-dev`, lalu runtime Apache. |
| `vercel.json` | Memilih preset `container` (`framework: container`). File `Dockerfile.vercel` di root dipilih Vercel sebagai entrypoint container. |
| `docker/vercel-entrypoint.sh` | Validasi environment production, lalu menjalankan Apache pada `PORT` dari Vercel. **Tidak menjalankan migration.** |
| `.dockerignore` | Menjaga `.env`, kredensial, `vendor/`, `node_modules/`, dan file lokal keluar dari build context dan image. |

Asset frontend dibangun saat Docker build (`npm run build` → `public/build`)
dan disalin ke image production. `public/build` tetap di-ignore oleh Git dan
tidak perlu di-commit.

## Environment variables (Production)

Set semua variabel berikut di Vercel Project Settings → Environment Variables
(scope **Production**). Jangan pernah memasukkan nilai aslinya ke Git:
`.env` sudah di-ignore (`.gitignore` + `.dockerignore`).

| Variable | Nilai production | Keterangan |
| --- | --- | --- |
| `APP_ENV` | `production` | Mengaktifkan validasi production pada entrypoint. |
| `APP_KEY` | `base64:...` | **Wajib.** Generate lokal: `php artisan key:generate --show`, lalu simpan hanya di Vercel. |
| `APP_DEBUG` | `false` | Entrypoint menolak nilai selain `false` di production. |
| `APP_URL` | `https://<domain-vercel-anda>` | **Wajib**, harus HTTPS dan harus sama dengan domain deployment yang aktif (perbarui bila domain berganti, mis. dari deployment lama ke `https://dompetku-eta-mauve.vercel.app`). |
| `ASSET_URL` | *(kosongkan — jangan diisi)* | Aplikasi menghasilkan URL asset dari request yang masuk (diteruskan proxy Vercel), bukan dari `ASSET_URL`. Bila terisi di Vercel, nilainya harus HTTPS dengan domain aktif — entrypoint menolak URL HTTP. |
| `DB_CONNECTION` | `supabase` | Entrypoint menolak SQLite (tidak persisten di container Vercel). |
| `DB_URL` | `postgresql://...` | **Wajib bila** `SUPABASE_DB_*` tidak diisi. Connection string Supabase (pooler). Nilai ini adalah secret. |
| `SUPABASE_DB_HOST` | — | Alternatif `DB_URL`: wajib bersama `SUPABASE_DB_DATABASE`, `SUPABASE_DB_USERNAME`, `SUPABASE_DB_PASSWORD`. |
| `SUPABASE_DB_PORT` | `6543` | Opsional (default pooler). |
| `SUPABASE_DB_DATABASE` | — | Alternatif `DB_URL`, lihat di atas. |
| `SUPABASE_DB_USERNAME` | — | Alternatif `DB_URL`, lihat di atas. |
| `SUPABASE_DB_PASSWORD` | — | Alternatif `DB_URL`, lihat di atas. Nilai ini adalah secret. |
| `SUPABASE_DB_SSLMODE` | `require` | Default koneksi `supabase`. |
| `LOG_CHANNEL` | `stderr` | Dianjurkan: log container dibaca dari stdout/stderr Vercel. |
| `SESSION_DRIVER` | `database` | Dianjurkan: session tersimpan di Supabase, bukan filesystem container. |
| `CACHE_STORE` | `database` | Dianjurkan: cache tersimpan di Supabase. |
| `QUEUE_CONNECTION` | `database` | Default aplikasi. Catatan: tidak ada queue worker di container; saat ini aplikasi tidak memiliki queued jobs (email OTP dikirim sinkron), jadi nilai ini tidak memblokir pemakaian. |
| `FILESYSTEM_DISK` | `local` | Filesystem container bersifat ephemeral (hilang saat instance recycle). Saat ini aplikasi tidak menyimpan upload melalui `Storage`, jadi tidak ada data pengguna yang bergantung pada disk lokal. |
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | sesuai provider SMTP | Wajib bila fitur email OTP dipakai di production. Tanpa SMTP production, email OTP tidak akan terkirim. |

`PORT` diatur oleh Vercel. Entrypoint menjalankan Apache pada
`Listen 0.0.0.0:$PORT` (fallback `10000` untuk Docker lokal) dan memvalidasi
bahwa nilainya numerik 1–65535. Log entrypoint hanya mencetak status
`SET`/`MISSING` per variabel — tidak pernah mencetak nilai secret.

## Langkah deployment

1. Import repository `Nicholasdeva/DompetKu` di Vercel. `vercel.json`
   (`framework: container`) dan `Dockerfile.vercel` dipilih otomatis.
2. Isi environment variables production pada tabel di atas
   (scope Production; Preview terpisah bila diperlukan).
3. Deploy. Vercel me-build image: `npm ci` + Vite build → Composer
   `install --no-dev` + `package:discover` → Apache pada `$PORT`.
4. Entrypoint memvalidasi `APP_KEY`, `APP_DEBUG=false`, `APP_URL` HTTPS,
   `DB_CONNECTION=supabase`, serta `DB_URL` **atau** set lengkap
   `SUPABASE_DB_*`. Kegagalan validasi menghentikan container dengan pesan
   jelas dan exit code 64 (periksa log deployment).

## Migration (manual, tidak otomatis)

Dockerfile dan entrypoint **tidak** menjalankan migration. Jalankan migration
secara eksplisit dari mesin development setelah backup dan verifikasi target
database, misalnya di PowerShell:

```powershell
$env:DB_CONNECTION = 'supabase'
php artisan migrate:status
php artisan migrate --force
```

Hanya jalankan `--force` setelah yakin `DB_CONNECTION` menunjuk ke database
Supabase production yang dimaksud.

## Uji lokal dengan Docker (opsional)

```bash
docker build -f Dockerfile.vercel -t dompetku:vercel .
docker run --rm -p 18080:10000 dompetku:vercel
# production-like:
docker run --rm -p 18080:18080 -e PORT=18080 -e APP_ENV=production \
  -e APP_KEY=... -e APP_URL=https://example.com \
  -e DB_CONNECTION=supabase -e DB_URL=postgresql://... dompetku:vercel
```

## Troubleshooting: Mixed Content / tampilan tidak ter-style

Bila halaman HTTPS meminta asset (CSS/logo) melalui `http://` atau domain
deployment lama, penyebabnya adalah URL asset yang dihasilkan aplikasi
mengikuti scheme/host request yang diterima container, bukan hardcoded di
kode. Aplikasi mengatasinya melalui:

- `trustProxies(at: '*')` di `bootstrap/app.php` — header
  `X-Forwarded-Proto`/`X-Forwarded-Host` dari edge Vercel dipercaya, sehingga
  scheme dan host asset mengikuti domain yang sedang diakses pengguna
  (termasuk deployment Preview).
- `URL::forceScheme('https')` untuk environment production di
  `AppServiceProvider` — semua URL yang dihasilkan memakai HTTPS.

Checklist environment Vercel untuk kasus ini:

1. `APP_URL` harus `https://` dengan domain deployment **yang aktif**
   (bukan domain deployment sebelumnya, bukan `http://`).
2. `ASSET_URL` kosongkan (lihat tabel di atas).
3. `APP_ENV=production`, `APP_DEBUG=false`.
4. Redeploy setelah mengubah environment variable — perubahan env tidak
   berlaku pada deployment yang sudah ter-build.

Perubahan di atas tidak mengubah desain/UI: file CSS/JS yang dimuat sama
persis dengan build Vite lokal, hanya asal URL-nya yang benar.

## Catatan operasional

- Container Vercel scale-to-zero saat idle (sekitar 5 menit di production)
  dan menerima `SIGTERM` saat scale-in. Session/cache disimpan di database,
  bukan di memori/filesystem instance.
- Filesystem container ephemeral: file di `storage/` tidak persisten antar
  recycle. Gunakan `LOG_CHANNEL=stderr` untuk observability.
- Development lokal tidak berubah: `.env` lokal tetap `DB_CONNECTION=sqlite`
  secara default, dan koneksi `supabase` lokal tetap memakai `SUPABASE_DB_*`
  seperti sebelumnya kapan pun `DB_URL` kosong.
- Rotasi `APP_KEY` dan kredensial database bila pernah terpapar; ubah nilai
  di Vercel lalu redeploy.
