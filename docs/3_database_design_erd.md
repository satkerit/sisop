# Perancangan Basis Data (MySQL)

### 1. Entity Relationship Diagram (ERD)
```text
+----------------+         +----------------------+         +-----------------------+
|  departments   |         |        users         |         |    sop_categories     |
+----------------+         +----------------------+         +-----------------------+
| id (PK)        | 1     * | id (PK)              |         | id (PK)               |
| name (UNIQUE)  |<--------| department_id (FK)   |         | parent_id (FK, NULL) -+--+
| code (UNIQUE)  |         | name                 |         | name                  |  |
+----------------+         | email (UNIQUE)       |         | slug (UNIQUE)         |<-+
                           | password             |         | description           |
                           | is_active            |         +-----------------------+
                           +----------------------+                    │ 1
                              │ 1          │ 1                        │
                              │            │                          │ *
                              │ *          │ *                        │
+-----------------------------------------------------------------------------------+
|                                      sops                                         |
+-----------------------------------------------------------------------------------+
| id (PK)                                                                           |
| category_id (FK -> sop_categories.id, RESTRICT)                                   |
| department_id (FK -> departments.id, RESTRICT)                                    |
| sop_code (UNIQUE, contoh: SOP-IT-001)                                             |
| title                                                                             |
| description (TEXT, NULL)                                                          |
| current_version_id (FK -> sop_versions.id, NULL) [relasi opsional]               |
| requires_acknowledgement (BOOLEAN, default FALSE)                                 |
| created_by (FK -> users.id)                                                       |
| created_at, updated_at, deleted_at (soft delete)                                  |
+-----------------------------------------------------------------------------------+
                              │ 1
                              │ *
+-----------------------------------------------------------------------------------+
|                                  sop_versions                                     |
+-----------------------------------------------------------------------------------+
| id (PK)                                                                           |
| sop_id (FK -> sops.id, CASCADE)                                                   |
| version_number (VARCHAR 20, contoh: 1.0, 1.1, 2.0; UNIQUE per sop_id)             |
| content (LONGTEXT, NULL)                                                          |
| file_path (VARCHAR, NULL)                                                         |
| file_name (VARCHAR, NULL)                                                         |
| changelog (TEXT, NULL)                                                            |
| approval_status (ENUM: draft, in_review, approved, rejected, published, archived) |
| effective_date (DATE, NULL)                                                       |
| review_due_date (DATE, NULL)                                                      |
| rejection_note (TEXT, NULL)                                                       |
| created_by (FK -> users.id)                                                       |
| submitted_at (TIMESTAMP, NULL)                                                    |
| approved_by (FK -> users.id, NULL)                                                |
| approved_at (TIMESTAMP, NULL)                                                     |
| published_at (TIMESTAMP, NULL)                                                    |
| created_at, updated_at                                                            |
+-----------------------------------------------------------------------------------+
                              │ 1
                              │ *
+-----------------------------------------------------------------------------------+
|                             sop_acknowledgements                                  |
+-----------------------------------------------------------------------------------+
| id (PK)                                                                           |
| sop_version_id (FK -> sop_versions.id, CASCADE)                                   |
| user_id (FK -> users.id, CASCADE)                                                 |
| acknowledged_at (TIMESTAMP, default CURRENT_TIMESTAMP)                            |
| UNIQUE (sop_version_id, user_id)                                                  |
+-----------------------------------------------------------------------------------+
```

**Catatan relasi & aturan bisnis:**
- `sops.current_version_id` hanya menunjuk ke versi berstatus `published` (atau `NULL` bila belum pernah terbit / SOP diarsipkan). Status aktif/arsip master SOP diturunkan dari kondisi ini, sehingga kolom `is_active` pada `sops` **tidak diperlukan**.
- `sops.deleted_at` (soft delete) menandai master SOP dihapus; karena `sop_code` unik, kode SOP yang sudah dihapus tidak dapat dipakai ulang.
- `sop_categories.parent_id` bersifat self-referencing (`ON DELETE SET NULL`); aplikasi wajib mencegah siklus (induk tidak boleh diri sendiri/keturunan).
- Versi berstatus `archived` tetap tersimpan dan dapat diunduh sebagai arsip.
- Departemen & user memakai `ON DELETE RESTRICT/SET NULL` agar riwayat tetap konsisten; user dinonaktifkan lewat `is_active` alih-alih dihapus.

### 2. Struktur Tabel Utama (Skema SQL)

```sql
-- 1. Tabel Departemen
CREATE TABLE departments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    code VARCHAR(20) NOT NULL UNIQUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel User (melengkapi migration users bawaan Laravel)
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id BIGINT UNSIGNED NULL,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    email_verified_at TIMESTAMP NULL,
    password VARCHAR(255) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    remember_token VARCHAR(100) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_users_department FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Kategori SOP (Mendukung Nested/Sub-kategori)
CREATE TABLE sop_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id BIGINT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL UNIQUE,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_parent (parent_id),
    CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id)
        REFERENCES sop_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Master SOP
--    FK current_version_id sengaja BELUM ditambahkan di sini (circular FK);
--    ditambahkan via ALTER TABLE setelah tabel sop_versions dibuat.
CREATE TABLE sops (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    sop_code VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    current_version_id BIGINT UNSIGNED NULL,
    requires_acknowledgement BOOLEAN NOT NULL DEFAULT FALSE,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    UNIQUE KEY uq_sop_code (sop_code),
    INDEX idx_sops_category (category_id),
    INDEX idx_sops_department (department_id),
    INDEX idx_sops_created_by (created_by),
    FULLTEXT INDEX idx_sop_search (sop_code, title),
    CONSTRAINT fk_sops_category FOREIGN KEY (category_id)
        REFERENCES sop_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sops_department FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sops_created_by FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Versi SOP (Menyimpan histori, konten, dan status workflow)
CREATE TABLE sop_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sop_id BIGINT UNSIGNED NOT NULL,
    version_number VARCHAR(20) NOT NULL,
    content LONGTEXT NULL,
    file_path VARCHAR(255) NULL,
    file_name VARCHAR(255) NULL,
    changelog TEXT NULL,
    approval_status ENUM('draft', 'in_review', 'approved', 'rejected', 'published', 'archived')
        NOT NULL DEFAULT 'draft',
    effective_date DATE NULL,
    review_due_date DATE NULL,
    rejection_note TEXT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    submitted_at TIMESTAMP NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at TIMESTAMP NULL,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_sop_version (sop_id, version_number),
    INDEX idx_versions_status (approval_status),
    INDEX idx_versions_review_due (review_due_date),
    FULLTEXT INDEX idx_sop_content_search (content),
    CONSTRAINT fk_versions_sop FOREIGN KEY (sop_id)
        REFERENCES sops(id) ON DELETE CASCADE,
    CONSTRAINT fk_versions_created_by FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_versions_approved_by FOREIGN KEY (approved_by)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tambahkan FK circular setelah kedua tabel tersedia
ALTER TABLE sops
    ADD CONSTRAINT fk_sops_current_version FOREIGN KEY (current_version_id)
        REFERENCES sop_versions(id) ON DELETE SET NULL;

-- 7. Tabel Konfirmasi Baca Karyawan
CREATE TABLE sop_acknowledgements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sop_version_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    acknowledged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_ack (sop_version_id, user_id),
    INDEX idx_ack_user (user_id),
    CONSTRAINT fk_ack_version FOREIGN KEY (sop_version_id)
        REFERENCES sop_versions(id) ON DELETE CASCADE,
    CONSTRAINT fk_ack_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 3. Tabel Pendukung (Dibuat oleh Migration Package / Laravel)
Tidak perlu DDL manual; gunakan migration bawaan package/Laravel:
- **`spatie/laravel-permission`:** `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`.
- **`spatie/laravel-activitylog`:** `activity_log` (`id`, `log_name`, `description`, `subject_type`, `subject_id`, `causer_type`, `causer_id`, `properties` JSON, `batch_uuid`, `event`, `created_at`, `updated_at`).
- **`laravel/sanctum`:** `personal_access_tokens`.
- **Laravel default:** `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `notifications`.

### 4. Urutan Migration (Mengatasi Circular FK)
1. `create_departments_table`
2. `create_users_table` (tambahkan kolom & FK `department_id`)
3. `create_sop_categories_table`
4. `create_sops_table` (tanpa FK `current_version_id`)
5. `create_sop_versions_table`
6. `add_current_version_fk_to_sops_table` (`ALTER TABLE sops ...`)
7. `create_sop_acknowledgements_table`
8. Migration package: permission, activitylog, sanctum, queue, notifications.

### 5. Strategi Pencarian Full-Text
- Indeks `idx_sop_search (sop_code, title)` pada `sops` dan `idx_sop_content_search (content)` pada `sop_versions` (InnoDB mendukung FULLTEXT).
- Karena satu query `MATCH` hanya boleh memakai kolom yang persis sama dengan satu indeks FULLTEXT, pencarian gabungan memakai dua predikat terpisah lalu di-`OR`:

```sql
SELECT s.*
FROM sops s
JOIN sop_versions v ON v.id = s.current_version_id
WHERE s.deleted_at IS NULL
  AND (
      MATCH (s.sop_code, s.title) AGAINST (:q IN NATURAL LANGUAGE MODE)
      OR MATCH (v.content) AGAINST (:q IN NATURAL LANGUAGE MODE)
  );
```

- Untuk pencarian kode SOP spesifik (mis. `SOP-IT-001`) tambahkan fallback `s.sop_code LIKE :prefix%` di luar `MATCH`.
- Filter `status` memakai kolom `sop_versions.approval_status`; daftar SOP untuk viewer hanya menyertakan versi `published` (dan `archived` untuk arsip).
- Full-Text MySQL memakai stopword & panjang kata minimum (`innodb_ft_min_token_size`, default 3); kata pendek ditangani fallback `LIKE` bila perlu.
