<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Http\Resources\CategoryResource;
use App\Models\Sop;
use App\Models\SopCategory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CategoryService
{
    public const TREE_CACHE_KEY = 'categories.tree';

    /**
     * Pohon kategori (di-cache, diinvalidasi saat CRUD).
     *
     * @return array<int, array<string, mixed>>
     */
    public function tree(): array
    {
        return Cache::remember(self::TREE_CACHE_KEY, now()->addDay(), function (): array {
            $roots = SopCategory::query()
                ->with('childrenRecursive')
                ->whereNull('parent_id')
                ->orderBy('name')
                ->orderBy('id')
                ->get();

            return CategoryResource::collection($roots)->resolve();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): SopCategory
    {
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($parentId !== null && ! SopCategory::query()->whereKey($parentId)->exists()) {
            throw new ConflictException('Kategori induk tidak ditemukan.');
        }

        $category = SopCategory::query()->create([
            'parent_id' => $parentId,
            'name' => $data['name'],
            'slug' => filled($data['slug'] ?? null) ? $data['slug'] : $this->uniqueSlug($data['name']),
            'description' => $data['description'] ?? null,
        ]);

        $this->forgetTree();
        $this->log($category, 'created', 'Membuat kategori '.$category->name);

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SopCategory $category, array $data): SopCategory
    {
        if (array_key_exists('parent_id', $data) && $data['parent_id'] !== null) {
            $this->assertNoCycle($category, (int) $data['parent_id']);
        }

        $attributes = [];

        foreach (['parent_id', 'name', 'slug', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $field === 'parent_id' && $data[$field] !== null ? (int) $data[$field] : $data[$field];
            }
        }

        if (array_key_exists('slug', $attributes) && blank($attributes['slug'])) {
            $attributes['slug'] = $this->uniqueSlug($attributes['name'] ?? $category->name, $category->id);
        }

        $category->fill($attributes);

        if ($category->isDirty()) {
            $category->save();
            $this->log($category, 'updated', 'Memperbarui kategori '.$category->name);
        }

        $this->forgetTree();

        return $category->refresh();
    }

    public function delete(SopCategory $category): void
    {
        if ($category->children()->exists()) {
            throw new ConflictException('Kategori masih memiliki sub-kategori dan tidak dapat dihapus.');
        }

        if (Sop::withTrashed()->where('category_id', $category->id)->exists()) {
            throw new ConflictException('Kategori masih digunakan oleh SOP dan tidak dapat dihapus.');
        }

        $category->delete();
        $this->forgetTree();
        $this->log($category, 'deleted', 'Menghapus kategori '.$category->name);
    }

    public function forgetTree(): void
    {
        Cache::forget(self::TREE_CACHE_KEY);
    }

    public function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'kategori';
        $candidate = $base;
        $suffix = 2;

        while (SopCategory::query()
            ->where('slug', $candidate)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Pastikan induk baru bukan diri sendiri atau keturunan kategori.
     */
    public function assertNoCycle(SopCategory $category, int $parentId): void
    {
        if ($parentId === $category->id) {
            throw new ConflictException('Kategori induk tidak boleh diri sendiri atau turunannya.');
        }

        $seen = [];
        $cursor = SopCategory::query()->find($parentId);

        while ($cursor !== null) {
            if ($cursor->id === $category->id) {
                throw new ConflictException('Kategori induk tidak boleh diri sendiri atau turunannya.');
            }

            if (isset($seen[$cursor->id]) || $cursor->parent_id === null) {
                return;
            }

            $seen[$cursor->id] = true;
            $cursor = SopCategory::query()->find($cursor->parent_id);
        }
    }

    private function log(SopCategory $category, string $event, string $description): void
    {
        $logger = activity('category')->performedOn($category)->event($event);

        if (auth()->check()) {
            $logger->causedBy(auth()->user());
        }

        $logger->log($description);
    }
}
