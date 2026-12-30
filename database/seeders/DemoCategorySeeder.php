<?php

namespace Database\Seeders;

use App\Models\SopCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoCategorySeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            'Information Technology' => [
                'Keamanan Jaringan' => ['Konfigurasi Firewall'],
                'Pengembangan Aplikasi' => [],
            ],
            'Human Resources' => [],
            'Finance' => [],
            'Operations' => [],
        ];

        $create = function (array $nodes, ?int $parentId = null) use (&$create): void {
            foreach ($nodes as $name => $children) {
                $slug = Str::slug($name);
                $category = SopCategory::query()->firstOrCreate(
                    ['slug' => $slug],
                    ['name' => $name, 'parent_id' => $parentId],
                );

                if (is_array($children) && $children !== []) {
                    $create($children, $category->id);
                }
            }
        };

        $create($tree);
    }
}
