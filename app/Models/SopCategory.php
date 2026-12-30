<?php

namespace App\Models;

use Database\Factories\SopCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['parent_id', 'name', 'slug', 'description'])]
class SopCategory extends Model
{
    /** @use HasFactory<SopCategoryFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<SopCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<SopCategory, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Relasi anak rekursif untuk membangun pohon kategori.
     *
     * @return HasMany<SopCategory, $this>
     */
    public function childrenRecursive(): HasMany
    {
        return $this->children()->with('childrenRecursive')->orderBy('name')->orderBy('id');
    }

    /**
     * @return HasMany<Sop, $this>
     */
    public function sops(): HasMany
    {
        return $this->hasMany(Sop::class, 'category_id');
    }
}
