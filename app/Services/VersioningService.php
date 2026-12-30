<?php

namespace App\Services;

use App\Enums\SopVersionStatus;
use App\Events\SopApproved;
use App\Events\SopPublished;
use App\Events\SopRejected;
use App\Events\SopSubmitted;
use App\Exceptions\ConflictException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class VersioningService
{
    public function __construct(
        private readonly FileStorageService $files,
        private readonly ContentSanitizer $sanitizer,
        private readonly SopService $sops,
    ) {}

    /**
     * Hitung nomor versi berikutnya dari versi tertinggi yang ada.
     */
    public function nextVersionNumber(Sop $sop, string $bump = 'minor'): string
    {
        if (! in_array($bump, ['minor', 'major'], true)) {
            throw new InvalidArgumentException('Jenis kenaikan versi harus minor atau major.');
        }

        $maxMajor = 0;
        $maxMinor = 0;
        $numbers = SopVersion::query()->where('sop_id', $sop->id)->pluck('version_number');

        foreach ($numbers as $number) {
            if (preg_match('/^(\d+)\.(\d+)$/', (string) $number, $matches) !== 1) {
                continue;
            }

            $major = (int) $matches[1];
            $minor = (int) $matches[2];

            if ($major > $maxMajor || ($major === $maxMajor && $minor > $maxMinor)) {
                $maxMajor = $major;
                $maxMinor = $minor;
            }
        }

        if ($maxMajor === 0 && $maxMinor === 0) {
            return '1.0';
        }

        return $bump === 'major'
            ? ($maxMajor + 1).'.0'
            : $maxMajor.'.'.($maxMinor + 1);
    }

    /**
     * Buat draf revisi baru dengan menyalin konten versi terbit aktif.
     */
    public function createNewVersion(Sop $sop, User $actor, string $bump = 'minor'): SopVersion
    {
        return DB::transaction(function () use ($sop, $actor, $bump): SopVersion {
            $lockedSop = Sop::query()->lockForUpdate()->findOrFail($sop->id);
            $current = $lockedSop->currentVersion()->first();

            if ($current === null || $current->approval_status !== SopVersionStatus::Published) {
                throw new ConflictException('Versi baru hanya dapat dibuat untuk SOP yang telah memiliki versi published aktif.');
            }

            $nextNumber = $this->nextVersionNumber($lockedSop, $bump);

            $version = $lockedSop->versions()->create([
                'version_number' => $nextNumber,
                'content' => $current->content,
                'changelog' => null,
                'approval_status' => SopVersionStatus::Draft,
                'effective_date' => $current->effective_date,
                'review_due_date' => $current->review_due_date,
                'created_by' => $actor->id,
            ]);

            $this->log($actor, $version, 'version_created', "Membuat draf versi {$nextNumber} untuk SOP {$lockedSop->sop_code}", [
                'bump' => $bump,
                'version_number' => $nextNumber,
            ]);

            return $version->load(['creator', 'approver', 'sop']);
        });
    }

    /**
     * Ubah draf/rejected: konten, changelog, tanggal, dan berkas.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(SopVersion $version, array $data, ?UploadedFile $file = null, bool $removeFile = false, ?User $actor = null): SopVersion
    {
        return DB::transaction(function () use ($version, $data, $file, $removeFile, $actor): SopVersion {
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);

            if (! $fresh->approval_status->isEditable()) {
                throw new ConflictException("Versi {$fresh->version_number} berstatus {$fresh->approval_status->label()} dan tidak dapat diubah.");
            }

            if (array_key_exists('content', $data)) {
                $fresh->content = $this->sanitizer->sanitize($data['content']);
            }

            if (array_key_exists('changelog', $data)) {
                $fresh->changelog = $data['changelog'];
            }

            if (array_key_exists('effective_date', $data)) {
                $fresh->effective_date = $data['effective_date'];
            }

            if (array_key_exists('review_due_date', $data)) {
                $fresh->review_due_date = $data['review_due_date'];
            }

            $fresh->save();

            if ($removeFile && $file === null) {
                $this->files->delete($fresh, $actor);
            }

            if ($file !== null) {
                $this->files->store($fresh, $file, $actor);
            }

            if ($actor !== null) {
                $this->log($actor, $fresh, 'version_updated', "Memperbarui draf versi {$fresh->version_number}", [
                    'fields' => array_keys($data),
                    'file_replaced' => $file !== null,
                    'file_removed' => $removeFile && $file === null,
                ]);
            }

            return $fresh->load(['creator', 'approver', 'sop']);
        });
    }

    public function deleteDraft(SopVersion $version, ?User $actor = null): void
    {
        DB::transaction(function () use ($version, $actor): void {
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);

            if ($fresh->approval_status !== SopVersionStatus::Draft) {
                throw new ConflictException('Hanya versi berstatus Draft yang dapat dihapus.');
            }

            $sop = Sop::query()->findOrFail($fresh->sop_id);
            $versionNumber = $fresh->version_number;

            $this->files->delete($fresh, $actor);
            $fresh->delete();

            if ($actor !== null) {
                activity('version')
                    ->causedBy($actor)
                    ->performedOn($sop)
                    ->event('version_deleted')
                    ->withProperties(['version_number' => $versionNumber])
                    ->log("Menghapus draf versi {$versionNumber} dari SOP {$sop->sop_code}");
            }
        });
    }

    public function submit(SopVersion $version, User $actor): SopVersion
    {
        return DB::transaction(function () use ($version, $actor): SopVersion {
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);

            if (! $fresh->approval_status->canTransitionTo(SopVersionStatus::InReview)) {
                throw InvalidStatusTransitionException::between($fresh->approval_status, SopVersionStatus::InReview);
            }

            if (! $this->hasSubmittableContent($fresh)) {
                throw ValidationException::withMessages([
                    'content' => 'Konten atau berkas versi wajib tersedia sebelum diajukan review.',
                ]);
            }

            if ($fresh->version_number !== '1.0' && trim((string) $fresh->changelog) === '') {
                throw ValidationException::withMessages([
                    'changelog' => 'Changelog wajib diisi untuk versi di atas 1.0.',
                ]);
            }

            $fresh->approval_status = SopVersionStatus::InReview;
            $fresh->submitted_at = now();
            $fresh->save();

            $this->log($actor, $fresh, 'submitted', "Mengajukan versi {$fresh->version_number} untuk review");

            event(new SopSubmitted($fresh, $actor));

            return $fresh->load(['creator', 'approver', 'sop']);
        });
    }

    public function approve(SopVersion $version, User $actor): SopVersion
    {
        return DB::transaction(function () use ($version, $actor): SopVersion {
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);

            if (! $fresh->approval_status->canTransitionTo(SopVersionStatus::Approved)) {
                throw InvalidStatusTransitionException::between($fresh->approval_status, SopVersionStatus::Approved);
            }

            $fresh->approval_status = SopVersionStatus::Approved;
            $fresh->approved_by = $actor->id;
            $fresh->approved_at = now();
            $fresh->save();

            $this->log($actor, $fresh, 'approved', "Menyetujui versi {$fresh->version_number}");

            event(new SopApproved($fresh, $actor));

            return $fresh->load(['creator', 'approver', 'sop']);
        });
    }

    public function reject(SopVersion $version, User $actor, string $note): SopVersion
    {
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages([
                'rejection_note' => 'Catatan penolakan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($version, $actor, $note): SopVersion {
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);

            if (! $fresh->approval_status->canTransitionTo(SopVersionStatus::Rejected)) {
                throw InvalidStatusTransitionException::between($fresh->approval_status, SopVersionStatus::Rejected);
            }

            $fresh->approval_status = SopVersionStatus::Rejected;
            $fresh->rejection_note = $note;
            $fresh->save();

            $this->log($actor, $fresh, 'rejected', "Menolak versi {$fresh->version_number}", [
                'rejection_note' => $note,
            ]);

            event(new SopRejected($fresh, $actor, $note));

            return $fresh->load(['creator', 'approver', 'sop']);
        });
    }

    public function publish(SopVersion $version, User $actor, ?string $effectiveDate = null): SopVersion
    {
        $published = DB::transaction(function () use ($version, $actor, $effectiveDate): SopVersion {
            $sop = Sop::query()->lockForUpdate()->findOrFail($version->sop_id);
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);

            if (! $fresh->approval_status->canTransitionTo(SopVersionStatus::Published)) {
                throw InvalidStatusTransitionException::between($fresh->approval_status, SopVersionStatus::Published);
            }

            if ($effectiveDate !== null) {
                $fresh->effective_date = $effectiveDate;
            }

            if ($fresh->effective_date === null) {
                throw ValidationException::withMessages([
                    'effective_date' => 'Tanggal berlaku wajib diisi sebelum menerbitkan versi.',
                ]);
            }

            $previousVersions = SopVersion::query()
                ->where('sop_id', $sop->id)
                ->whereKeyNot($fresh->id)
                ->where('approval_status', SopVersionStatus::Published->value)
                ->lockForUpdate()
                ->get();

            foreach ($previousVersions as $previous) {
                $previous->approval_status = SopVersionStatus::Archived;
                $previous->save();

                $this->log($actor, $previous, 'archived', "Mengarsipkan otomatis versi {$previous->version_number} karena versi {$fresh->version_number} diterbitkan");
            }

            $fresh->approval_status = SopVersionStatus::Published;
            $fresh->published_at = now();
            $fresh->save();

            $sop->current_version_id = $fresh->id;
            $sop->save();

            $this->log($actor, $fresh, 'published', "Menerbitkan versi {$fresh->version_number} untuk SOP {$sop->sop_code}");

            event(new SopPublished($fresh, $actor));

            return $fresh->load(['creator', 'approver', 'sop']);
        });

        $this->sops->forgetSummary();

        return $published;
    }

    public function archive(SopVersion $version, User $actor): SopVersion
    {
        $archived = DB::transaction(function () use ($version, $actor): SopVersion {
            $sop = Sop::query()->lockForUpdate()->findOrFail($version->sop_id);
            $fresh = SopVersion::query()->lockForUpdate()->findOrFail($version->id);

            if (! $fresh->approval_status->canTransitionTo(SopVersionStatus::Archived)) {
                throw InvalidStatusTransitionException::between($fresh->approval_status, SopVersionStatus::Archived);
            }

            $fresh->approval_status = SopVersionStatus::Archived;
            $fresh->save();

            if ((int) $sop->current_version_id === (int) $fresh->id) {
                $sop->current_version_id = null;
                $sop->save();
            }

            $this->log($actor, $fresh, 'archived', "Mengarsipkan versi {$fresh->version_number} dari SOP {$sop->sop_code}");

            return $fresh->load(['creator', 'approver', 'sop']);
        });

        $this->sops->forgetSummary();

        return $archived;
    }

    private function hasSubmittableContent(SopVersion $version): bool
    {
        return trim(strip_tags((string) $version->content)) !== '' || $version->hasFile();
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(User $actor, SopVersion $version, string $event, string $description, array $properties = []): void
    {
        activity('version')
            ->causedBy($actor)
            ->performedOn($version)
            ->event($event)
            ->withProperties($properties)
            ->log($description);
    }
}
