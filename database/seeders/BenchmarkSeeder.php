<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\SopCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeder benchmark: 1.000 SOP dengan 1 versi published aktif per SOP
 * dan 200 draf revisi tambahan. Jalankan terpisah dari DatabaseSeeder:
 *
 *   php artisan db:seed --class=BenchmarkSeeder
 */
class BenchmarkSeeder extends Seeder
{
    private const TOTAL_SOPS = 1000;

    private const CHUNK_SIZE = 100;

    public function run(): void
    {
        $this->call([RolePermissionSeeder::class, DepartmentSeeder::class]);

        $departments = Department::query()->orderBy('id')->pluck('id')->all();
        $author = $this->ensureUser('benchmark.author@sisop.local', 'Benchmark Author', 'author');
        $qa = $this->ensureUser('benchmark.qa@sisop.local', 'Benchmark QA', 'qa');

        $categoryIds = $this->ensureCategories();

        // Bersihkan data benchmark sebelumnya agar seeder idempoten.
        $existingIds = DB::table('sops')->where('sop_code', 'like', 'SOP-BENCH-%')->pluck('id')->all();

        if ($existingIds !== []) {
            foreach (array_chunk($existingIds, 500) as $chunk) {
                DB::table('sop_versions')->whereIn('sop_id', $chunk)->delete();
                DB::table('sops')->whereIn('id', $chunk)->delete();
            }
        }

        $topics = [
            'Keamanan Informasi',
            'Keselamatan Kerja',
            'Pengelolaan Risiko',
            'Kualitas Layanan',
            'Audit Internal',
            'Kepatuhan Regulasi',
            'Manajemen Aset',
            'Tanggap Darurat',
            'Pengadaan Barang',
            'Pemeliharaan Sistem',
        ];

        $now = now();
        $liveSopIds = [];

        for ($offset = 0; $offset < self::TOTAL_SOPS; $offset += self::CHUNK_SIZE) {
            $sopRows = [];

            for ($i = $offset + 1; $i <= $offset + self::CHUNK_SIZE; $i++) {
                $topic = $topics[($i - 1) % count($topics)];
                $number = str_pad((string) $i, 4, '0', STR_PAD_LEFT);

                $sopRows[] = [
                    'category_id' => $categoryIds[($i - 1) % count($categoryIds)],
                    'department_id' => $departments[($i - 1) % count($departments)],
                    'sop_code' => 'SOP-BENCH-'.$number,
                    'title' => "SOP Benchmark {$number} - Prosedur {$topic}",
                    'description' => "Dokumen benchmark untuk {$topic} nomor {$number}.",
                    'requires_acknowledgement' => $i % 4 === 0,
                    'current_version_id' => null,
                    'created_by' => $author->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('sops')->insert($sopRows);

            $codes = array_column($sopRows, 'sop_code');
            $ids = DB::table('sops')->whereIn('sop_code', $codes)->pluck('id', 'sop_code');

            foreach ($codes as $code) {
                $liveSopIds[] = $ids[$code];
            }
        }

        for ($offset = 0; $offset < self::TOTAL_SOPS; $offset += self::CHUNK_SIZE) {
            $slice = array_slice($liveSopIds, $offset, self::CHUNK_SIZE);
            $versionRows = [];

            foreach ($slice as $index => $sopId) {
                $i = $offset + $index + 1;
                $topic = $topics[($i - 1) % count($topics)];
                $keyword = $i % 10 === 0 ? ' Kalibrasi peralatan wajib dilakukan.' : '';

                $versionRows[] = [
                    'sop_id' => $sopId,
                    'version_number' => '1.0',
                    'content' => "<h2>{$topic}</h2><p>Prosedur standar operasional untuk {$topic} pada SOP benchmark nomor {$i}.</p><p>Pastikan seluruh langkah dijalankan dan didokumentasikan dengan benar.{$keyword}</p>",
                    'changelog' => null,
                    'approval_status' => 'published',
                    'rejection_note' => null,
                    'file_path' => null,
                    'file_name' => null,
                    'effective_date' => '2026-01-01',
                    'review_due_date' => '2027-01-01',
                    'submitted_at' => $now,
                    'approved_by' => $qa->id,
                    'approved_at' => $now,
                    'published_at' => $now,
                    'created_by' => $author->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('sop_versions')->insert($versionRows);

            $currentVersions = DB::table('sop_versions')
                ->whereIn('sop_id', $slice)
                ->where('version_number', '1.0')
                ->pluck('id', 'sop_id');

            foreach ($currentVersions as $sopId => $versionId) {
                DB::table('sops')->where('id', $sopId)->update(['current_version_id' => $versionId]);
            }

            // Setiap SOP kelima memiliki draf revisi 1.1 (tidak terlihat viewer).
            $draftRows = [];

            foreach ($slice as $index => $sopId) {
                $i = $offset + $index + 1;

                if ($i % 5 !== 0) {
                    continue;
                }

                $draftRows[] = [
                    'sop_id' => $sopId,
                    'version_number' => '1.1',
                    'content' => "<p>Draf revisi rahasia untuk SOP benchmark nomor {$i}. Materi draf internal belum diterbitkan.</p>",
                    'changelog' => 'Draf revisi benchmark.',
                    'approval_status' => 'draft',
                    'rejection_note' => null,
                    'file_path' => null,
                    'file_name' => null,
                    'effective_date' => '2026-06-01',
                    'review_due_date' => '2027-06-01',
                    'submitted_at' => null,
                    'approved_by' => null,
                    'approved_at' => null,
                    'published_at' => null,
                    'created_by' => $author->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($draftRows !== []) {
                DB::table('sop_versions')->insert($draftRows);
            }
        }
    }

    /**
     * @return list<int>
     */
    private function ensureCategories(): array
    {
        $names = [
            'Keamanan Informasi',
            'Keselamatan Kerja',
            'Pengelolaan Risiko',
            'Kualitas Layanan',
            'Audit Internal',
            'Kepatuhan Regulasi',
            'Manajemen Aset',
            'Tanggap Darurat',
            'Pengadaan Barang',
            'Pemeliharaan Sistem',
        ];

        $ids = [];

        foreach ($names as $name) {
            $slug = Str::slug($name);

            $ids[] = SopCategory::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name],
            )->id;
        }

        return $ids;
    }

    private function ensureUser(string $email, string $name, string $role): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->forceFill([
                'name' => $name,
                'password' => Hash::make('password'),
                'is_active' => true,
            ])->save();
        }

        if (! $user->hasRole($role)) {
            $user->syncRoles([$role]);
        }

        return $user;
    }
}
