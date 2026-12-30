# Arsitektur Sistem & Tech Stack

### 1. Pola Arsitektur
Sistem ini menggunakan arsitektur **Modular Monolith** dengan pola **MVC (Model-View-Controller)** yang diperluas menggunakan **Service-Repository Pattern** di Laravel. Hal ini menjaga agar *controller* tetap ramping (*thin controller*) dan logika bisnis (seperti *versioning* dan *approval workflow*) terisolasi dengan baik di dalam *Service Layer*.

```text
[ Client Browser / Mobile ]
            │
            ▼ (HTTPS / REST API)
[ Web Server (Nginx) ]
            │
            ▼
┌─────────────────────────────────────────────────────────┐
│                   Laravel Application                   │
│  ┌──────────────┐   ┌──────────────┐   ┌─────────────┐  │
│  │  Middleware  │-->│  Controller  │-->│   Service   │  │
│  │ (Auth, RBAC) │   │ (Validation) │   │ (Biz Logic) │  │
│  └──────────────┘   └──────────────┘   └──────┬──────┘  │
│                                     ┌─────────▼──────┐  │
│                                     │ Policy /       │  │
│                                     │ Authorization  │  │
│                                     └─────────┬──────┘  │
│                                               ▼         │
│  ┌──────────────┐   ┌──────────────┐   ┌─────────────┐  │
│  │ Queue Worker │<--│    Event /   │   │  Eloquent   │  │
│  │ (PDF/Notif)  │   │   Listener   │   │    Model    │  │
│  └──────────────┘   └──────────────┘   └──────┬──────┘  │
│  ┌──────────────┐                             │         │
│  │  Scheduler   │ (reminder review_due_date)  │         │
│  └──────────────┘                             │         │
└───────────────────────────────────────────────┼─────────┘
                                                │
                 ┌──────────────────────────────┼──────────────────┐
                 ▼                              ▼                  ▼
       [ MySQL Database ]            [ Storage (S3/Local) ]   [ Redis Cache ]
       (Metadata & Log)              (File PDF/Lampiran)      (Session, Cache,
                                                              Queue)
```

### 2. Rekomendasi Tech Stack
- **Backend Framework:** Laravel 13.x (PHP 8.3+, disarankan PHP 8.4 sesuai lingkungan lokal)
- **Database:** MySQL 8.0+ (mendukung *Full-Text Index* dan tipe data `JSON`; lingkungan lokal menggunakan MySQL 9.6)
- **Frontend (Pilih salah satu):**
  - *Opsi A (Fullstack Monolith):* Laravel Blade + Livewire / Alpine.js + Tailwind CSS.
  - *Opsi B (Decoupled / SPA):* Inertia.js + Vue 3 / React + Tailwind CSS.
- **Package Pendukung Laravel:**
  - `spatie/laravel-permission` (Manajemen Role & Permission)
  - `spatie/laravel-activitylog` (Audit Trail aktivitas user)
  - `barryvdh/laravel-dompdf` (Generate SOP dari teks ke format PDF siap cetak)
  - `laravel/sanctum` (Autentikasi API: cookie sesi untuk SPA, bearer token untuk aplikasi mobile)

### 3. Alur Kerja Penyimpanan File
File dokumen SOP (PDF/DOCX) **tidak disimpan** di folder `public/`. File disimpan di `storage/app/private/sops/{sop_id}/{version_id}/` (disk privat `sops`) atau layanan *Object Storage* (AWS S3 / MinIO). Aturan:
- Nama file fisik diacak (hash/ULID) untuk mencegah *path guessing*; nama asli disimpan di kolom `file_name`.
- Saat user yang berhak mengunduh/melihat file, Laravel memvalidasi Policy terlebih dahulu (viewer hanya untuk versi `published`/`archived`), mencatat aktivitas unduhan, lalu mengalirkan file menggunakan `Storage::download()` / `Storage::response()`.
- Untuk tautan berbagi sementara gunakan `URL::temporarySignedRoute(...)` dengan masa berlaku ±5 menit.
- Validasi unggahan: MIME PDF/DOCX, ukuran maksimal 20 MB, dan pemindaian nama berkas.

### 4. Komponen Pendukung
- **Workflow State Machine:** Transisi status versi divalidasi di `VersioningService` (hanya transisi yang sah dari tabel state machine SRS yang diizinkan) dan dibungkus `DB::transaction` saat *publish*.
- **Events & Listeners:** Event domain (`SopSubmitted`, `SopApproved`, `SopRejected`, `SopPublished`) memicu notifikasi database/email dan pencatatan activity log; pengiriman berat berjalan di queue.
- **Scheduler:** Perintah terjadwal harian untuk pengingat `review_due_date` dan pembersihan berkas draf yatim.
- **Cache:** Cache daftar kategori (tree) dan hasil query daftar SOP populer menggunakan Redis/File Cache; diinvalidasi saat ada perubahan data.
