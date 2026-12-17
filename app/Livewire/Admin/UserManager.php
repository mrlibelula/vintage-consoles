<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Service\Tool;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

#[Layout('layouts.app')]
class UserManager extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $roleFilter = 'all';

    public int $perPage = 20;

    public bool $showFormModal = false;

    public bool $showDeleteModal = false;

    public string $modalMode = 'add';

    public ?int $editingUserId = null;

    public string $name = '';

    public string $email = '';

    public bool $isAdmin = false;

    public ?string $deletingUserName = null;

    public ?int $deletingUserId = null;

    public ?string $generatedPassword = null;

    public ?string $generatedPasswordFor = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRoleFilter(): void
    {
        $this->resetPage();
    }

    public function openAddModal(): void
    {
        $this->resetForm();
        $this->modalMode = 'add';
        $this->showFormModal = true;
        $this->clearGeneratedPassword();
    }

    public function openEditModal(int $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->resetValidation();
        $this->modalMode = 'edit';
        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->isAdmin = $user->hasRole('admin');
        $this->showFormModal = true;
        $this->clearGeneratedPassword();
    }

    public function closeFormModal(): void
    {
        $this->showFormModal = false;
        $this->resetForm();
        $this->unlockBodyScroll();
    }

    public function saveUser(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingUserId),
            ],
            'isAdmin' => ['boolean'],
        ]);

        if ($this->modalMode === 'add') {
            $this->createUser($validated);

            return;
        }

        $this->updateUser($validated);
    }

    public function regeneratePassword(): void
    {
        if ($this->modalMode !== 'edit' || $this->editingUserId === null) {
            return;
        }

        $user = User::query()->findOrFail($this->editingUserId);
        $plain = $this->makePassword();

        $user->forceFill([
            'password' => Hash::make($plain),
        ])->save();

        $this->generatedPassword = $plain;
        $this->generatedPasswordFor = $user->email;
        $this->showFormModal = false;
        $this->resetForm();
        $this->unlockBodyScroll();

        session()->flash('success', "Password regenerated for {$user->name}. Copy it now — it will not be shown again.");
    }

    public function clearGeneratedPassword(): void
    {
        $this->generatedPassword = null;
        $this->generatedPasswordFor = null;
    }

    public function openDeleteModal(int $userId): void
    {
        if ($userId === auth()->id()) {
            session()->flash('error', 'You cannot delete your own account.');

            return;
        }

        $user = User::query()->findOrFail($userId);

        $this->deletingUserId = $user->id;
        $this->deletingUserName = $user->name;
        $this->showDeleteModal = true;
        $this->clearGeneratedPassword();
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingUserId = null;
        $this->deletingUserName = null;
        $this->unlockBodyScroll();
    }

    public function confirmDelete(): void
    {
        if ($this->deletingUserId === null) {
            return;
        }

        if ($this->deletingUserId === auth()->id()) {
            session()->flash('error', 'You cannot delete your own account.');
            $this->closeDeleteModal();

            return;
        }

        $user = User::query()->findOrFail($this->deletingUserId);
        $name = $user->name;
        $user->delete();

        $this->closeDeleteModal();
        session()->flash('success', "Deleted user {$name}.");
    }

    public function render()
    {
        Tool::loadersOff($this, ['loader-top-off']);

        /** @var LengthAwarePaginator $users */
        $users = User::query()
            ->with('roles')
            ->when(trim($this->search) !== '', function ($query) {
                $term = '%'.trim($this->search).'%';

                $query->where(function ($builder) use ($term) {
                    $builder->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('registered_ip', 'like', $term)
                        ->orWhere('registered_location', 'like', $term);
                });
            })
            ->when($this->roleFilter === 'admin', fn ($query) => $query->role('admin'))
            ->when($this->roleFilter === 'user', function ($query) {
                $query->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'admin'));
            })
            ->orderBy('name')
            ->paginate($this->perPage);

        return view('livewire.admin.user-manager', [
            'users' => $users,
        ]);
    }

    private function createUser(array $validated): void
    {
        $this->ensureRolesExist();

        $plain = $this->makePassword();

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($plain),
        ]);

        $user->forceFill([
            'email_verified_at' => now(),
        ])->save();

        $roles = ['user'];
        if ($validated['isAdmin']) {
            $roles[] = 'admin';
        }
        $user->syncRoles($roles);

        $this->generatedPassword = $plain;
        $this->generatedPasswordFor = $user->email;
        $this->showFormModal = false;
        $this->resetForm();
        $this->unlockBodyScroll();

        session()->flash('success', "Created user {$user->name}. Copy the generated password now — it will not be shown again.");
    }

    private function updateUser(array $validated): void
    {
        $user = User::query()->findOrFail($this->editingUserId);
        $this->ensureRolesExist();

        if ($user->id === auth()->id() && ! $validated['isAdmin'] && $user->hasRole('admin')) {
            $this->addError('isAdmin', 'You cannot remove your own admin role.');

            return;
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ])->save();

        $roles = ['user'];
        if ($validated['isAdmin']) {
            $roles[] = 'admin';
        }
        $user->syncRoles($roles);

        $this->showFormModal = false;
        $this->resetForm();
        $this->unlockBodyScroll();

        session()->flash('success', "Updated user {$user->name}.");
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingUserId = null;
        $this->name = '';
        $this->email = '';
        $this->isAdmin = false;
        $this->modalMode = 'add';
    }

    private function makePassword(): string
    {
        return Str::password(16);
    }

    private function ensureRolesExist(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    }

    private function unlockBodyScroll(): void
    {
        $this->js('document.body.style.overflow = ""');
    }
}
