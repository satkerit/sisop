# Sistem Manajemen SOP

Aplikasi manajemen Standar Operasional Prosedur (SOP) berbasis Laravel: REST API `/api/v1` untuk integrasi mobile/klien lain, serta antarmuka web Blade + Livewire + Alpine.js + Tailwind CSS dengan editor rich text Quill.

Spesifikasi lengkap tersedia di folder [`docs/`](docs).

## Fitur Utama

- Autentikasi web (sesi) dan API (Sanctum Bearer token), reset password, rate limit login, middleware akun aktif.
- RBAC 4 role: `super-admin`, `qa`, `author`, `viewer` (Spatie Permission).
- Master data departemen dan kategori SOP hierarkis (anti-siklus, guard hapus, cache tree).
- Master SOP dengan pencarian FULLTEXT MySQL (kode, judul, konten), filter, dan paginasi.
- Versioning `major.minor` dengan state machine `draft → in_review → approved → published → archived` (termasuk `rejected`), transaksi + row lock.
- Berkas SOP PDF/DOCX di disk privat, unduhan terotorisasi, signed URL 5 menit, ekspor PDF (DomPDF).
- Notifikasi database + mail via queue, pengingat review H-30/H-7/H-1, acknowledge wajib baca.
- Audit trail (Spatie Activity Log), ringkasan SOP ter-cache, dan antarmuka web Livewire.
- Sanitasi HTML konten dengan allowlist (`symfony/html-sanitizer`).

## Kebutuhan

- PHP 8.4 dengan ekstensi `pdo_mysql`, `mbstring`, `xml`, `zip`, `gd`, `fileinfo`, `intl`
- Composer 2
- MySQL 8.x/9.x
- Node.js 22+ dan npm

## Instalasi Lokal

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate
```

Buat database `sisop` dan `sisop_testing`, sesuaikan kredensial di `.env`, lalu:

```bash
php artisan migrate --seed
npm run build
php artisan serve
```

Akses aplikasi di `http://localhost:8000`.

### Akun Demo (Seeder)

| Role | Email | Password |
| :--- | :--- | :--- |
| Super Admin | `admin@sisop.local` | `password` |
| QA | `qa@sisop.local` | `password` |
| Author | `author@sisop.local` | `password` |
| Viewer | `viewer@sisop.local` | `password` |

> Ganti seluruh akun/password demo sebelum digunakan di produksi.

## Pengujian

Pastikan database `sisop_testing` tersedia (konfigurasi di `phpunit.xml`), lalu jalankan test secara berurutan (jangan paralel karena penggunaan FULLTEXT MySQL):

```bash
php artisan test
```

Format kode PHP:

```bash
vendor/bin/pint
```

Benchmark data besar (opsional):

```bash
php artisan db:seed --class=BenchmarkSeeder --force
```

## Deployment

Konfigurasi Nginx, Supervisor, cron scheduler, log rotation, backup/restore, checklist keamanan, hasil benchmark, dan ringkasan UAT tersedia di [`deploy/README.md`](deploy/README.md).

## Dokumentasi

- [SRS](docs/1_software_requirements_specification_srs.md)
- [Arsitektur & Tech Stack](docs/2_system_architecture_tech_stack.md)
- [Desain Database](docs/3_database_design_erd.md)
- [Spesifikasi API & Routing](docs/4_api_specification_routing.md)
- [Struktur Proyek & Rencana Implementasi](docs/5_laravel_project_structure_implementation_plan.md)
- [Rencana Implementasi Detail](docs/6_implementation_planning.md)
