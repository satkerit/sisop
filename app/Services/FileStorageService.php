<?php

namespace App\Services;

use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FileStorageService
{
    public const DISK = 'sops';

    public const MAX_KILOBYTES = 20480;

    /** @var list<string> */
    public const ALLOWED_EXTENSIONS = ['pdf', 'docx'];

    /**
     * Simpan berkas ke disk privat: {sop_id}/{version_id}/{ulid}.{ext}.
     */
    public function store(SopVersion $version, UploadedFile $file, ?User $actor = null): SopVersion
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'Berkas harus berformat PDF atau DOCX.',
            ]);
        }

        if ($version->file_path !== null) {
            Storage::disk(self::DISK)->delete($version->file_path);
        }

        $directory = $version->sop_id.'/'.$version->id;
        $filename = Str::ulid()->toBase32().'.'.$extension;

        Storage::disk(self::DISK)->putFileAs($directory, $file, $filename);

        $version->forceFill([
            'file_path' => $directory.'/'.$filename,
            'file_name' => $this->sanitizeFileName($file->getClientOriginalName(), $extension),
        ])->save();

        $this->log($actor, $version, 'file_uploaded', 'Mengunggah berkas '.$version->file_name, [
            'sop_id' => $version->sop_id,
            'version_number' => $version->version_number,
            'file_name' => $version->file_name,
        ]);

        return $version;
    }

    /**
     * Hapus berkas fisik dan kosongkan kolom berkas pada versi.
     */
    public function delete(SopVersion $version, ?User $actor = null): SopVersion
    {
        $path = $version->file_path;

        if ($path === null) {
            return $version;
        }

        Storage::disk(self::DISK)->delete($path);

        $fileName = $version->file_name;
        $version->forceFill([
            'file_path' => null,
            'file_name' => null,
        ])->save();

        $this->log($actor, $version, 'file_removed', 'Menghapus berkas '.($fileName ?? basename($path)), [
            'sop_id' => $version->sop_id,
            'version_number' => $version->version_number,
            'file_name' => $fileName,
        ]);

        return $version;
    }

    private function sanitizeFileName(string $name, string $extension): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $base) ?? '');

        if ($base === '') {
            return 'dokumen.'.$extension;
        }

        return Str::limit($base, 250, '');
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(?User $actor, SopVersion $version, string $event, string $description, array $properties): void
    {
        $logger = activity('file')->performedOn($version)->event($event)->withProperties($properties);

        if ($actor !== null) {
            $logger->causedBy($actor);
        }

        $logger->log($description);
    }
}
