<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SopVersionStatus;
use App\Http\Requests\StoreVersionRequest;
use App\Http\Requests\UpdateVersionRequest;
use App\Http\Resources\SopVersionResource;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Services\VersioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VersionController extends ApiController
{
    public function __construct(
        private readonly VersioningService $versions,
    ) {}

    public function index(Request $request, Sop $sop): JsonResponse
    {
        $this->authorize('view', $sop);

        $query = $sop->versions()
            ->with(['creator', 'approver'])
            ->withCount('acknowledgements')
            ->orderByDesc('id');

        if (! $request->user()->isInternal()) {
            $query->whereIn('approval_status', [
                SopVersionStatus::Published->value,
                SopVersionStatus::Archived->value,
            ]);
        }

        $data = $query->get()
            ->map(fn (SopVersion $version): array => (new SopVersionResource($version))->resolve())
            ->all();

        return $this->success($data, 'Riwayat versi SOP.');
    }

    public function store(StoreVersionRequest $request, Sop $sop): JsonResponse
    {
        $this->authorize('create', SopVersion::class);

        $version = $this->versions->createNewVersion(
            $sop,
            $request->user(),
            (string) ($request->validated('bump') ?? 'minor'),
        );

        return $this->success((new SopVersionResource($version))->resolve(), 'Draf versi berhasil dibuat.', 201);
    }

    public function show(SopVersion $version): JsonResponse
    {
        $this->authorize('view', $version);

        $version->loadMissing(['sop', 'creator', 'approver'])->loadCount('acknowledgements');

        return $this->success((new SopVersionResource($version))->resolve(), 'Detail versi.');
    }

    public function update(UpdateVersionRequest $request, SopVersion $version): JsonResponse
    {
        $this->authorize('update', $version);

        $data = $request->validated();
        $file = $request->file('file');
        $removeFile = $request->boolean('remove_file');
        unset($data['file'], $data['remove_file']);

        $version = $this->versions->updateDraft($version, $data, $file, $removeFile, $request->user());

        return $this->success((new SopVersionResource($version))->resolve(), 'Draf versi berhasil diperbarui.');
    }

    public function destroy(Request $request, SopVersion $version): Response
    {
        $this->authorize('delete', $version);

        $this->versions->deleteDraft($version, $request->user());

        return response()->noContent();
    }
}
