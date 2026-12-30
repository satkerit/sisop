# Struktur Proyek Laravel & Rencana Implementasi

### 1. Rekomendasi Struktur Folder (`app/`)
Untuk menjaga kerapian kode jangka panjang, gunakan struktur direktori berikut:

```text
app/
├── Actions/                     # Single-purpose classes (opsional, mis. PublishSopVersion)
├── Enums/                       # SopVersionStatus, RoleEnum
├── Events/                      # SopSubmitted, SopApproved, SopRejected, SopPublished
├── Listeners/                   # Kirim notifikasi & catat activity log
├── Http/
│   ├── Controllers/Api/V1/      # Controller ramping (Auth, Category, Department, Sop, Version, User, ActivityLog, Notification)
│   ├── Requests/                # Form Request Validation (StoreSopRequest, UpdateVersionRequest, dll)
│   └── Resources/               # API Resource (SopResource, SopVersionResource, dll)
├── Jobs/                        # GenerateSopPdf, SendNotificationJob
├── Models/                      # Eloquent Models (Sop, SopVersion, SopCategory, Department, User, SopAcknowledgement)
├── Notifications/               # Notifikasi Email/Database (SopSubmitted, SopApproved, SopRejected, SopPublished, ReviewDueReminder)
├── Policies/                    # Otorisasi (SopPolicy, SopVersionPolicy)
├── Services/                    # Logika bisnis utama
│   ├── SopService.php           # Handle pembuatan SOP, metadata, pencarian
│   ├── VersioningService.php    # Duplikasi versi, penomoran otomatis, state machine workflow
│   ├── FileStorageService.php   # Upload & secure download (private disk)
│   └── AcknowledgementService.php # Konfirmasi baca & laporan
└── Console/Commands/            # ReviewDueReminderCommand (dijadwalkan)
database/
├── migrations/                  # Urutan sesuai dokumen ERD (circular FK ditangani ALTER TABLE)
└── seeders/                     # RolePermissionSeeder, DepartmentSeeder, AdminUserSeeder
routes/
└── api.php                      # Prefix /api/v1
```

### 2. Tahapan Implementasi (Roadmap)
- **Fase 1 (Pondasi):** Setup proyek Laravel 13 (PHP 8.3+), konfigurasi MySQL & Redis/queue, autentikasi (Sanctum, login/logout/reset password), migration sesuai urutan ERD (termasuk `departments`, `users.department_id`, FK `current_version_id` via ALTER TABLE), Model + relasi, dan RBAC (`spatie/laravel-permission` + seeder role/permission).
- **Fase 2 (Core Feature):** CRUD Kategori hierarkis (guard siklus & hapus), CRUD Departemen, CRUD Master SOP + metadata (termasuk `PATCH /sops/{id}`), upload berkas ke *Private Storage* (`storage/app/private/sops/`), validasi PDF/DOCX maks 20 MB, dan resource API.
- **Fase 3 (Workflow & Versioning):** Implementasi state machine di `VersioningService` (`draft` -> `in_review` -> `approved` -> `published` -> `archived`, `rejected` dengan `rejection_note`), penomoran versi otomatis (`minor`/`major`), penyalinan konten versi terbit, pengarsipan versi lama + update `current_version_id` dalam transaksi, endpoint `approve/reject/publish/archive`.
- **Fase 4 (Notifikasi & Tracking):** Event/Listener + Queue Worker untuk notifikasi email/database (`SopSubmitted`, `SopApproved`, `SopRejected`, `SopPublished`), Scheduler pengingat `review_due_date`, fitur *Read & Acknowledge* + laporan (`pending-acknowledgements`, `acknowledgements`), audit trail (`spatie/laravel-activitylog`) + endpoint `activity-logs`, cache kategori & daftar SOP.
- **Fase 5 (Testing & Deployment):** Feature Test (PHPUnit/Pest) mencakup RBAC tiap endpoint, transisi status ilegal ditolak (`409`), akses berkas privat & signed URL, full-text search, acknowledge unik per versi; optimasi indexing MySQL, pengujian performa 1.000 SOP (< 2 detik), serta checklist deployment (Nginx, queue worker, scheduler cron, backup harian DB & storage, `.env` produksi).
