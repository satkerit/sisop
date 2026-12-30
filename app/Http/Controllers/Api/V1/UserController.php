<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\SyncRolesRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

class UserController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'department_id' => ['nullable', 'integer'],
            'role' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = User::query()->with(['department', 'roles.permissions']);

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->query('department_id'));
        }

        if ($request->filled('role')) {
            $role = (string) $request->query('role');
            $query->whereHas('roles', fn (Builder $q) => $q->where('name', $role));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }

        $users = $query->orderBy('name')->orderBy('id')->paginate($this->perPage($request));

        return $this->paginated($users, UserResource::class, 'Daftar pengguna.');
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $roles = $data['roles'] ?? [];
        unset($data['roles']);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'department_id' => $data['department_id'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $user->syncRoles($roles);

        $user->load(['department', 'roles.permissions']);
        $this->log($user, 'created', 'Membuat pengguna '.$user->email, ['roles' => $roles]);

        return $this->success((new UserResource($user))->resolve(), 'Pengguna berhasil dibuat.', 201);
    }

    public function show(User $user): JsonResponse
    {
        $user->load(['department', 'roles.permissions']);

        return $this->success((new UserResource($user))->resolve(), 'Detail pengguna.');
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();

        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $user->id === $actor->id) {
            throw ValidationException::withMessages([
                'is_active' => ['Anda tidak dapat menonaktifkan akun sendiri.'],
            ]);
        }

        if (array_key_exists('password', $data) && blank($data['password'])) {
            unset($data['password']);
        }

        $user->fill($data);
        $changes = $user->getDirty();

        if ($changes !== []) {
            $user->save();
            $this->log($user, 'updated', 'Memperbarui pengguna '.$user->email, ['changes' => array_keys($changes)]);
        }

        $user->load(['department', 'roles.permissions']);

        return $this->success((new UserResource($user))->resolve(), 'Pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): Response
    {
        if ($user->id === $request->user()->id) {
            throw new ConflictException('Anda tidak dapat menghapus akun sendiri.');
        }

        if ($this->hasHistory($user)) {
            throw new ConflictException('Pengguna memiliki riwayat transaksi dan tidak dapat dihapus. Nonaktifkan melalui is_active=false.');
        }

        $email = $user->email;
        $user->delete();
        activity('user')->causedBy($request->user())->event('deleted')->withProperties(['email' => $email])->log('Menghapus pengguna '.$email);

        return response()->noContent();
    }

    public function syncRoles(SyncRolesRequest $request, User $user): JsonResponse
    {
        $roles = $request->validated('roles');

        if ($user->id === $request->user()->id && ! in_array('super-admin', $roles, true)) {
            throw ValidationException::withMessages([
                'roles' => ['Anda tidak dapat mencabut role super-admin dari akun sendiri.'],
            ]);
        }

        $user->syncRoles($roles);
        $user->load(['department', 'roles.permissions']);
        $this->log($user, 'roles_synced', 'Menyinkronkan role pengguna '.$user->email, ['roles' => $roles]);

        return $this->success((new UserResource($user))->resolve(), 'Role pengguna berhasil diperbarui.');
    }

    private function hasHistory(User $user): bool
    {
        return $user->createdSops()->withTrashed()->exists()
            || $user->createdVersions()->exists()
            || $user->acknowledgements()->exists()
            || SopVersion::query()->where('approved_by', $user->id)->exists()
            || Activity::query()
                ->where('causer_id', $user->id)
                ->where('causer_type', $user->getMorphClass())
                ->exists();
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(User $user, string $event, string $description, array $properties = []): void
    {
        $logger = activity('user')->performedOn($user)->event($event)->withProperties($properties);

        if (auth()->check()) {
            $logger->causedBy(auth()->user());
        }

        $logger->log($description);
    }
}
