<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Services\SopDocumentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VersionFileController extends Controller
{
    public function __construct(
        private readonly SopDocumentService $documents,
    ) {}

    public function download(Request $request, Sop $sop, SopVersion $version): StreamedResponse
    {
        abort_unless((int) $version->sop_id === (int) $sop->id, 404);

        $this->authorize('download', $version);

        return $this->documents->downloadFile($version, $request->user(), $request->boolean('preview'));
    }

    public function pdf(Request $request, Sop $sop, SopVersion $version): Response
    {
        abort_unless((int) $version->sop_id === (int) $sop->id, 404);

        $this->authorize('download', $version);

        return $this->documents->pdf($version, $request->user(), $request->boolean('download'));
    }
}
