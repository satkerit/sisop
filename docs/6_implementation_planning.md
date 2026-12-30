# Rencana Implementasi Detail — Sistem Manajemen SOP

Dokumen ini menjabarkan rencana eksekusi teknis dari spesifikasi pada dokumen `1`–`5` menjadi tugas yang dapat dikerjakan, diverifikasi, dan dilacak progresnya.

### 1. Tujuan & Ruang Lingkup
- Menyediakan urutan kerja, artefak kode, kriteria selesai (*acceptance criteria*), dan estimasi untuk membangun Sistem Manajemen SOP.
- Mencakup backend Laravel 13 (REST API `/api/v1`), tampilan web (Blade + Livewire + Alpine.js + Tailwind CSS), database MySQL, penyimpanan berkas privat, queue/scheduler, pengujian, dan deployment.
- Tidak mencakup infrastruktur cloud khusus (S3/MinIO disiapkan sebagai opsi disk), integrasi SSO, dan aplikasi mobile native (hanya API-nya yang disiapkan).

### 2. Referensi Dokumen
| Dokumen | Peran dalam implementasi |
| :--- | :--- |
| `1_software_requirements_specification_srs.md` | Sumber kebenaran kebutuhan fungsional, RBAC, state machine, dan NFR. |
| `2_system_architecture_tech_stack.md` | Pola arsitektur, stack, package, dan alur penyimpanan berkas. |
| `3_database_design_erd.md` | Skema SQL, indeks, full-text search, dan urutan migration. |
| `4_api_specification_routing.md` | Kontrak endpoint, hak akses, format respons, dan status code. |
| `5_laravel_project_structure_implementation_plan.md` | Struktur folder `app/` dan roadmap kasar 5 fase. |

### 3. Prasyarat & Lingkungan
| Komponen | Nilai / Syarat | Status Lingkungan |
| :--- | :--- | :--- |
| PHP | 8.3+ (disarankan 8.4), ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd` | PHP 8.4.12 tersedia |
| Composer | 2.x | 2.10.3 tersedia |
| MySQL | 8.0+ (lokal 9.6), database `sisop` + `sisop_testing` | MySQL 9.6 tersedia (Laragon) |
| Node.js / npm | Untuk build aset Tailwind/Alpine (jika diperlukan) | Perlu verifikasi `node -v` |
| Queue & Cache | `database` (default lokal) atau Redis | Redis opsional |
| Skill graphify | Terpasang di `~/.agents/skills/graphify` (`SKILL.md` + `references/`) | Terpasang |

### 4. Keputusan Teknis Awal (ADR Ringkas)
| # | Keputusan | Alasan |
| :--- | :--- | :--- |
| 1 | Frontend **Opsi A**: Blade + Livewire + Alpine.js + Tailwind CSS; REST API tetap tersedia untuk mobile | Monolit penuh lebih sederhana dirawat satu tim, tidak perlu build SPA terpisah; API `/api/v1` tetap kontrak resmi. |
| 2 | Autentikasi: sesi web untuk UI, **Sanctum Bearer token** untuk `/api/v1` | Mendukung SPA/mobile tanpa menambah guard baru. |
| 3 | Berkas di disk privat `sops` (`storage/app/private/sops/{sop_id}/{version_id}/{ulid}.{ext}`), nama asli di `file_name` | Mencegah akses langsung; unduhan selalu lewat Policy. |
| 4 | Konten HTML disanitasi saat disimpan dengan allowlist tag/atribut (HTMLPurifier/`mews/purifier` atau `symfony/html-sanitizer`) | Mitigasi XSS dari rich text editor. |
| 5 | Pencarian = `MATCH ... AGAINST` pada `sops(sop_code,title)` dan `sop_versions(content)` + fallback `LIKE` kode SOP | Sesuai indeks FULLTEXT di ERD; menghindari batasan token minimum MySQL. |
| 6 | Semua transisi status hanya lewat `VersioningService` dalam transaksi + `lockForUpdate` | Mencegah *race condition* dan transisi ilegal. |
| 7 | Event domain dikirim setelah transaksi berhasil (`DB::afterCommit`), notifikasi lewat queue | Konsistensi data dan respons cepat. |
| 8 | Format versi `major.minor` (integer), bump `minor` menambah angka belakang, `major` menambah depan & reset minor ke 0 | Sesuai SRS; urutan riwayat diurutkan berdasarkan `id`/`created_at`, bukan string versi. |

### 5. Strategi Eksekusi & Estimasi
Total estimasi: **±21 hari kerja** (1 developer; 4–5 minggu kalender).

| Fase | Estimasi | Output Utama | Gate Keluar |
| :--- | :--- | :--- | :--- |
| 0. Persiapan | 1 hari | Proyek Laravel berjalan, package & `.env` siap | `php artisan about` & koneksi DB OK |
| 1. Pondasi | 3 hari | Migration, Model, RBAC, Auth API/Web, seeder | Test auth & RBAC hijau |
| 2. Core Feature | 5 hari | Kategori, Departemen, SOP, Upload/Search, UI dasar | Test CRUD & pencarian hijau |
| 3. Workflow & Versioning | 5 hari | State machine, versioning, publish/archive, UI workflow | Test transisi & versioning hijau |
| 4. Notifikasi & Tracking | 4 hari | Event/Notif, acknowledge, audit log, scheduler, PDF | Test notifikasi/ack/audit hijau |
| 5. Testing & Deployment | 3 hari | Suite test lengkap, uji performa, checklist deploy | Semua test hijau, benchmark < 2 detik |

Setiap tugas di bawah memakai format checkbox `[ ]` agar bisa dicentang selama pengerjaan.

---

### 6. Rencana Detail per Fase

#### Fase 0 — Persiapan Proyek (1 hari)
- [x] **0.1** Inisialisasi repositori Git di root proyek, tambahkan `.gitignore` (termasuk `graphify-out/`, `storage/app/private/sops/*`, `.env`).
- [x] **0.2** Pasang skeleton Laravel 13 di folder sementara lalu salin ke root proyek agar folder `docs/` tetap utuh (atau `composer create-project laravel/laravel:^13.0` di direktori kerja terpisah lalu pindahkan `docs/`).
- [x] **0.3** Konfigurasi `.env`: `APP_NAME`, `APP_LOCALE=id`, `APP_TIMEZONE=Asia/Jakarta`, DB `sisop`/`sisop_testing`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, disk privat `sops` di `config/filesystems.php` (`root => storage_path('app/private/sops')`).
- [x] **0.4** Install package: `composer require spatie/laravel-permission spatie/laravel-activitylog barryvdh/laravel-dompdf laravel/sanctum`, lalu publish config & migration-nya. Opsional: `composer require mews/purifier` (sanitasi HTML).
- [x] **0.5** Pasang frontend: `livewire/livewire`, Tailwind CSS, Alpine.js; pilih rich text editor (Tiptap/Quill) untuk konten SOP.
- [x] **0.6** Siapkan Pest PHP untuk pengujian, konfigurasi `phpunit.xml` memakai database `sisop_testing` (atau SQLite in-memory untuk unit test).
- [x] **0.7** Verifikasi `php artisan migrate`, `php artisan storage:link` (tidak wajib untuk disk privat), dan `npm run dev`/`build`.

**Gate Fase 0:** Aplikasi dapat dijalankan (`php artisan serve`), koneksi DB berhasil, semua package terdaftar.

#### Fase 1 — Pondasi: Database, Model, RBAC, Auth (3 hari)
**Migration (urutan aktual Laravel):**
- [x] **1.1** Pertahankan migration default Laravel (users, cache, jobs, notifications).
- [x] **1.2** `create_departments_table` (name unique, code unique).
- [x] **1.3** `add_department_and_active_to_users_table` (FK `department_id` nullable `ON DELETE SET NULL`, `is_active` default true).
- [x] **1.4** `create_sop_categories_table` (self FK `parent_id` `ON DELETE SET NULL`, slug unique, `idx_parent`).
- [x] **1.5** `create_sops_table` (tanpa FK `current_version_id`; unique `sop_code`; FULLTEXT `idx_sop_search (sop_code, title)`).
- [x] **1.6** `create_sop_versions_table` (ENUM status, `rejection_note`, `file_path`, `file_name`, `submitted_at`, `approved_by/at`, `published_at`, FULLTEXT `idx_sop_content_search (content)`, unique `(sop_id, version_number)`).
- [x] **1.7** `add_current_version_fk_to_sops_table` (`ALTER TABLE` FK `ON DELETE SET NULL`).
- [x] **1.8** `create_sop_acknowledgements_table` (unique `(sop_version_id, user_id)`).
- [x] **1.9** Jalankan migration package (permission, activitylog, sanctum).

**Model, Enum, Factory, Seeder:**
- [x] **1.10** Model: `Department`, `User` (`HasRoles`, relasi department), `SopCategory` (`parent`/`children` rekursif, scope tree), `Sop` (`SoftDeletes`, relasi category/department/creator/currentVersion/versions/acknowledgements), `SopVersion` (relasi sop/creator/approver/acknowledgements, casts `approval_status => SopVersionStatus::class`, tanggal), `SopAcknowledgement`.
- [x] **1.11** Enum `App\Enums\SopVersionStatus` (`draft, in_review, approved, rejected, published, archived`) + method transisi sah; `RoleEnum` (`super-admin, qa, author, viewer`).
- [x] **1.12** Factory: `DepartmentFactory`, `UserFactory` (state per role), `SopCategoryFactory`, `SopFactory`, `SopVersionFactory` (state status).
- [x] **1.13** Seeder: `RolePermissionSeeder` (4 role + daftar permission di SRS), `DepartmentSeeder`, `AdminUserSeeder`, `DemoCategorySeeder` (opsional).
- [x] **1.14** Auth API: `AuthController` (`login` rate-limited 5/menit, `logout`, `me`, `forgotPassword`, `resetPassword`, `updatePassword`) + Form Request + API Resource `UserResource`.
- [x] **1.15** Auth web: halaman login/logout/reset password (Livewire/Blade) dengan middleware `auth` & `guest`.
- [x] **1.16** Daftarkan middleware/permission binding (`spatie`), siapkan `SopPolicy`/`SopVersionPolicy` kerangka.
- [x] **1.17** Test: `tests/Feature/Auth/AuthTest.php` (login sukses/gagal, throttle, reset password), `RolePermissionTest.php` (seeder & assignment role).

**Gate Fase 1:** `migrate:fresh --seed` sukses; login menghasilkan token & profil berisi role/permission; endpoint terproteksi mengembalikan `401`.

#### Fase 2 — Core Feature: Kategori, Departemen, SOP, Berkas, Pencarian (5 hari)
- [x] **2.1** `CategoryService`: bangun tree rekursif, generate slug unik, validasi anti-siklus (`parent_id` bukan diri sendiri/keturunan), guard hapus (tolak `409` bila punya anak atau dipakai SOP), invalidasi cache `categories.tree`.
- [x] **2.2** `CategoryController` API (`GET` tree, `POST`, `PUT`, `DELETE`) + `CategoryRequest` + `CategoryResource`; halaman Livewire manajemen kategori.
- [x] **2.3** `DepartmentController` API (CRUD) + request/resource + guard hapus (`409` bila dipakai user/SOP); halaman Livewire.
- [x] **2.4** `FileStorageService`: `store(SopVersion, UploadedFile)` → `sops/{sop_id}/{version_id}/{ulid}.{ext}` di disk `sops`, simpan `file_path` & `file_name`; `delete(SopVersion)`; `download(SopVersion)` via `Storage::disk('sops')->download()`; validasi MIME PDF/DOCX (`mimes:pdf,docx`, maks 20 MB).
- [x] **2.5** `SopService::create(array $data, User $actor)`: transaksi membuat `Sop` + `SopVersion` v1.0 berstatus `draft` (opsional konten/berkas awal) + activity log `created`.
- [x] **2.6** `SopService::update(Sop, array $data)`: metadata (`title`, `description`, `category_id`, `department_id`); `requires_acknowledgement` hanya untuk QA/Super Admin.
- [x] **2.7** `SopService::delete()` soft delete, `restore()` (Super Admin); daftar SOP memakai `SoftDeletes` default.
- [x] **2.8** `SopService::list(array $filters)`: filter `category_id`, `department_id`, `status`, `requires_acknowledgement`, `search`, paginasi; scope viewer hanya SOP dengan `current_version_id` published; `search` FULLTEXT + fallback `sop_code LIKE`.
- [x] **2.9** `SopController` API (`GET /sops`, `POST`, `GET /{id}`, `PATCH`, `DELETE`, `POST /{id}/restore`) + `StoreSopRequest`/`UpdateSopRequest` (regex `sop_code` e.g. `^[A-Z0-9]+(-[A-Z0-9]+)*$`, unique), `SopResource`, `SopDetailResource`.
- [x] **2.10** Halaman Livewire: daftar SOP (filter/pencarian/paginasi), detail SOP (metadata + versi aktif + tombol download/acknowledge), form buat/ubah SOP.
- [x] **2.11** Test: `CategoryTest`, `DepartmentTest`, `SopTest` (CRUD + validasi + role), `SopSearchTest` (fulltext kode/judul/konten + filter), `SopFileTest` (jenis file, ukuran, akses viewer vs internal, file tersimpan di disk privat).

**Gate Fase 2:** Semua CRUD berjalan dengan RBAC; search menemukan konten dari versi published; viewer tidak dapat melihat draf (`403`/`404`); berkas tidak dapat diakses tanpa autentikasi.

#### Fase 3 — Workflow & Versioning (5 hari)
- [x] **3.1** `VersioningService::nextVersionNumber(Sop $sop, string $bump): string` — parse `major.minor`; `minor` → `major.(minor+1)`; `major` → `(major+1).0`; ambil basis versi terbit/terbaru.
- [x] **3.2** `VersioningService::createNewVersion(Sop, User, string $bump): SopVersion` — salin `content` (dan tanggal bila relevan) dari versi published aktif, status `draft`, `changelog` kosong, catat activity log.
- [x] **3.3** `VersioningService::updateDraft(SopVersion, array $data, ?UploadedFile $file)` — hanya status `draft`/`rejected`; ubah `content`, `changelog`, `effective_date`, `review_due_date`, unggah/ganti/hapus berkas via `FileStorageService`.
- [x] **3.4** `VersioningService::deleteDraft(SopVersion)` — hanya status `draft`; hapus berkas fisik terkait.
- [x] **3.5** `VersioningService::submit(SopVersion, User)` — `draft|rejected` → `in_review`; validasi konten atau berkas tersedia; `changelog` wajib untuk versi ≠ 1.0; isi `submitted_at`; dispatch event `SopSubmitted`.
- [x] **3.6** `VersioningService::approve(SopVersion, User)` — `in_review` → `approved`; isi `approved_by`, `approved_at`; event `SopApproved`.
- [x] **3.7** `VersioningService::reject(SopVersion, User, string $note)` — `in_review` → `rejected`; `rejection_note` wajib; event `SopRejected`.
- [x] **3.8** `VersioningService::publish(SopVersion, User)` — `approved` → `published` dalam `DB::transaction` + `lockForUpdate` pada `sops`: wajib `effective_date`; arsipkan versi `published` lama → `archived`; set `sops.current_version_id`, `published_at`; event `SopPublished`.
- [x] **3.9** `VersioningService::archive(SopVersion, User)` — `published` → `archived`; `sops.current_version_id = NULL`; activity log.
- [x] **3.10** Exception domain `InvalidStatusTransitionException` (dipetakan ke HTTP `409`), seluruh transisi memakai guard `SopVersionStatus::canTransitionTo()`.
- [x] **3.11** Controller & route: `VersionController` (`GET /sops/{id}/versions`, `POST /sops/{id}/versions`, `GET/PATCH/DELETE /versions/{id}`), `VersionWorkflowController` (`submit`, `approve`, `reject`, `publish`, `archive`), `VersionDownloadController` (`download`, `pdf`), `AcknowledgementController` (`acknowledge`); Form Request: `StoreVersionRequest`, `UpdateVersionRequest`, `RejectVersionRequest`, `PublishVersionRequest`.
- [x] **3.12** Policy `SopVersionPolicy`: view, update, delete, submit, approve, reject, publish, archive, download, acknowledge; sertakan aturan visibilitas viewer (`published`/`archived` saja).
- [x] **3.13** Halaman Livewire: riwayat versi, form revisi (pilih bump minor/major), editor konten + unggah berkas, tombol aksi workflow (submit/approve/reject dengan catatan/publish dengan effective_date/archive) + konfirmasi.
- [x] **3.14** Test `VersionWorkflowTest`: happy path 1.0 → submit → approve → publish; setiap transisi ilegal → `409`; reject tanpa catatan → `422`; resubmit setelah rejected; publish mengarsipkan versi lama & update `current_version_id`; bump versi `1.0→1.1`, `1.1→2.0`; changelog wajib > 1.0; delete draft-only.

**Gate Fase 3:** Skenario end-to-end pembuatan SOP hingga publish berjalan lewat API & UI; seluruh transisi ilegal tertolak `409`; versi lama berstatus `archived` dan dapat diunduh.

#### Fase 4 — Notifikasi, Acknowledge, Audit Trail, PDF (4 hari)
- [x] **4.1** Event & Listener: `SopSubmitted` → notifikasi ke pemilik permission `versions.approve` (QA/Super Admin); `SopApproved`/`SopRejected` → ke `created_by` versi; `SopPublished` → ke pengguna aktif di departemen SOP.
- [x] **4.2** Notification class (`database` + `mail`, `ShouldQueue`): `SopSubmittedNotification`, `SopApprovedNotification`, `SopRejectedNotification`, `SopPublishedNotification`, `ReviewDueReminderNotification`; gunakan queue (`QUEUE_CONNECTION=database`).
- [x] **4.3** `NotificationController` API: `GET /notifications` (filter unread), `POST /notifications/{id}/read`, `POST /notifications/read-all`; halaman Livewire daftar notifikasi + badge.
- [x] **4.4** Scheduler: command `sop:review-reminders` (daftar `sop_versions` published dengan `review_due_date` mendatang; pengingat H-30/H-7/H-1; dedup via cache key per versi+hari) didaftarkan di `routes/console.php`/`bootstrap/app.php` harian 07:00.
- [x] **4.5** `AcknowledgementService`: `acknowledge(SopVersion, User)` (hanya versi `published` yang menjadi `current_version_id`; idempoten; unique constraint), `pendingFor(User)` (query SOP `requires_acknowledgement` published yang belum di-ack), `report(Sop, filter)`.
- [x] **4.6** Endpoint: `POST /versions/{id}/acknowledge`, `GET /me/pending-acknowledgements`, `GET /sops/{id}/acknowledgements`; halaman Livewire tombol "Saya sudah membaca" + halaman laporan acknowledgement.
- [x] **4.7** Audit trail: pastikan seluruh aksi penting memanggil activity log (create/update/delete SOP, semua transisi versi, upload/unduh berkas, acknowledge); `ActivityLogController@index` dengan filter (`log_name`, `event`, `causer_id`, `subject_type`, `subject_id`, `date_from`, `date_to`) + resource + halaman Livewire.
- [x] **4.8** PDF export via `barryvdh/laravel-dompdf`: `GET /versions/{version_id}/pdf` (Policy sama dengan download; konten HTML → PDF letter/A4) dan/atau job `GenerateSopPdfJob` bila dibuat asinkron.
- [x] **4.9** Cache: `categories.tree` (invalidasi saat CRUD kategori) dan cache ringkasan daftar SOP; gunakan driver database/redis.
- [x] **4.10** Test: `NotificationTest` (`Notification::fake`, `Queue::fake`), `AcknowledgementTest` (idempoten, versi baru perlu ack ulang, laporan pending/acknowledged), `ActivityLogTest`, `ReviewReminderCommandTest` (command berjalan & tidak duplikat), `SopPdfTest`.

**Gate Fase 4:** Notifikasi masuk ke database/queue untuk tiap event; acknowledge tercatat unik; audit log terisi; command reminder terjadwal; export PDF berfungsi.

#### Fase 5 — Testing, Performa, Deployment (3 hari)
- [x] **5.1** Lengkapi suite Pest: `AuthorizationTest` (matriks role × endpoint), seluruh feature test fase 1–4, uji edge case (soft-deleted SOP, kategori bersiklus, berkas > 20 MB, transisi ganda/bersamaan).
- [x] **5.2** Seeder benchmark 1.000 SOP + versi; ukur waktu respons `GET /api/v1/sops?search=...` dan daftar berhalaman; jalankan `EXPLAIN` untuk memastikan indeks terpakai; target < 2 detik.
- [x] **5.3** Audit keamanan (checklist OWASP Laravel): validasi semua input (Form Request), Policy di setiap endpoint, sanitasi HTML konten, CSRF untuk route web, rate limit login, file privat + signed URL 5 menit, `$fillable`/`$guarded` lengkap, tidak ada kebocoran stack trace (`APP_DEBUG=false`).
- [x] **5.4** Siapkan konfigurasi deploy: Nginx root ke `/public`, PHP-FPM, permission `storage/` & `bootstrap/cache`, `.env` produksi, `php artisan optimize` (`config:cache`, `route:cache`, `view:cache`, `event:cache`), `php artisan migrate --force`.
- [x] **5.5** Proses latar: Supervisor menjalankan `php artisan queue:work --tries=3 --timeout=90`; cron `* * * * * php artisan schedule:run`; log rotation.
- [x] **5.6** Backup harian: `mysqldump --single-transaction` + arsip `storage/app/private/sops`, retensi 30 hari, uji restore sekali.
- [x] **5.7** Jalankan UAT skenario di bagian 10 dan tandai kriteria penerimaan akhir.

---

### 7. Daftar Artefak Kode Utama
| Layer | Artefak |
| :--- | :--- |
| **Models** | `Department`, `User`, `SopCategory`, `Sop`, `SopVersion`, `SopAcknowledgement` |
| **Enums** | `SopVersionStatus`, `RoleEnum` |
| **Services** | `SopService`, `VersioningService`, `FileStorageService`, `AcknowledgementService`, (opsional `CategoryService`) |
| **Controllers API (V1)** | `AuthController`, `CategoryController`, `DepartmentController`, `SopController`, `VersionController`, `VersionWorkflowController`, `VersionDownloadController`, `AcknowledgementController`, `NotificationController`, `ActivityLogController`, `UserController`, `RoleController` |
| **Requests** | `LoginRequest`, `ForgotPasswordRequest`, `ResetPasswordRequest`, `StoreCategoryRequest`, `UpdateCategoryRequest`, `StoreDepartmentRequest`, `StoreSopRequest`, `UpdateSopRequest`, `StoreVersionRequest`, `UpdateVersionRequest`, `RejectVersionRequest`, `PublishVersionRequest`, `StoreUserRequest`, `UpdateUserRequest`, `SyncRolesRequest` |
| **Resources** | `UserResource`, `CategoryResource`, `DepartmentResource`, `SopResource`, `SopDetailResource`, `SopVersionResource`, `AcknowledgementResource`, `ActivityLogResource`, `NotificationResource` |
| **Policies** | `SopPolicy`, `SopVersionPolicy` |
| **Events / Listeners** | `SopSubmitted`, `SopApproved`, `SopRejected`, `SopPublished` + listener pengirim notifikasi |
| **Notifications** | `SopSubmittedNotification`, `SopApprovedNotification`, `SopRejectedNotification`, `SopPublishedNotification`, `ReviewDueReminderNotification` |
| **Jobs / Commands** | `GenerateSopPdfJob` (opsional), `ReviewReminderCommand` (`sop:review-reminders`) |
| **Seeders** | `RolePermissionSeeder`, `DepartmentSeeder`, `AdminUserSeeder`, `DemoCategorySeeder` |
| **Migrations** | Sesuai urutan Fase 1 (termasuk 1 `ALTER TABLE` untuk FK `current_version_id`) |

### 8. Matriks Traceability Fitur
| Fitur | Endpoint Utama | Tabel | Service | Test |
| :--- | :--- | :--- | :--- | :--- |
| Auth & profil | `/auth/*` | `users`, `password_reset_tokens`, `personal_access_tokens` | — | `AuthTest` |
| Kategori hierarkis | `/categories*` | `sop_categories` | `CategoryService`/`SopService` | `CategoryTest` |
| Departemen | `/departments*` | `departments` | — | `DepartmentTest` |
| Master SOP & pencarian | `/sops*` | `sops` | `SopService` | `SopTest`, `SopSearchTest` |
| Berkas privat | `/versions/{id}/download`, `/pdf` | `sop_versions.file_path` | `FileStorageService` | `SopFileTest`, `SopPdfTest` |
| Versioning & workflow | `/sops/{id}/versions`, `/versions/{id}/*` | `sop_versions` | `VersioningService` | `VersionWorkflowTest` |
| Acknowledge | `/versions/{id}/acknowledge`, `/me/pending-acknowledgements`, `/sops/{id}/acknowledgements` | `sop_acknowledgements` | `AcknowledgementService` | `AcknowledgementTest` |
| Notifikasi | `/notifications*` | `notifications` | Event/Listener | `NotificationTest` |
| Audit trail | `/activity-logs` | `activity_log` | package activitylog | `ActivityLogTest` |
| User & role | `/users*`, `/roles`, `/permissions` | `users`, tabel permission | — | `UserManagementTest` |

### 9. Strategi Pengujian
- **Unit:** `SopVersionStatus::canTransitionTo`, `nextVersionNumber`, sanitasi/perhitungan tanggal.
- **Feature (per endpoint):** happy path tiap role, `401` tanpa token, `403` role salah, `404` data tidak ada, `409` transisi/relasi terlarang, `422` validasi.
- **Integrasi:** publish transaksi mengarsipkan versi lama; event → queue → notifikasi database; activity log tercatat.
- **Keamanan:** akses berkas langsung via URL publik gagal; signed URL kedaluwarsa ditolak; XSS pada konten tersanitasi; rate limit login.
- **Performa:** benchmark 1.000 SOP (< 2 detik) + cek indeks.

### 10. Kriteria Penerimaan (UAT)
1. Super Admin dapat membuat user, menetapkan role, mengelola departemen/kategori (hapus ditolak bila terpakai).
2. Author membuat SOP dengan draf 1.0, mengunggah PDF/DOCX, mengajukan review; QA melihat notifikasi, dapat reject dengan catatan atau approve lalu publish.
3. Setelah publish: viewer melihat SOP, mengunduh berkas (tercatat di audit log), dan melakukan acknowledge; SOP wajib muncul di daftar pending sampai di-acknowledge.
4. Author membuat revisi `minor` (1.1) dan `major` (2.0); versi lama otomatis `archived` dan tetap dapat diunduh; changelog wajib untuk versi > 1.0.
5. Pencarian teks menemukan SOP berdasarkan kode, judul, dan isi konten; filter kategori/departemen/status berfungsi.
6. Semua transisi status ilegal ditolak `409`; viewer tidak dapat mengakses draf/berkas non-published (`403`/`404`).
7. Audit trail menampilkan pelaku, waktu, dan objek untuk create/update/workflow/download/acknowledge.
8. Respons daftar SOP dengan 1.000 data < 2 detik.

### 11. Risiko & Mitigasi
| Risiko | Dampak | Mitigasi |
| :--- | :--- | :--- |
| Circular FK `sops.current_version_id` | Migration gagal | Ikuti urutan migration + `ALTER TABLE` (Fase 1.5–1.7). |
| Full-Text MySQL token minimum/stopword | Pencarian kata pendek tidak menemukan | Fallback `LIKE` untuk `sop_code`; dokumentasikan batasan; opsi ngram parser. |
| XSS pada konten rich text | Celah keamanan | Sanitasi allowlist HTML sebelum simpan + CSP; escape saat render. |
| Race condition publish/approve ganda | Data versi ganda/status korup | Transaksi + `lockForUpdate` + unique constraint + guard state machine. |
| Berkas besar/malicious upload | Storage penuh/keamanan | Validasi MIME & ukuran (20 MB), nama file diacak, disk privat, antivirus opsional di produksi. |
| Queue worker mati (notifikasi tertunda) | Notifikasi tidak terkirim | Supervisor auto-restart, monitoring `failed_jobs`, retry `--tries=3`. |
| Kode SOP terhapus tidak bisa dipakai ulang | Kebingungan user | Dokumentasikan aturan; validasi pesan error jelas; opsi restore Super Admin. |
| Pencarian lambat pada data besar | NFR < 2 detik terlanggar | FULLTEXT index, paginasi, cache, hindari N+1 (`with` eager loading), benchmark Fase 5. |

### 12. Checklist Go-Live
- [x] `.env` produksi (`APP_ENV=production`, `APP_DEBUG=false`, kredensial DB & mail).
- [x] `composer install --no-dev --optimize-autoloader`, `npm run build`, `php artisan optimize`.
- [x] `php artisan migrate --force`, seeder role & admin.
- [x] Nginx + HTTPS aktif, root ke `public/`, `storage/app/private` tidak terekspos.
- [x] Supervisor queue worker & cron scheduler aktif.
- [x] Backup harian DB + berkas berjalan dan pernah diuji restore.
- [x] Monitoring log & `failed_jobs` tersedia.

### 13. Pemanfaatan Skill Graphify (Pendukung)
Skill `graphify` telah terpasang secara global di `~/.agents/skills/graphify` (melalui `npx skills add graphify-labs/graphify@graphify -g -y`, dilengkapi `SKILL.md` + folder `references/` agar terbaca OpenCode). Setelah kode Fase 1–3 tersedia, graph pengetahuan kode dapat dibangun untuk membantu navigasi & review:
- `/graphify .` — bangun knowledge graph (`graphify-out/`: HTML interaktif, `graph.json`, `GRAPH_REPORT.md`).
- `/graphify . --update` — perbarui inkremental setelah perubahan kode.
- `/graphify query "<pertanyaan arsitektur>"`, `/graphify path "SopService" "VersioningService"`, `/graphify explain "<simbol>"` — tanya relasi kode tanpa pencarian file mentah.
- Catatan: CLI melaporkan peringatan keamanan Snyk untuk paket skill; jalankan hanya pada repo lokal dan tinjau perintah sebelum eksekusi. Python package `graphifyy` akan dipasang otomatis saat pertama kali dijalankan.

### 14. Definition of Done (per tugas)
- Kode mengikuti struktur folder dok 5 & konvensi Laravel/Pint (`vendor/bin/pint`).
- Form Request, Policy, API Resource tersedia untuk endpoint baru.
- Test feature/unit terkait lulus (`php artisan test --filter=...`), tidak merusak test lain.
- Activity log & otorisasi sesuai matriks role SRS.
- Dokumentasi API/dokumen terkait diperbarui bila ada perubahan kontrak.
