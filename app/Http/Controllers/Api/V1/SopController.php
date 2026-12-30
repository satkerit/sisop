<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\StoreSopRequest;
use App\Http\Requests\UpdateSopRequest;
use App\Http\Resources\SopDetailResource;
use App\Http\Resources\SopResource;
use App\Models\Sop;
use App\Services\SopService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SopController extends ApiController
{
    public function __construct(
        private readonly SopService $sops,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Sop::class);

        $filters = $request->only([
            'category_id',
            'department_id',
            'status',
            'requires_acknowledgement',
            'search',
        ]);

        $sops = $this->sops->list($filters, $request->user(), $this->perPage($request));

        return $this->paginated($sops, SopResource::class, 'Daftar SOP.');
    }

    public function store(StoreSopRequest $request): JsonResponse
    {
        $this->authorize('create', Sop::class);

        $sop = $this->sops->create($request->validated(), $request->user());

        return $this->success((new SopDetailResource($sop))->resolve(), 'SOP berhasil dibuat.', 201);
    }

    public function show(Request $request, Sop $sop): JsonResponse
    {
        $this->authorize('view', $sop);

        $sop = $this->sops->loadDetail($sop, $request->user()->isInternal());

        return $this->success((new SopDetailResource($sop))->resolve(), 'Detail SOP.');
    }

    public function update(UpdateSopRequest $request, Sop $sop): JsonResponse
    {
        $this->authorize('update', $sop);

        $sop = $this->sops->update($sop, $request->validated(), $request->user());

        return $this->success((new SopDetailResource($sop))->resolve(), 'SOP berhasil diperbarui.');
    }

    public function destroy(Request $request, Sop $sop): Response
    {
        $this->authorize('delete', $sop);

        $this->sops->delete($sop, $request->user());

        return response()->noContent();
    }

    public function restore(Request $request, Sop $sop): JsonResponse
    {
        $this->authorize('restore', $sop);

        $sop = $this->sops->restore($sop, $request->user());

        return $this->success((new SopDetailResource($sop))->resolve(), 'SOP berhasil dipulihkan.');
    }
}
