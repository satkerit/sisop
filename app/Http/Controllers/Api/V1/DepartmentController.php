<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use App\Models\Sop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class DepartmentController extends ApiController
{
    public function index(): JsonResponse
    {
        $departments = Department::query()->orderBy('name')->orderBy('id')->get();

        return $this->success(DepartmentResource::collection($departments)->resolve(), 'Daftar departemen.');
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $department = Department::query()->create($request->validated());
        $this->log($department, 'created', 'Membuat departemen '.$department->name);

        return $this->success((new DepartmentResource($department))->resolve(), 'Departemen berhasil dibuat.', 201);
    }

    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        $department->fill($request->validated());

        if ($department->isDirty()) {
            $department->save();
            $this->log($department, 'updated', 'Memperbarui departemen '.$department->name);
        }

        return $this->success((new DepartmentResource($department->refresh()))->resolve(), 'Departemen berhasil diperbarui.');
    }

    public function destroy(Department $department): Response
    {
        if ($department->users()->exists()) {
            throw new ConflictException('Departemen masih digunakan oleh pengguna dan tidak dapat dihapus.');
        }

        if (Sop::withTrashed()->where('department_id', $department->id)->exists()) {
            throw new ConflictException('Departemen masih digunakan oleh SOP dan tidak dapat dihapus.');
        }

        $department->delete();
        $this->log($department, 'deleted', 'Menghapus departemen '.$department->name);

        return response()->noContent();
    }

    private function log(Department $department, string $event, string $description): void
    {
        $logger = activity('department')->performedOn($department)->event($event);

        if (auth()->check()) {
            $logger->causedBy(auth()->user());
        }

        $logger->log($description);
    }
}
