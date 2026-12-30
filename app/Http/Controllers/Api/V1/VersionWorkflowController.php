<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\PublishVersionRequest;
use App\Http\Requests\RejectVersionRequest;
use App\Http\Resources\SopVersionResource;
use App\Models\SopVersion;
use App\Services\VersioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VersionWorkflowController extends ApiController
{
    public function __construct(
        private readonly VersioningService $versions,
    ) {}

    public function submit(Request $request, SopVersion $version): JsonResponse
    {
        $this->authorize('submit', $version);

        $version = $this->versions->submit($version, $request->user());

        return $this->success((new SopVersionResource($version))->resolve(), 'Versi berhasil diajukan untuk review.');
    }

    public function approve(Request $request, SopVersion $version): JsonResponse
    {
        $this->authorize('approve', $version);

        $version = $this->versions->approve($version, $request->user());

        return $this->success((new SopVersionResource($version))->resolve(), 'Versi berhasil disetujui.');
    }

    public function reject(RejectVersionRequest $request, SopVersion $version): JsonResponse
    {
        $this->authorize('reject', $version);

        $version = $this->versions->reject($version, $request->user(), (string) $request->validated('rejection_note'));

        return $this->success((new SopVersionResource($version))->resolve(), 'Versi berhasil ditolak.');
    }

    public function publish(PublishVersionRequest $request, SopVersion $version): JsonResponse
    {
        $this->authorize('publish', $version);

        $version = $this->versions->publish(
            $version,
            $request->user(),
            $request->validated('effective_date'),
        );

        return $this->success((new SopVersionResource($version))->resolve(), 'Versi berhasil diterbitkan.');
    }

    public function archive(Request $request, SopVersion $version): JsonResponse
    {
        $this->authorize('archive', $version);

        $version = $this->versions->archive($version, $request->user());

        return $this->success((new SopVersionResource($version))->resolve(), 'Versi berhasil diarsipkan.');
    }
}
