# Spesifikasi REST API & Routing

### 0. Konvensi Umum
- Seluruh endpoint (kecuali `auth/login`, `auth/forgot-password`, `auth/reset-password`) berada di bawah prefix `/api/v1` dan dilindungi middleware `auth:sanctum` + `permission:...` / Policy.
- Autentikasi: SPA memakai cookie sesi Sanctum (*stateful*), aplikasi mobile memakai header `Authorization: Bearer <token>`.
- Format respons standar:
  ```json
  { "success": true, "message": "OK", "data": { }, "meta": { "current_page": 1, "per_page": 15, "total": 0 } }
  ```
- Kode status: `200` sukses, `201` dibuat, `204` tanpa isi, `401` belum terautentikasi, `403` tidak berwenang, `404` tidak ditemukan, `409` konflik (relasi/transisi status), `422` validasi gagal (`errors`), `429` rate limit.
- Daftar memakai paginasi `?page=1&per_page=15` (default 15, maksimal 100).
- Unggah berkas memakai `multipart/form-data`; validasi hanya PDF/DOCX maksimal 20 MB.
- Rate limit: login & reset password 5 request/menit per IP.

### 1. Autentikasi (`/auth`)
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `POST` | `/auth/login` | Login (email, password) -> token/sesi. | Publik |
| `POST` | `/auth/forgot-password` | Kirim tautan reset password ke email. | Publik |
| `POST` | `/auth/reset-password` | Reset password dengan token (email, token, password, password_confirmation). | Publik |
| `POST` | `/auth/logout` | Keluar & cabut token aktif. | Semua User |
| `GET` | `/auth/me` | Profil pengguna beserta role & permission. | Semua User |
| `PUT` | `/auth/password` | Ganti password sendiri (current_password, password, password_confirmation). | Semua User |

### 2. Kategori SOP (`/categories`)
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `GET` | `/categories` | Daftar kategori dalam format *tree* hierarki. | Semua User |
| `POST` | `/categories` | Menambah kategori / sub-kategori (`parent_id` opsional). | Super Admin, QA |
| `PUT` | `/categories/{id}` | Memperbarui nama/slug/deskripsi/induk (induk tidak boleh diri sendiri/keturunan). | Super Admin, QA |
| `DELETE` | `/categories/{id}` | Hapus kategori bila tidak memiliki sub-kategori & tidak dipakai SOP (`409` bila dipakai). | Super Admin |

### 3. Departemen (`/departments`)
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `GET` | `/departments` | Daftar departemen. | Semua User |
| `POST` | `/departments` | Menambah departemen (`name`, `code` unik). | Super Admin |
| `PUT` | `/departments/{id}` | Memperbarui departemen. | Super Admin |
| `DELETE` | `/departments/{id}` | Hapus departemen bila tidak dipakai user/SOP (`409` bila dipakai). | Super Admin |

### 4. Master & Daftar SOP (`/sops`)
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `GET` | `/sops` | Daftar SOP dengan filter `category_id`, `department_id`, `search` (FULLTEXT kode/judul/konten), `status` (`published` default untuk viewer; `draft`, `in_review`, `approved`, `rejected`, `archived`), `requires_acknowledgement`. | Semua User |
| `POST` | `/sops` | Membuat Master SOP baru beserta draf versi `1.0` (metadata: `sop_code`, `title`, `description`, `category_id`, `department_id`, `requires_acknowledgement`). | Super Admin, QA, Author |
| `GET` | `/sops/{id}` | Detail SOP beserta versi aktif (`current_version`); viewer hanya untuk SOP terbit. | Semua User |
| `PATCH` | `/sops/{id}` | Perbarui metadata SOP (`title`, `description`, `category_id`, `department_id`; `requires_acknowledgement` hanya QA/Super Admin). | Super Admin, QA, Author |
| `DELETE` | `/sops/{id}` | Melakukan *Soft Delete* pada Master SOP. | Super Admin, QA |
| `POST` | `/sops/{id}/restore` | Mengembalikan SOP yang *soft-deleted*. | Super Admin |
| `GET` | `/sops/{id}/acknowledgements` | Laporan penerimaan baca versi published aktif (filter `status=pending|acknowledged`). | Super Admin, QA |

### 5. Manajemen Versi & Workflow (`/sops/{id}/versions`, `/versions/{version_id}`)
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `GET` | `/sops/{id}/versions` | Riwayat versi SOP (viewer hanya `published`/`archived`). | Semua User |
| `POST` | `/sops/{id}/versions` | Membuat draf versi baru dari SOP yang ada; body `bump` = `minor` (default) atau `major`; menyalin konten versi terbit sebelumnya; nomor versi dihitung server. | Super Admin, QA, Author |
| `GET` | `/versions/{version_id}` | Detail satu versi (konten, berkas, status, riwayat approval). | Semua User* |
| `PATCH` | `/versions/{version_id}` | Mengubah `content`, `changelog`, `effective_date`, `review_due_date`, atau mengunggah `file` — hanya saat status `draft`/`rejected`. | Super Admin, QA, Author |
| `DELETE` | `/versions/{version_id}` | Menghapus draf yang belum pernah diajukan (`draft`). | Super Admin, QA, Author |
| `POST` | `/versions/{version_id}/submit` | Mengajukan draf (`draft`/`rejected` -> `in_review`); `changelog` wajib untuk versi > 1.0; konten/berkas wajib ada. | Super Admin, QA, Author |
| `POST` | `/versions/{version_id}/approve` | Menyetujui versi (`in_review` -> `approved`). | QA, Super Admin |
| `POST` | `/versions/{version_id}/reject` | Menolak draf (`in_review` -> `rejected`); body `rejection_note` wajib. | QA, Super Admin |
| `POST` | `/versions/{version_id}/publish` | Menerbitkan (`approved` -> `published`); `effective_date` wajib; mengarsipkan versi published lama & memperbarui `sops.current_version_id`. | QA, Super Admin |
| `POST` | `/versions/{version_id}/archive` | Mengarsipkan versi `published` (pensiunkan SOP; `current_version_id` -> `NULL`). | QA, Super Admin |
| `GET` | `/versions/{version_id}/download` | Mengunduh berkas lampiran (stream dari private storage; `?preview=1` untuk inline PDF). Mencatat log unduhan. | Semua User* |
| `GET` | `/versions/{version_id}/pdf` | Ekspor konten versi ke PDF siap cetak menggunakan `barryvdh/laravel-dompdf` (stream/unduh). Mencatat log unduhan. | Semua User* |
| `POST` | `/versions/{version_id}/acknowledge` | Mencatat konfirmasi baca user untuk versi `published` aktif (idempoten; `201` pertama kali, `200` bila sudah). | Semua User |

\* Pembatasan visibilitas: viewer hanya boleh mengakses versi `published`/`archived`; versi `draft`/`in_review`/`approved`/`rejected` hanya untuk Super Admin, QA, dan Author.

### 6. Konfirmasi Baca (`/me`)
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `GET` | `/me/pending-acknowledgements` | Daftar SOP wajib (`requires_acknowledgement=true`) yang sudah terbit dan belum di-*acknowledge* oleh user. | Semua User |

### 7. Pengguna & Role (`/users`, `/roles`, `/permissions`)
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `GET` | `/users` | Daftar pengguna (filter `department_id`, `role`, `is_active`, `search`). | Super Admin |
| `POST` | `/users` | Membuat pengguna baru (bisa langsung assign role). | Super Admin |
| `GET` | `/users/{id}` | Detail pengguna beserta role. | Super Admin |
| `PUT` | `/users/{id}` | Memperbarui data pengguna / status `is_active` (tidak bisa menonaktifkan diri sendiri). | Super Admin |
| `DELETE` | `/users/{id}` | Menghapus pengguna yang belum punya riwayat transaksi; `409` bila punya riwayat (nonaktifkan lewat `PUT is_active=false`). | Super Admin |
| `PUT` | `/users/{id}/roles` | Sinkronisasi role pengguna (`roles`: array nama role). | Super Admin |
| `GET` | `/roles` | Daftar role. | Super Admin |
| `GET` | `/permissions` | Daftar permission per role. | Super Admin |

### 8. Audit Trail & Notifikasi
| Method | Endpoint | Deskripsi | Hak Akses |
| :--- | :--- | :--- | :--- |
| `GET` | `/activity-logs` | Log aktivitas (filter `log_name`, `event`, `causer_id`, `subject_type`, `subject_id`, `date_from`, `date_to`). | Super Admin, QA |
| `GET` | `/notifications` | Daftar notifikasi milik user (filter `unread=1`). | Semua User |
| `POST` | `/notifications/{id}/read` | Tandai satu notifikasi telah dibaca. | Semua User |
| `POST` | `/notifications/read-all` | Tandai semua notifikasi telah dibaca. | Semua User |

### 9. Tautan Unduhan Bertanda Tangan (Signed URL)
Selain endpoint download terautentikasi di atas, sistem dapat menerbitkan tautan sementara melalui `URL::temporarySignedRoute('storage.sops', now()->addMinutes(5), ['version' => $versionId])` dengan route `GET /storage/sops/{version}` (middleware `signed`, tanpa sesi login) untuk keperluan tautan dari email/notifikasi.
