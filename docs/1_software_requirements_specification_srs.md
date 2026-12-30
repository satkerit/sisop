# Software Requirements Specification (SRS)
## Sistem Manajemen SOP (Standard Operating Procedure)

### 1. Pendahuluan
**Tujuan:** Dokumen ini menjelaskan spesifikasi kebutuhan perangkat lunak untuk membangun Sistem Manajemen SOP berbasis web menggunakan framework Laravel dan basis data MySQL. Sistem ini bertujuan untuk memusatkan penyimpanan, pengkategorian, pelacakan versi (*versioning*), alur persetujuan, dan distribusi dokumen SOP di dalam organisasi.

**Ruang Lingkup:** Autentikasi & otorisasi berbasis peran (RBAC), manajemen pengguna/departemen/kategori, manajemen dokumen SOP beserta versinya, alur persetujuan (*approval workflow*), pencarian *full-text*, konfirmasi baca (*acknowledge*), notifikasi, dan audit trail.

### 2. Aktor dan Hak Akses (Role-Based Access Control)
| Role | Kode Role | Deskripsi | Hak Akses Utama |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `super-admin` | Pengelola sistem penuh | Seluruh hak akses, termasuk manajemen user, role, departemen, kategori, dan seluruh dokumen SOP (termasuk *restore* SOP terhapus). |
| **SOP Manager / QA** | `qa` | Penanggung jawab standar mutu | Membuat/mengubah SOP, menyetujui (*approve*), menolak (*reject*), menerbitkan (*publish*), mengarsipkan versi, melihat laporan *acknowledgement* dan audit trail. |
| **Contributor / Author** | `author` | Pembuat draf SOP (PIC Departemen) | Membuat draf SOP, mengubah draf/revisi, mengunggah berkas, dan mengajukan *review*. Tidak dapat menyetujui/menerbitkan. |
| **Viewer / Employee** | `viewer` | Karyawan umum | Mencari, melihat, dan mengunduh SOP berstatus *Published*, serta memberikan konfirmasi baca (*acknowledge*). Tidak dapat melihat draf/versi yang belum *Published*. |

**Ringkasan matriks permission** (diimplementasikan dengan `spatie/laravel-permission` + Laravel Policy):
| Grup Permission | super-admin | qa | author | viewer |
| :--- | :---: | :---: | :---: | :---: |
| `categories.view`, `departments.view`, `sops.view`, `versions.view`, `versions.download`, `sops.acknowledge` | ✓ | ✓ | ✓ | ✓ |
| `sops.create`, `sops.update`, `versions.create`, `versions.update`, `versions.delete`, `versions.submit` | ✓ | ✓ | ✓ | – |
| `categories.create`, `categories.update` | ✓ | ✓ | – | – |
| `versions.approve`, `versions.reject`, `versions.publish`, `versions.archive` | ✓ | ✓ | – | – |
| `sops.delete`, `sops.acknowledgements.view`, `activity-log.view` | ✓ | ✓ | – | – |
| `sops.restore`, `categories.delete`, `users.*`, `roles.*`, `departments.manage` | ✓ | – | – | – |

**Aturan kepemilikan (Policy):** Aksi tulis pada SOP/versi hanya boleh dilakukan bila status versi masih dapat diedit (`draft`/`rejected`); versi yang sudah `published` tidak boleh diedit langsung — perubahan wajib membuat versi baru.

### 3. Kebutuhan Fungsional (Functional Requirements)

#### 3.1 Manajemen Autentikasi & Otorisasi
- Login, Logout, Lupa/Reset Password, ganti password, dan profil pengguna (`/auth/*`).
- RBAC menggunakan `spatie/laravel-permission` (role & permission) dipadukan dengan Laravel Policies (`SopPolicy`, `SopVersionPolicy`).
- Pengguna dapat dinonaktifkan (`is_active = false`) tanpa dihapus agar riwayat audit tetap utuh.
- Rate limiting pada endpoint login dan reset password.

#### 3.2 Manajemen User, Role & Departemen
- CRUD pengguna oleh Super Admin (termasuk penempatan departemen dan sinkronisasi role).
- CRUD departemen oleh Super Admin; departemen tidak boleh dihapus jika masih dipakai pengguna/SOP.
- Daftar role dan permission bersifat baca saja bagi Super Admin.

#### 3.3 Manajemen Kategori SOP
- CRUD kategori dan sub-kategori secara hierarkis (contoh: IT -> Keamanan Jaringan -> Konfigurasi Firewall).
- Kategori tidak boleh dijadikan induk dirinya sendiri atau keturunannya (mencegah siklus).
- Kategori hanya dapat dihapus jika tidak memiliki sub-kategori dan tidak dipakai oleh SOP mana pun (termasuk arsip).

#### 3.4 Manajemen Dokumen SOP
- Metadata master SOP: Kode SOP unik (`sop_code`, contoh `SOP-IT-001`), Judul, Deskripsi, Kategori, Departemen, dan penanda `requires_acknowledgement` (SOP wajib dibaca).
- Konten berbasis *Rich Text Editor* (HTML/Markdown, disanitasi dari XSS) dan/atau lampiran berkas PDF/DOCX.
- Tanggal Berlaku (`effective_date`) dan Tanggal Review Berikutnya (`review_due_date`) disimpan pada level **versi** karena dapat berbeda tiap revisi.
- Pembuatan master SOP otomatis membuat draf versi `1.0`.
- *Soft delete* pada master SOP; kode SOP yang sudah dihapus tidak dapat digunakan ulang.

#### 3.5 Manajemen Versi (Versioning Control)
- Format nomor versi `major.minor` (contoh `1.0`, `1.1`, `2.0`).
- Setiap perubahan pada SOP yang sudah *Published* dilakukan dengan membuat versi baru (draf) yang menyalin konten versi aktif sebagai titik awal.
- Jenis kenaikan versi dipilih saat membuat revisi: `minor` (perubahan editorial, `1.0 -> 1.1`) atau `major` (perubahan substantif, `1.1 -> 2.0`); nomor versi dihitung otomatis oleh server.
- `changelog` wajib diisi untuk versi di atas `1.0` sebelum diajukan *review*.
- Versi `published` lama otomatis diarsipkan (`archived`) saat versi baru diterbitkan; seluruh versi lama tetap tersimpan dan dapat diunduh.

#### 3.6 Alur Persetujuan (Approval Workflow)
Status versi (`sop_versions.approval_status`): `draft`, `in_review`, `approved`, `rejected`, `published`, `archived`.

| Dari | Aksi | Menjadi | Pelaku | Catatan |
| :--- | :--- | :--- | :--- | :--- |
| `draft` | Submit review | `in_review` | author, qa, super-admin | Konten atau berkas wajib tersedia; `changelog` wajib untuk versi > 1.0 |
| `rejected` | Edit lalu submit ulang | `in_review` | author, qa, super-admin | `rejection_note` tetap tersimpan sebagai riwayat |
| `in_review` | Approve | `approved` | qa, super-admin | Mencatat `approved_by` dan `approved_at` |
| `in_review` | Reject | `rejected` | qa, super-admin | `rejection_note` wajib diisi |
| `approved` | Publish | `published` | qa, super-admin | `effective_date` wajib; dalam satu transaksi: versi `published` lama -> `archived`, `sops.current_version_id` -> versi baru, `published_at` diisi |
| `published` | Archive | `archived` | qa, super-admin | Menonaktifkan SOP tanpa versi pengganti; `sops.current_version_id` -> `NULL` |
| `published` | Publish versi baru | `archived` | sistem | Otomatis saat versi baru diterbitkan |

Semua transisi status harus dicatat ke audit trail dan mengirim notifikasi terkait.

#### 3.7 Pencarian & Filter Lanjutan
- Pencarian berdasarkan Kode SOP, Judul, Isi Konten (*Full-Text Search* MySQL `MATCH ... AGAINST`), Kategori, Departemen, dan Status.
- Pencarian konten menggunakan indeks FULLTEXT pada `sops(sop_code, title)` dan `sop_versions(content)`.
- Viewer hanya dapat mencari/melihat versi `published` (dan `archived` untuk riwayat); role internal dapat mencari seluruh status yang diizinkan.

#### 3.8 Konfirmasi Baca (Read & Acknowledge)
- Hanya berlaku untuk versi `published` yang sedang aktif (`sops.current_version_id`).
- Setiap pengguna hanya dapat melakukan *acknowledge* satu kali per versi (unik pada `sop_version_id` + `user_id`).
- SOP dengan `requires_acknowledgement = true` wajib dikonfirmasi baca oleh karyawan; tersedia daftar SOP tertunda (*pending*) bagi pengguna dan laporan penerimaan bagi QA/Super Admin.
- Saat versi baru diterbitkan, karyawan perlu melakukan *acknowledge* ulang untuk versi tersebut.

#### 3.9 Notifikasi
- Notifikasi *database* + *email* (diantrikan melalui Queue) untuk event: SOP diajukan review (ke QA/Super Admin), disetujui/ditolak (ke pembuat), diterbitkan (ke karyawan terkait), dan pengingat `review_due_date` mendatang (Scheduler).
- Pengguna dapat melihat daftar notifikasi, menandai satu/semua telah dibaca.

#### 3.10 Audit Trail & Tracking
- Mencatat log aktivitas pengguna: siapa yang membuat, mengedit, mengajukan, menyetujui, menolak, menerbitkan, mengarsipkan, mengunduh, dan melakukan *acknowledge* (dengan `spatie/laravel-activitylog`).
- Log dapat difilter berdasarkan pelaku, jenis subjek, event, dan rentang tanggal (diakses QA/Super Admin).

### 4. Kebutuhan Non-Fungsional (Non-Functional Requirements)
- **Keamanan:** Proteksi CSRF, XSS (sanitasi HTML editor), SQL Injection (Eloquent ORM), enkripsi kata sandi (Bcrypt/Argon2), penyimpanan berkas privat (`storage/app/private/sops/`) tanpa akses langsung dari `public/`, unduhan melalui validasi Policy + `Storage::download()` atau *Temporary Signed URL* (kedaluwarsa ±5 menit), rate limiting login, dan validasi tipe/ukuran berkas (hanya PDF/DOCX, maksimal 20 MB).
- **Performa:** Waktu muat halaman < 2 detik untuk 1.000 data SOP dengan optimasi *indexing* MySQL (termasuk FULLTEXT) dan *caching* (Redis/File Cache), serta paginasi default 15 item/halaman (maksimal 100).
- **Ketersediaan & Backup:** Backup otomatis basis data dan berkas dokumen secara harian (retensi minimal 30 hari); Queue Worker dan Scheduler berjalan di produksi.
