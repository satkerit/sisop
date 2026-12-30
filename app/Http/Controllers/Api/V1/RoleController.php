<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class RoleController extends ApiController
{
    public function index(): JsonResponse
    {
        $userCounts = DB::table('model_has_roles')
            ->where('model_type', (new User)->getMorphClass())
            ->selectRaw('role_id, COUNT(*) as total')
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $roles = Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
                'users_count' => (int) ($userCounts[$role->id] ?? 0),
            ])
            ->all();

        return $this->success($roles, 'Daftar role.');
    }

    public function permissions(): JsonResponse
    {
        $roles = Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => [
                'role' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ])
            ->all();

        return $this->success($roles, 'Daftar permission per role.');
    }
}
