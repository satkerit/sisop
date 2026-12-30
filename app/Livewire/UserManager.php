<?php

namespace App\Livewire;

use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

class UserManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = '';

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $department_id = '';

    public bool $is_active = true;

    /** @var list<string> */
    public array $roles = [];

    public string $feedback = '';

    public string $errorMessage = '';

    public function mount(): void
    {
        Gate::authorize('users.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'roleFilter', 'statusFilter'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'roleFilter', 'statusFilter']);
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetMessages();
        $this->reset(['editingId', 'name', 'email', 'password', 'department_id', 'roles']);
        $this->is_active = true;
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $this->resetMessages();
        Gate::authorize('users.manage');

        $user = User::query()->findOrFail($id);

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->department_id = $user->department_id !== null ? (string) $user->department_id : '';
        $this->is_active = (bool) $user->is_active;
        $this->roles = $user->getRoleNames()->values()->all();
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->resetMessages();
        Gate::authorize('users.manage');

        $isEdit = $this->editingId !== null;
        $roleNames = array_column(RoleEnum::cases(), 'value');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            'password' => $isEdit ? ['nullable', 'string', 'min:8'] : ['required', 'string', 'min:8'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'is_active' => ['boolean'],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::in($roleNames)],
        ];

        $this->validate($rules);

        $roles = array_values(array_unique($this->roles));

        if ($isEdit) {
            $user = User::query()->findOrFail($this->editingId);
            $isSelf = $user->id === auth()->id();

            if ($isSelf && ! $this->is_active) {
                $this->errorMessage = 'Anda tidak dapat menonaktifkan akun sendiri.';

                return;
            }

            if ($isSelf && $user->hasRole(RoleEnum::SuperAdmin->value) && ! in_array(RoleEnum::SuperAdmin->value, $roles, true)) {
                $this->errorMessage = 'Anda tidak dapat mencabut role super-admin dari akun sendiri.';

                return;
            }

            $user->fill([
                'name' => trim($this->name),
                'email' => trim($this->email),
                'department_id' => $this->department_id !== '' ? (int) $this->department_id : null,
                'is_active' => $this->is_active,
            ]);

            if ($this->password !== '') {
                $user->password = $this->password;
            }

            $changes = $user->getDirty();

            if ($changes !== []) {
                $user->save();
                $this->log($user, 'updated', 'Memperbarui pengguna '.$user->email, ['changes' => array_keys($changes)]);
            }

            if ($user->getRoleNames()->values()->all() !== $roles) {
                $user->syncRoles($roles);
                $this->log($user, 'roles_synced', 'Menyinkronkan role pengguna '.$user->email, ['roles' => $roles]);
            }

            $this->feedback = 'Pengguna berhasil diperbarui.';
        } else {
            $user = User::query()->create([
                'name' => trim($this->name),
                'email' => trim($this->email),
                'password' => $this->password,
                'department_id' => $this->department_id !== '' ? (int) $this->department_id : null,
                'is_active' => $this->is_active,
            ]);

            $user->syncRoles($roles);
            $this->log($user, 'created', 'Membuat pengguna '.$user->email, ['roles' => $roles]);

            $this->feedback = 'Pengguna berhasil dibuat.';
        }

        $this->reset(['editingId', 'name', 'email', 'password', 'department_id', 'roles']);
        $this->is_active = true;
    }

    public function delete(int $id): void
    {
        $this->resetMessages();
        Gate::authorize('users.manage');

        $user = User::query()->findOrFail($id);

        if ($user->id === auth()->id()) {
            $this->errorMessage = 'Anda tidak dapat menghapus akun sendiri.';

            return;
        }

        if ($this->hasHistory($user)) {
            $this->errorMessage = 'Pengguna memiliki riwayat transaksi dan tidak dapat dihapus. Nonaktifkan melalui status aktif.';

            return;
        }

        $email = $user->email;
        $user->delete();
        activity('user')->causedBy(auth()->user())->event('deleted')->withProperties(['email' => $email])->log('Menghapus pengguna '.$email);

        if ($this->editingId === $id) {
            $this->create();
        }

        $this->feedback = 'Pengguna berhasil dihapus.';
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
        activity('user')
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->event($event)
            ->withProperties($properties)
            ->log($description);
    }

    private function resetMessages(): void
    {
        $this->feedback = '';
        $this->errorMessage = '';
    }

    public function render(): View
    {
        $query = User::query()->with(['department', 'roles']);

        $search = trim($this->search);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }

        if ($this->roleFilter !== '') {
            $role = $this->roleFilter;
            $query->whereHas('roles', fn (Builder $q) => $q->where('name', $role));
        }

        if ($this->statusFilter !== '') {
            $query->where('is_active', $this->statusFilter === 'active');
        }

        $users = $query->orderBy('name')->orderBy('id')->paginate(10);

        return view('livewire.user-manager', [
            'users' => $users,
            'departments' => Department::query()->orderBy('name')->get(),
            'roleOptions' => RoleEnum::cases(),
            'canManage' => auth()->user()->can('users.manage'),
        ])->layout('layouts.app', ['title' => 'Pengguna - Sistem Manajemen SOP']);
    }
}
