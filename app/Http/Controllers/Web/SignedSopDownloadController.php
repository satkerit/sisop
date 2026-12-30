<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SopVersion;
use App\Services\SopDocumentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SignedSopDownloadController extends Controller
{
    public function __construct(
        private readonly SopDocumentService $documents,
    ) {}

    public function __invoke(Request $request, SopVersion $version): StreamedResponse
    {
        return $this->documents->downloadFile($version, $request->user(), false);
    }
}
