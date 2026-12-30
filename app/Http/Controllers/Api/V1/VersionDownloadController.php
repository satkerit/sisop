<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\SopVersion;
use App\Services\SopDocumentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VersionDownloadController extends ApiController
{
    public function __construct(
        private readonly SopDocumentService $documents,
    ) {}

    public function download(Request $request, SopVersion $version): Response
    {
        $this->authorize('download', $version);

        return $this->documents->downloadFile($version, $request->user(), $request->boolean('preview'));
    }

    public function pdf(Request $request, SopVersion $version): Response
    {
        $this->authorize('download', $version);

        return $this->documents->pdf($version, $request->user(), $request->boolean('download'));
    }
}
