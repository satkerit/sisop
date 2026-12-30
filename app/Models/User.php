<?php

namespace App\Models;

use App\Enums\RoleEnum;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['department_id', 'name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<Sop, $this>
     */
    public function createdSops(): HasMany
    {
        return $this->hasMany(Sop::class, 'created_by');
    }

    /**
     * @return HasMany<SopVersion, $this>
     */
    public function createdVersions(): HasMany
    {
        return $this->hasMany(SopVersion::class, 'created_by');
    }

    /**
     * @return HasMany<SopAcknowledgement, $this>
     */
    public function acknowledgements(): HasMany
    {
        return $this->hasMany(SopAcknowledgement::class);
    }

    public function isInternal(): bool
    {
        return $this->hasAnyRole(RoleEnum::internalRoles());
    }
}
