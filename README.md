<div align="center">

# Sistem Manajemen SOP

Aplikasi web dan REST API untuk menyusun, meninjau, menerbitkan, dan mendistribusikan Standar Operasional Prosedur.

[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9?style=flat-square)](https://livewire.laravel.com)
[![MySQL](https://img.shields.io/badge/MySQL-9-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com)
[![Tests](https://img.shields.io/badge/tests-156%20passed-2E7D32?style=flat-square)](tests)
[![API](https://img.shields.io/badge/API-v1-1F2937?style=flat-square)](docs/4_api_specification_routing.md)

[Fitur](#fitur) · [Arsitektur](#arsitektur) · [Instalasi](#instalasi-lokal) · [API](#api-v1) · [Pengujian](#pengujian) · [Deployment](#deployment) · [Dokumentasi](#dokumentasi)

</div>

Sistem Manajemen SOP mengelola siklus hidup SOP dari draf hingga arsip dalam satu tempat. Tim internal dapat menyusun konten rich text, melampirkan dokumen PDF atau DOCX, menjalankan review berjenjang, menerbitkan versi baru, dan memantau konfirmasi baca karyawan. Semua perubahan tercatat dalam audit trail, sedangkan berkas disimpan di penyimpanan privat dan hanya dapat diunduh oleh pengguna berwenang.

## Fitur

| Modul | Cakupan |
| :--- | :--- |
| Manajemen SOP | Kategori hierarkis, kode SOP, departemen pemilik, pencarian FULLTEXT MySQL, filter, paginasi, soft delete, dan restore. |
| Versioning | Nomor versi `major.minor`, alur `draft -> in_review -> approved -> published -> archived`, penolakan dengan catatan, tanggal efektif, jadwal review, dan changelog. |
| Dokumen | Editor rich text Quill 2, sanitasi HTML dengan allowlist, unggah PDF/DOCX ke disk privat, unduhan terotorisasi, signed URL 5 menit, dan ekspor PDF DomPDF. |
| Kolaborasi dan kepatuhan | RBAC 4 role, acknowledge wajib baca, notifikasi database dan email, pengingat review H-30/H-7/H-1, serta activity log. |
| Antarmuka dan API | Dashboard dan halaman kerja Livewire, pencarian dan filter, manajemen pengguna, REST API `/api/v1` dengan autentikasi Sanctum. |

## Arsitektur

```mermaid
flowchart TB
    WEB["Web UI<br/>Blade, Livewire, Alpine.js"] --> HTTP["Controllers, Form Request, Policy"]
    CLIENT["Klien API<br/>Sanctum Bearer Token"] --> API["REST API /api/v1"]
    API --> HTTP
    HTTP --> SVC["Service Layer"]
    SVC --> DB[("MySQL<br/>FULLTEXT Index")]
    SVC --> FS[("Private Storage<br/>PDF, DOCX")]
    SVC --> EV["Events"]
    EV --> NOTIF["Notifikasi Database dan Email"]
    EV --> LOG["Activity Log"]
    SCHED["Scheduler<br/>ReviewReminderCommand"] --> NOTIF
```

### Alur Versi

```mermaid
stateDiagram-v2
    state "Draft" as draft
    state "In Review" as in_review
    state "Approved" as approved
    state "Rejected" as rejected
    state "Published" as published
    state "Archived" as archived

    [*] --> draft
    draft --> in_review: submit
    rejected --> in_review: submit ulang
    in_review --> approved: approve
    in_review --> rejected: reject dengan catatan wajib
    approved --> published: publish dengan effective_date wajib
    published --> archived: archive
    archived --> [*]

    note right of published
        Versi major atau minor baru dibuat sebagai draft
        dengan menyalin konten versi published aktif.
    end note
```

Setiap transisi status dijalankan dalam transaksi database dengan row lock. Transisi yang tidak sah mengembalikan HTTP `409 Conflict`.

## Teknologi

| Lapisan | Teknologi |
| :--- | :--- |
| Backend | PHP 8.3+ (diuji pada 8.4), Laravel 13 |
| Database | MySQL 8.x atau 9.x dengan FULLTEXT index |
| Frontend | Blade, Livewire 4, Alpine.js, Tailwind CSS 4, Quill 2, Vite 7 |
| Autentikasi dan akses | Laravel Sanctum, Spatie Laravel Permission |
| Dokumen | barryvdh/laravel-dompdf, symfony/html-sanitizer |
| Audit dan notifikasi | Spatie Laravel Activity Log, Laravel Notifications dengan queue |
| Pengujian | Pest 4 |

## Instalasi Lokal

### Kebutuhan

- PHP 8.3 atau lebih baru dengan ekstensi `pdo_mysql`, `mbstring`, `xml`, `zip`, `gd`, `fileinfo`, dan `intl`
- Composer 2
- MySQL 8.x atau 9.x
- Node.js 20.19+ atau 22+ dan npm

### Langkah

1. Clone repositori.

   ```bash
   git clone https://github.com/satkerit/sisop.git
   cd sisop
   ```

2. Pasang dependensi PHP dan JavaScript.

   ```bash
   composer install
   npm install
   ```

3. Siapkan environment.

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Di Windows PowerShell, gunakan `Copy-Item .env.example .env` untuk menyalin berkas environment.

4. Buat database `sisop` dan `sisop_testing` di MySQL, lalu sesuaikan kredensial `DB_*` pada `.env`.

5. Jalankan migrasi, seeder, dan build aset.

   ```bash
   php artisan migrate --seed
   npm run build
   ```

6. Jalankan aplikasi.

   ```bash
   php artisan serve
   ```

   Aplikasi tersedia di `http://localhost:8000`. Untuk mengirim email melalui queue dan menjalankan scheduler di lingkungan lokal:

   ```bash
   php artisan queue:work
   php artisan schedule:work
   ```

### Akun Demo

Seeder membuat empat akun untuk mencoba setiap role.

| Role | Email | Password | Akses utama |
| :--- | :--- | :--- | :--- |
| Super Admin | `admin@sisop.local` | `password` | Seluruh modul dan pengaturan akses |
| QA | `qa@sisop.local` | `password` | Review, approve, reject, publish, archive, kelola SOP dan kategori |
| Author | `author@sisop.local` | `password` | Buat dan ubah SOP, buat versi, submit review |
| Viewer | `viewer@sisop.local` | `password` | Lihat SOP terbit, unduh berkas, konfirmasi baca |

> Ganti seluruh akun dan password demo sebelum aplikasi digunakan di produksi.

## API v1

REST API tersedia dengan prefix `/api/v1` dan autentikasi Bearer token melalui Laravel Sanctum. Respons memakai envelope yang konsisten:

```json
{
  "success": true,
  "message": "...",
  "data": {},
  "meta": {}
}
```

Kode error divalidasi secara terpusat: `401` untuk autentikasi, `403` untuk otorisasi, `404` untuk data tidak ditemukan, `409` untuk konflik transisi status, `422` untuk validasi, dan `429` untuk rate limit.

| Grup endpoint | Fungsi |
| :--- | :--- |
| `/auth/*` | Login, logout, profil, ubah password, lupa dan reset password |
| `/sops/*` | Daftar, detail, buat, ubah, hapus, restore, dan laporan acknowledgement |
| `/sops/{sop}/versions`, `/versions/{version}/*` | Versi, workflow, unduhan, ekspor PDF, acknowledge |
| `/categories`, `/departments`, `/users`, `/roles`, `/permissions` | Master data dan manajemen akses |
| `/notifications`, `/me/pending-acknowledgements`, `/activity-logs` | Notifikasi, daftar bacaan tertunda, dan audit trail |

Kontrak lengkap setiap endpoint, payload, dan contoh respons tersedia di [Spesifikasi API dan Routing](docs/4_api_specification_routing.md).

## Pengujian

Pastikan database `sisop_testing` tersedia sesuai konfigurasi di `phpunit.xml`. Jalankan suite secara berurutan karena pengujian pencarian memakai FULLTEXT MySQL dan tidak aman dijalankan paralel pada database yang sama.

```bash
php artisan test
```

Hasil saat ini: **156 test lulus** dengan **1.374 assertion**.

Perintah pendukung:

```bash
vendor/bin/pint

php artisan db:seed --class=BenchmarkSeeder --force
```

`BenchmarkSeeder` membuat 1.000 SOP beserta versinya untuk menguji pencarian dan paginasi pada data besar. Hasil benchmark dan checklist keamanan tersedia di [Panduan Deployment](deploy/README.md).

## Struktur Proyek

```text
app/
├── Console/Commands/       ReviewReminderCommand
├── Enums/                  RoleEnum, SopVersionStatus
├── Events/ dan Listeners/  Event workflow dan notifikasi
├── Http/                   Controller API dan Web, Form Request, Resource
├── Livewire/               Komponen antarmuka web
├── Models/                 User, Department, SopCategory, Sop, SopVersion, SopAcknowledgement
├── Notifications/          Notifikasi database dan email
├── Policies/               Otorisasi SOP dan versi
└── Services/               SopService, VersioningService, FileStorageService, dan lainnya
database/
├── migrations/             Skema database
├── factories/              Factory pengujian
└── seeders/                Role, admin, demo, dan benchmark
deploy/                     Nginx, Supervisor, cron, backup, dan panduan produksi
docs/                       SRS, arsitektur, ERD, API, dan rencana implementasi
resources/                  Blade, Livewire views, CSS, dan JavaScript
routes/                     Route web dan API v1
tests/                      Pengujian Pest
```

## Deployment

Panduan produksi mencakup konfigurasi Nginx, Supervisor untuk queue worker, cron scheduler, log rotation, skrip backup dan restore, checklist keamanan, hasil benchmark, serta ringkasan UAT.

- [Panduan Deployment](deploy/README.md)
- [Nginx](deploy/nginx.conf)
- [Supervisor](deploy/supervisor.conf)
- [Crontab](deploy/crontab)
- [Logrotate](deploy/logrotate.conf)
- [Backup](deploy/backup.sh) dan [Restore](deploy/restore.sh)

## Dokumentasi

| Dokumen | Isi |
| :--- | :--- |
| [SRS](docs/1_software_requirements_specification_srs.md) | Kebutuhan fungsional, non-fungsional, peran, dan aturan bisnis |
| [Arsitektur dan Tech Stack](docs/2_system_architecture_tech_stack.md) | Rancangan arsitektur dan teknologi |
| [Desain Database](docs/3_database_design_erd.md) | ERD, relasi, dan skema SQL |
| [Spesifikasi API dan Routing](docs/4_api_specification_routing.md) | Kontrak REST API `/api/v1` dan route web |
| [Struktur Proyek dan Rencana Implementasi](docs/5_laravel_project_structure_implementation_plan.md) | Struktur direktori dan rencana kerja |
| [Rencana Implementasi Detail](docs/6_implementation_planning.md) | Tahapan implementasi, acceptance criteria, dan checklist |
