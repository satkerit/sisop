<?php

namespace App\Services;

use App\Enums\RoleEnum;
use App\Enums\SopVersionStatus;
use App\Models\Sop;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SopService
{
    public const SUMMARY_CACHE_KEY = 'sops.list_summary';

    public function __construct(
        private readonly FileStorageService $files,
        private readonly ContentSanitizer $sanitizer,
    ) {}

    /**
     * Buat master SOP beserta draf versi 1.0.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Sop
    {
        $sop = DB::transaction(function () use ($data, $actor): Sop {
            $requiresAcknowledgement = (bool) ($data['requires_acknowledgement'] ?? false);

            if ($requiresAcknowledgement && ! $this->canManageAcknowledgementFlag($actor)) {
                throw new AuthorizationException('Hanya QA atau Super Admin yang dapat menetapkan SOP wajib dibaca.');
            }

            $sop = Sop::query()->create([
                'category_id' => $data['category_id'],
                'department_id' => $data['department_id'],
                'sop_code' => $data['sop_code'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'requires_acknowledgement' => $requiresAcknowledgement,
                'created_by' => $actor->id,
            ]);

            $version = $sop->versions()->create([
                'version_number' => '1.0',
                'content' => $this->sanitizer->sanitize($data['content'] ?? null),
                'changelog' => $data['changelog'] ?? null,
                'approval_status' => SopVersionStatus::Draft,
                'effective_date' => $data['effective_date'] ?? null,
                'review_due_date' => $data['review_due_date'] ?? null,
                'created_by' => $actor->id,
            ]);

            if (($data['file'] ?? null) instanceof UploadedFile) {
                $this->files->store($version, $data['file'], $actor);
            }

            $this->log($actor, $sop, 'created', 'Membuat SOP '.$sop->sop_code, [
                'sop_code' => $sop->sop_code,
                'title' => $sop->title,
            ]);

            return $sop;
        });

        $this->forgetSummary();

        return $this->loadDetail($sop);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Sop $sop, array $data, User $actor): Sop
    {
        $touchesAckFlag = array_key_exists('requires_acknowledgement', $data)
            && (bool) $data['requires_acknowledgement'] !== (bool) $sop->requires_acknowledgement;

        if ($touchesAckFlag && ! $this->canManageAcknowledgementFlag($actor)) {
            throw new AuthorizationException('Hanya QA atau Super Admin yang dapat mengubah penanda wajib dibaca.');
        }

        DB::transaction(function () use ($sop, $data, $actor): void {
            $sop->fill(Arr::only($data, [
                'title',
                'description',
                'category_id',
                'department_id',
                'requires_acknowledgement',
            ]));

            $changes = $sop->getDirty();

            if ($changes === []) {
                return;
            }

            $sop->save();

            $this->log($actor, $sop, 'updated', 'Memperbarui SOP '.$sop->sop_code, [
                'changes' => $changes,
            ]);
        });

        $this->forgetSummary();

        return $this->loadDetail($sop->refresh());
    }

    public function delete(Sop $sop, User $actor): void
    {
        DB::transaction(function () use ($sop, $actor): void {
            $sop->delete();

            $this->log($actor, $sop, 'deleted', 'Menghapus SOP '.$sop->sop_code, [
                'sop_code' => $sop->sop_code,
            ]);
        });

        $this->forgetSummary();
    }

    public function restore(Sop $sop, User $actor): Sop
    {
        DB::transaction(function () use ($sop, $actor): void {
            $sop->restore();

            $this->log($actor, $sop, 'restored', 'Mengembalikan SOP '.$sop->sop_code, [
                'sop_code' => $sop->sop_code,
            ]);
        });

        $this->forgetSummary();

        return $this->loadDetail($sop->refresh());
    }

    /**
     * Daftar SOP dengan filter, pencarian FULLTEXT, dan scoping viewer.
     *
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters, User $user, int $perPage = 15): LengthAwarePaginator
    {
        $query = Sop::query()->with(['category', 'department', 'creator', 'currentVersion']);

        if (! $user->isInternal()) {
            $query->whereNotNull('current_version_id')
                ->whereHas('currentVersion', fn (Builder $q) => $q->where('approval_status', SopVersionStatus::Published->value));
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['department_id'])) {
            $query->where('department_id', (int) $filters['department_id']);
        }

        if (array_key_exists('requires_acknowledgement', $filters)
            && $filters['requires_acknowledgement'] !== null
            && $filters['requires_acknowledgement'] !== '') {
            $query->where('requires_acknowledgement', filter_var($filters['requires_acknowledgement'], FILTER_VALIDATE_BOOLEAN));
        }

        $status = $filters['status'] ?? null;

        if (is_string($status) && $status !== '') {
            if (! $user->isInternal() && ! in_array($status, [SopVersionStatus::Published->value, SopVersionStatus::Archived->value], true)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('versions', fn (Builder $q) => $q->where('approval_status', $status));
            }
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $this->applySearch($query, $search, $user);
        }

        return $query->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Ringkasan daftar SOP yang di-cache per cakupan visibilitas pengguna.
     *
     * @return array{total: int, published: int, requires_acknowledgement: int}
     */
    public function summary(User $user): array
    {
        $scope = $user->isInternal() ? 'internal' : 'viewer';

        return Cache::remember(self::summaryCacheKey($scope), now()->addMinutes(10), function () use ($user): array {
            $query = Sop::query();

            if (! $user->isInternal()) {
                $query->whereNotNull('current_version_id')
                    ->whereHas('currentVersion', fn (Builder $q) => $q->where('approval_status', SopVersionStatus::Published->value));
            }

            $row = $query
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('SUM(CASE WHEN current_version_id IS NOT NULL THEN 1 ELSE 0 END) as published')
                ->selectRaw('SUM(CASE WHEN requires_acknowledgement = 1 AND current_version_id IS NOT NULL THEN 1 ELSE 0 END) as requires_acknowledgement')
                ->toBase()
                ->first();

            return [
                'total' => (int) ($row->total ?? 0),
                'published' => (int) ($row->published ?? 0),
                'requires_acknowledgement' => (int) ($row->requires_acknowledgement ?? 0),
            ];
        });
    }

    public static function summaryCacheKey(string $scope): string
    {
        return self::SUMMARY_CACHE_KEY.'.'.$scope;
    }

    public function forgetSummary(): void
    {
        Cache::forget(self::summaryCacheKey('internal'));
        Cache::forget(self::summaryCacheKey('viewer'));
    }

    public function loadDetail(Sop $sop, bool $includeAllVersions = true): Sop
    {
        $sop->load(['category', 'department', 'creator', 'currentVersion.creator', 'currentVersion.approver']);

        $sop->load(['versions' => function ($query) use ($includeAllVersions): void {
            if (! $includeAllVersions) {
                $query->whereIn('approval_status', [
                    SopVersionStatus::Published->value,
                    SopVersionStatus::Archived->value,
                ]);
            }

            $query->with(['creator', 'approver'])->orderByDesc('id');
        }]);

        return $sop;
    }

    private function applySearch(Builder $query, string $search, User $user): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        $query->where(function (Builder $q) use ($search, $like, $user): void {
            $q->whereRaw('MATCH(sops.sop_code, sops.title) AGAINST (? IN NATURAL LANGUAGE MODE)', [$search])
                ->orWhere('sops.sop_code', 'like', $like)
                ->orWhere('sops.title', 'like', $like)
                ->orWhereIn('sops.id', function ($sub) use ($search, $user): void {
                    $sub->select('sop_versions.sop_id')
                        ->from('sop_versions')
                        ->whereRaw('MATCH(sop_versions.content) AGAINST (? IN NATURAL LANGUAGE MODE)', [$search]);

                    if (! $user->isInternal()) {
                        $sub->whereIn('sop_versions.approval_status', [
                            SopVersionStatus::Published->value,
                            SopVersionStatus::Archived->value,
                        ]);
                    }
                });
        });
    }

    private function canManageAcknowledgementFlag(User $actor): bool
    {
        return $actor->hasAnyRole([RoleEnum::SuperAdmin->value, RoleEnum::Qa->value]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(User $actor, Sop $sop, string $event, string $description, array $properties = []): void
    {
        activity('sop')
            ->causedBy($actor)
            ->performedOn($sop)
            ->event($event)
            ->withProperties($properties)
            ->log($description);
    }
}
