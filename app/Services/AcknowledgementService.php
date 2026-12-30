<?php

namespace App\Services;

use App\Enums\SopVersionStatus;
use App\Exceptions\ConflictException;
use App\Models\Sop;
use App\Models\SopAcknowledgement;
use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AcknowledgementService
{
    /**
     * Catat konfirmasi baca (idempoten). Mengembalikan [acknowledgement, created].
     *
     * @return array{acknowledgement: SopAcknowledgement, created: bool}
     */
    public function acknowledge(SopVersion $version, User $user): array
    {
        return DB::transaction(function () use ($version, $user): array {
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);
            $sop = Sop::query()->findOrFail($fresh->sop_id);

            if ($fresh->approval_status !== SopVersionStatus::Published
                || (int) $sop->current_version_id !== (int) $fresh->id) {
                throw new ConflictException('Hanya versi published yang sedang aktif yang dapat di-acknowledge.');
            }

            $acknowledgement = SopAcknowledgement::query()->firstOrCreate(
                [
                    'sop_version_id' => $fresh->id,
                    'user_id' => $user->id,
                ],
                [
                    'acknowledged_at' => now(),
                ],
            );

            $created = $acknowledgement->wasRecentlyCreated;

            if ($created) {
                activity('acknowledgement')
                    ->causedBy($user)
                    ->performedOn($fresh)
                    ->event('acknowledged')
                    ->withProperties([
                        'sop_id' => $fresh->sop_id,
                        'sop_code' => $sop->sop_code,
                        'version_number' => $fresh->version_number,
                    ])
                    ->log("Mengonfirmasi baca SOP {$sop->sop_code} versi {$fresh->version_number}");
            }

            return ['acknowledgement' => $acknowledgement, 'created' => $created];
        });
    }

    /**
     * SOP wajib baca yang sudah terbit dan belum di-acknowledge pengguna.
     */
    public function pendingFor(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return Sop::query()
            ->with(['category', 'department', 'creator', 'currentVersion.creator', 'currentVersion.approver'])
            ->where('requires_acknowledgement', true)
            ->whereNotNull('current_version_id')
            ->whereHas('currentVersion', fn (Builder $q) => $q->where('approval_status', SopVersionStatus::Published->value))
            ->whereDoesntHave('currentVersion.acknowledgements', fn (Builder $q) => $q->where('user_id', $user->id))
            ->orderBy('title')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Laporan penerimaan baca untuk versi published aktif.
     *
     * @param  array<string, mixed>  $filters
     */
    public function report(Sop $sop, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $version = $sop->currentVersion()->first();

        if ($version === null || $version->approval_status !== SopVersionStatus::Published) {
            throw new ConflictException('SOP belum memiliki versi published aktif.');
        }

        $status = $filters['status'] ?? null;

        $query = User::query()
            ->leftJoin('sop_acknowledgements as ack', function (JoinClause $join) use ($version): void {
                $join->on('ack.user_id', '=', 'users.id')
                    ->where('ack.sop_version_id', '=', $version->id);
            })
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->where('users.is_active', true)
            ->select([
                'users.id as user_id',
                'users.name',
                'users.email',
                'departments.name as department',
                'ack.id as acknowledgement_id',
                'ack.acknowledged_at as acknowledged_at',
            ]);

        if ($status === 'pending') {
            $query->whereNull('ack.id');
        } elseif ($status === 'acknowledged') {
            $query->whereNotNull('ack.id');
        }

        return $query->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate($perPage)
            ->through(fn (object $row): array => [
                'user_id' => (int) $row->user_id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'department' => $row->department !== null ? (string) $row->department : null,
                'status' => $row->acknowledgement_id !== null ? 'acknowledged' : 'pending',
                'acknowledged_at' => $row->acknowledged_at !== null ? Carbon::parse((string) $row->acknowledged_at)->toJSON() : null,
            ]);
    }
}
