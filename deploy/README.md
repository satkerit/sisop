# Deployment & Operasional — Sistem Manajemen SOP

Panduan ini melengkapi `docs/6_implementation_planning.md` Fase 5.4–5.7.

## 1. Prasyarat Server

- PHP 8.4 dengan ekstensi `pdo_mysql`, `mbstring`, `xml`, `gd`/`imagick`, `zip`, `intl`, `bcmath`
- MySQL 8.x / 9.x
- Composer 2, Node.js 22+ / npm
- Nginx, PHP-FPM, Supervisor, cron, `mysqldump`

## 2. Konfigurasi `.env` Produksi

Salin `.env.example` menjadi `.env`, lalu sesuaikan minimal:

```dotenv
APP_NAME="Sistem Manajemen SOP"
APP_ENV=production
APP_KEY=            # hasilkan dengan: php artisan key:generate
APP_DEBUG=false
APP_URL=https://sisop.example.com
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sisop
DB_USERNAME=sisop
DB_PASSWORD=ubah-password-kuat

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@sisop.example.com

SANCTUM_STATEFUL_DOMAINS=sisop.example.com
```

Catatan keamanan:
- `.env` tidak boleh ikut ter-commit (sudah ada di `.gitignore`).
- `APP_DEBUG=false` wajib agar stack trace tidak bocor. Exception API sudah dipetakan ke JSON envelope `{success,message,...}`.
- Berkas SOP disimpan di disk privat `storage/app/private/sops` (tidak dapat diakses langsung dari web). Tautan berbagi sementara memakai signed URL 5 menit (`GET /storage/sops/{version}`).

## 3. Langkah Deploy

```bash
cd /var/www/sisop

composer install --no-dev --optimize-autoloader
npm ci && npm run build

cp .env.example .env
php artisan key:generate

# Permission direktori
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

php artisan migrate --force
php artisan db:seed --force   # RolePermissionSeeder, DepartmentSeeder, AdminUserSeeder, DemoCategorySeeder
# Ganti password akun default segera setelah go-live.

php artisan optimize      # config:cache, route:cache, view:cache, event:cache
```

Setelah mengubah `.env` atau config di produksi, jalankan `php artisan optimize` ulang (atau `php artisan optimize:clear` saat troubleshooting).

## 4. Nginx & PHP-FPM

- Salin `deploy/nginx.conf` ke `/etc/nginx/sites-available/sisop`, sesuaikan `server_name`, path SSL, dan socket FPM, lalu symlink ke `sites-enabled`.
- `root` harus mengarah ke `/var/www/sisop/public`; folder `storage/app/private` berada di luar document root.
- `client_max_body_size 25m` (unggah berkas maksimal 20 MB).
- Terapkan HTTPS (mis. Let's Encrypt) dan uji: `nginx -t && systemctl reload nginx`.

## 5. Proses Latar (Queue & Scheduler)

Queue (notifikasi dikirim via `ShouldQueue`, `QUEUE_CONNECTION=database`):

```bash
cp deploy/supervisor.conf /etc/supervisor/conf.d/sisop-worker.conf
supervisorctl reread && supervisorctl update
```

Scheduler (pengingat review H-30/H-7/H-1 berjalan harian 07:00, terdaftar di `routes/console.php`):

```bash
crontab -u www-data -e
# Tambahkan isi deploy/crontab:
* * * * * cd /var/www/sisop && php artisan schedule:run >> /dev/null 2>&1
```

Log rotation:

```bash
cp deploy/logrotate.conf /etc/logrotate.d/sisop
```

Monitoring: pantau `storage/logs/laravel.log`, `storage/logs/worker.log`, dan tabel `failed_jobs` (`php artisan queue:failed`).

## 6. Backup & Restore

Skrip:

- `deploy/backup.sh` — `mysqldump --single-transaction --routines --triggers --events --quick` (gzip) + arsip `storage/app/private/sops` (tar.gz), retensi 30 hari, log di `backup.log`.
- `deploy/restore.sh` — restore dump DB dan arsip berkas ke target.

Contoh cron harian (01:15):

```cron
15 1 * * * APP_DIR=/var/www/sisop BACKUP_DIR=/var/backups/sisop DB_NAME=sisop DB_USER=sisop DB_PASSWORD=... /var/www/sisop/deploy/backup.sh
```

Uji restore (sudah pernah dijalankan pada data benchmark 1.000 SOP / 1.200 versi):

```bash
mysql -u root -e "CREATE DATABASE sisop_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
APP_DIR=/tmp/sisop-restore-test DB_USER=root DB_PASSWORD=... \
  deploy/restore.sh /var/backups/sisop/db/sisop-YYYYMMDD-HHMMSS.sql.gz \
                    /var/backups/sisop/files/sops-files-YYYYMMDD-HHMMSS.tar.gz \
                    sisop_restore_test
# Verifikasi jumlah baris tabel sops/sop_versions/users lalu hapus DB uji.
```

Hasil uji restore lokal: jumlah `sops`, `sop_versions`, `users`, dan berkas `storage/app/private/sops` pulih sesuai sumber.

## 7. Benchmark Performa (Fase 5.2)

Jalankan seeder benchmark (terpisah dari `DatabaseSeeder`):

```bash
php artisan db:seed --class=BenchmarkSeeder --force
# 1.000 SOP (published 1.0) + 200 draf revisi 1.1 = 1.200 versi.
```

Hasil pengukuran lokal (MySQL 9.6, 1.000 SOP; rata-rata 5 permintaan HTTP melalui endpoint `/api/v1/sops`, viewer):

| Skenario | Total | Rata-rata | Maksimum |
| :--- | ---: | ---: | ---: |
| `search=kalibrasi` (konten FULLTEXT, 100 cocok) | 100 | 51 ms | 149 ms |
| `search=tanggap darurat` (konten FULLTEXT, 100 cocok) | 100 | 26 ms | 29 ms |
| `search=SOP-BENCH-0500` | 1000 | 32 ms | 36 ms |
| Daftar halaman 1 (`per_page=15`) | 1000 | 23 ms | 24 ms |
| Daftar halaman 30 (`per_page=15`) | 1000 | 26 ms | 26 ms |

Semua jauh di bawah target < 2 detik. `EXPLAIN` menunjukkan:
- pencarian konten memakai indeks FULLTEXT `idx_sop_content_search` (subquery `IN` dimaterialisasi sekali — bukan subquery berkorelasi per baris);
- pencarian teks pada `sops` (kode/judul) memakai indeks FULLTEXT `idx_sop_search` dan fallback `LIKE` untuk potongan kode;
- daftar berhalaman memakai indeks `idx_sop_status`/primary dengan eager loading relasi.

## 8. Audit Keamanan (Checklist OWASP Laravel)

| Item | Status | Implementasi |
| :--- | :---: | :--- |
| Validasi semua input | ✅ | Form Request untuk semua endpoint API; validasi Livewire pada form web |
| Otorisasi setiap endpoint | ✅ | Policy `SopPolicy`/`SopVersionPolicy`, permission Spatie, `Gate::before` super-admin; diuji `AuthorizationTest` |
| Sanitasi HTML konten | ✅ | `ContentSanitizer` (Symfony HtmlSanitizer) allowlist rich text; blokir `script`/`iframe`/`img`/`form` |
| CSRF route web | ✅ | Middleware web Laravel (`ValidateCsrfToken`) aktif untuk semua route session |
| Rate limit login & reset password | ✅ | `throttle:login` (5/menit per email+IP), `throttle:password-reset` (5/menit per IP), plus throttle broker password |
| Berkas privat + signed URL | ✅ | Disk privat `sops`, unduhan via policy, signed route 5 menit, URL kedaluwarsa/tampered ditolak |
| Mass assignment | ✅ | Atribut `#[Fillable]` pada seluruh model |
| Stack trace tidak bocor | ✅ | `APP_DEBUG=false` di produksi; exception API dipetakan ke JSON envelope |
| Password & token | ✅ | Hash bcrypt, password di-hash via cast, token Sanctum, `active` middleware menolak akun nonaktif |
| Upload berkas | ✅ | Validasi MIME `pdf,docx` + maks 20 MB, nama file diacak (ULID), disk privat |

## 9. UAT (Ringkasan Verifikasi)

Seluruh skenario bagian 10 `docs/6_implementation_planning.md` telah diverifikasi otomatis via suite Pest (156 test) dan pengujian manual/endpoint termasuk editor rich text Quill di browser:

1. Super Admin mengelola pengguna, role, departemen, kategori; penghapusan ditolak (409) bila masih dipakai.
2. Author membuat SOP + draf 1.0, mengunggah PDF/DOCX, submit review; QA menerima notifikasi, approve/reject dengan catatan, lalu publish.
3. Viewer melihat SOP terbit, mengunduh berkas (tercatat audit log), melakukan acknowledge; SOP wajib muncul di pending sampai di-acknowledge.
4. Revisi minor (1.1) dan major (2.0): versi lama otomatis archived, tetap dapat diunduh; changelog wajib untuk versi > 1.0.
5. Pencarian teks (kode/judul/konten) + filter kategori/departemen/status berfungsi.
6. Transisi status ilegal → 409; viewer tidak dapat mengakses draf/berkas non-published (403/404).
7. Audit trail menampilkan pelaku, waktu, objek untuk create/update/workflow/download/acknowledge.
8. Daftar SOP 1.000 data < 2 detik (lihat tabel benchmark).
