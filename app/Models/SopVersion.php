<?php

namespace App\Models;

use App\Enums\SopVersionStatus;
use Database\Factories\SopVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'sop_id',
    'version_number',
    'content',
    'file_path',
    'file_name',
    'changelog',
    'approval_status',
    'effective_date',
    'review_due_date',
    'rejection_note',
    'created_by',
    'submitted_at',
    'approved_by',
    'approved_at',
    'published_at',
])]
class SopVersion extends Model
{
    /** @use HasFactory<SopVersionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approval_status' => SopVersionStatus::class,
            'effective_date' => 'date',
            'review_due_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Sop, $this>
     */
    public function sop(): BelongsTo
    {
        return $this->belongsTo(Sop::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<SopAcknowledgement, $this>
     */
    public function acknowledgements(): HasMany
    {
        return $this->hasMany(SopAcknowledgement::class);
    }

    public function hasFile(): bool
    {
        return filled($this->file_path);
    }
}
