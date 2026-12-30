<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\AcknowledgementReportResource;
use App\Http\Resources\AcknowledgementResource;
use App\Http\Resources\SopResource;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Services\AcknowledgementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcknowledgementController extends ApiController
{
    public function __construct(
        private readonly AcknowledgementService $acknowledgements,
    ) {}

    public function acknowledge(Request $request, SopVersion $version): JsonResponse
    {
        $this->authorize('acknowledge', $version);

        ['acknowledgement' => $acknowledgement, 'created' => $created] = $this->acknowledgements->acknowledge(
            $version,
            $request->user(),
        );

        $data = (new AcknowledgementResource($acknowledgement))->resolve();

        return $created
            ? $this->success($data, 'Konfirmasi baca berhasil dicatat.', 201)
            : $this->success($data, 'Versi ini sudah Anda konfirmasi sebelumnya.');
    }

    public function pending(Request $request): JsonResponse
    {
        $sops = $this->acknowledgements->pendingFor($request->user(), $this->perPage($request));

        return $this->paginated($sops, SopResource::class, 'Daftar SOP wajib baca yang belum dikonfirmasi.');
    }

    public function report(Request $request, Sop $sop): JsonResponse
    {
        $this->authorize('viewAcknowledgements', $sop);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,acknowledged'],
        ]);

        $report = $this->acknowledgements->report($sop, $filters, $this->perPage($request));

        return $this->paginated($report, AcknowledgementReportResource::class, 'Laporan konfirmasi baca.');
    }
}
