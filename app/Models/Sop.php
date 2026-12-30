<?php

namespace App\Models;

use Database\Factories\SopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'category_id',
    'department_id',
    'sop_code',
    'title',
    'description',
    'current_version_id',
    'requires_acknowledgement',
    'created_by',
])]
class Sop extends Model
{
    /** @use HasFactory<SopFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_acknowledgement' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SopCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SopCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<SopVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(SopVersion::class, 'current_version_id');
    }

    /**
     * @return HasMany<SopVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SopVersion::class);
    }

    /**
     * @return HasManyThrough<SopAcknowledgement, SopVersion, $this>
     */
    public function acknowledgements(): HasManyThrough
    {
        return $this->hasManyThrough(SopAcknowledgement::class, SopVersion::class);
    }
}
