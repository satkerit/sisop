<?php

namespace App\Services;

use App\Models\SopVersion;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SopDocumentService
{
    /**
     * Alirkan berkas lampiran dari disk privat (opsional inline untuk pratinjau).
     */
    public function downloadFile(SopVersion $version, ?User $causer = null, bool $preview = false): StreamedResponse
    {
        $disk = Storage::disk(FileStorageService::DISK);

        if ($version->file_path === null || ! $disk->exists($version->file_path)) {
            throw (new ModelNotFoundException)->setModel(SopVersion::class, [$version->id]);
        }

        $this->logDownload($version, $causer, 'file', ['preview' => $preview]);

        $name = $version->file_name ?? basename($version->file_path);

        return $preview
            ? $disk->response($version->file_path, $name)
            : $disk->download($version->file_path, $name);
    }

    /**
     * Ekspor konten versi ke PDF siap cetak.
     */
    public function pdf(SopVersion $version, ?User $causer = null, bool $download = false): Response
    {
        $version->loadMissing(['sop.category', 'sop.department', 'creator', 'approver']);

        $pdf = Pdf::loadView('pdf.sop-version', [
            'version' => $version,
            'sop' => $version->sop,
        ])->setPaper('a4');

        $this->logDownload($version, $causer, 'pdf');

        $filename = str_replace(' ', '-', ($version->sop?->sop_code ?? 'SOP').'-v'.$version->version_number.'.pdf');
        $disposition = $download ? 'attachment' : 'inline';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logDownload(SopVersion $version, ?User $causer, string $format, array $properties = []): void
    {
        $logger = activity('file')
            ->performedOn($version)
            ->event('downloaded')
            ->withProperties([
                'sop_id' => $version->sop_id,
                'version_number' => $version->version_number,
                'file_name' => $format === 'pdf' ? null : $version->file_name,
                'format' => $format,
                ...$properties,
            ]);

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        $logger->log($format === 'pdf'
            ? "Mengekspor PDF versi {$version->version_number}"
            : "Mengunduh berkas versi {$version->version_number}");
    }
}
