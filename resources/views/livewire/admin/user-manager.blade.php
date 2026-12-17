<x-container class="mt-6 sm:mt-10">
    <div class="max-w-5xl mx-auto">
        <x-admin.back-link />

        <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="flex items-center gap-x-3">
                    <x-pixelarticon
                        name="user"
                        :size="32"
                        class="text-cod-gray-900 dark:text-cod-gray-100"
                    />
                    <h1 class="text-3xl text-cod-gray-900 dark:text-cod-gray-100">User Manager</h1>
                </div>
                <p class="mt-2 text-xl text-cod-gray-600 dark:text-cod-gray-400">
                    Create accounts, assign admin access, and regenerate temporary passwords.
                </p>
            </div>

            <button
                type="button"
                wire:click="openAddModal"
                @click="$dispatch('loader-top-on')"
                class="inline-flex items-center px-4 py-1.5 border border-transparent text-xl font-medium rounded-md text-white bg-rose-600 hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-rose-500 transition duration-150 ease-in-out"
            >
                Add User
            </button>
        </div>

        @if (session()->has('success'))
            <div class="mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline">{{ session('success') }}</span>
            </div>
        @endif
        @if (session()->has('error'))
            <div class="mb-4 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline">{{ session('error') }}</span>
            </div>
        @endif

        @if ($generatedPassword)
            <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 dark:border-amber-700 dark:bg-amber-950/40 px-4 py-4">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-xl font-medium text-amber-900 dark:text-amber-100">Temporary password</h2>
                        <p class="mt-1 text-base text-amber-800 dark:text-amber-200">
                            For <span class="font-mono">{{ $generatedPasswordFor }}</span>. Copy it now — it will not be shown again. The user can change it later in their profile.
                        </p>
                        <p class="mt-3 font-mono text-2xl break-all text-amber-950 dark:text-amber-50 select-all">{{ $generatedPassword }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="clearGeneratedPassword"
                        @click="$dispatch('loader-top-on')"
                        class="shrink-0 text-amber-700 hover:text-amber-900 dark:text-amber-200 dark:hover:text-amber-50"
                        aria-label="Dismiss password"
                    >
                        <x-pixelarticon name="close" :size="20" />
                    </button>
                </div>
            </div>
        @endif

        <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="user-search" class="block text-xl font-medium text-cod-gray-700 dark:text-cod-gray-300 mb-2">Search</label>
                <input
                    wire:model.live.debounce.300ms="search"
                    @input="$dispatch('loader-top-on')"
                    id="user-search"
                    type="search"
                    placeholder="Name, email, IP, or location…"
                    class="form-field w-full px-3 py-2"
                >
            </div>
            <div>
                <label for="role-filter" class="block text-xl font-medium text-cod-gray-700 dark:text-cod-gray-300 mb-2">Role</label>
                <select
                    wire:model.live="roleFilter"
                    @change="$dispatch('loader-top-on')"
                    id="role-filter"
                    class="form-field w-full px-3 py-2"
                >
                    <option value="all">All users</option>
                    <option value="admin">Admins</option>
                    <option value="user">Non-admins</option>
                </select>
            </div>
        </div>

        <div class="bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg overflow-hidden">
            <div class="px-6 py-4 border-b border-cod-gray-200 dark:border-cod-gray-700 flex items-center justify-between gap-3">
                <h2 class="text-2xl font-medium text-cod-gray-900 dark:text-cod-gray-100">Users</h2>
                <span class="text-base text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">{{ $users->total() }} total</span>
            </div>

            <div class="divide-y divide-cod-gray-200 dark:divide-cod-gray-700">
                @forelse ($users as $user)
                    <div wire:key="user-row-{{ $user->id }}" class="px-6 py-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 truncate">{{ $user->name }}</span>
                                @if ($user->hasRole('admin'))
                                    <span class="text-sm bg-rose-100 dark:bg-rose-900 text-rose-700 dark:text-rose-200 px-2 py-0.5 rounded">Admin</span>
                                @endif
                                @if ($user->id === auth()->id())
                                    <span class="text-sm bg-cod-gray-200 dark:bg-cod-gray-700 text-cod-gray-700 dark:text-cod-gray-200 px-2 py-0.5 rounded">You</span>
                                @endif
                            </div>
                            <div class="text-xl text-cod-gray-600 dark:text-cod-gray-400 truncate">{{ $user->email }}</div>
                            <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mt-0.5">
                                Registered {{ $user->created_at?->timezone(config('app.timezone'))->format('M j, Y') ?? '—' }}
                                <span class="text-cod-gray-400 dark:text-cod-gray-500">·</span>
                                {{ $user->created_at?->timezone(config('app.timezone'))->format('H:i') ?? '' }}
                            </div>
                            @if ($user->registered_ip || $user->registered_location)
                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mt-0.5">
                                    @if ($user->registered_location)
                                        <span>{{ $user->registered_location }}</span>
                                    @endif
                                    @if ($user->registered_ip)
                                        @if ($user->registered_location)
                                            <span class="text-cod-gray-400 dark:text-cod-gray-500">·</span>
                                        @endif
                                        <span class="font-mono">{{ $user->registered_ip }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="flex items-center gap-3 shrink-0">
                            <button
                                type="button"
                                wire:click="openEditModal({{ $user->id }})"
                                @click="$dispatch('loader-top-on')"
                                class="inline-flex items-center px-4 py-1.5 border border-cod-gray-300 dark:border-cod-gray-600 text-xl font-medium rounded-md text-cod-gray-700 dark:text-cod-gray-200 bg-cod-gray-100 dark:bg-cod-gray-700 hover:bg-cod-gray-200 dark:hover:bg-cod-gray-600 transition duration-150 ease-in-out"
                            >
                                Edit
                            </button>
                            @unless ($user->id === auth()->id())
                                <button
                                    type="button"
                                    wire:click="openDeleteModal({{ $user->id }})"
                                    @click="$dispatch('loader-top-on')"
                                    class="inline-flex items-center px-4 py-1.5 border border-cod-gray-300 dark:border-cod-gray-600 text-xl font-medium rounded-md text-red-700 dark:text-red-300 bg-cod-gray-100 dark:bg-cod-gray-700 hover:bg-red-50 dark:hover:bg-red-950/40 transition duration-150 ease-in-out"
                                >
                                    Delete
                                </button>
                            @endunless
                        </div>
                    </div>
                @empty
                    <div class="px-6 py-10 text-center text-xl text-cod-gray-500 dark:text-cod-gray-400">
                        No users match these filters.
                    </div>
                @endforelse
            </div>

            @if ($users->hasPages())
                <div class="px-6 py-4 border-t border-cod-gray-200 dark:border-cod-gray-700">
                    {{ $users->links() }}
                </div>
            @endif
        </div>
    </div>

    @if ($showFormModal)
        <div
            class="fixed inset-0 z-[100] overflow-y-auto"
            role="dialog"
            aria-modal="true"
            x-data
            x-init="document.body.style.overflow = 'hidden'"
            @keydown.escape.window="$dispatch('loader-top-on'); $wire.closeFormModal()"
        >
            <div class="flex min-h-screen items-center justify-center px-4 pt-20 pb-8">
                <div
                    class="fixed inset-0 bg-black/60 backdrop-blur-sm"
                    wire:click="closeFormModal"
                    @click="$dispatch('loader-top-on')"
                    aria-hidden="true"
                ></div>
                <div class="relative w-full max-w-lg rounded-xl bg-cod-gray-50 shadow-2xl dark:bg-cod-gray-900" @click.stop>
                    <div class="flex items-center justify-between gap-x-3 px-6 py-4 border-b border-cod-gray-200 dark:border-cod-gray-700">
                        <h3 class="text-2xl font-semibold text-cod-gray-900 dark:text-cod-gray-100">
                            {{ $modalMode === 'add' ? 'Add User' : 'Edit User' }}
                        </h3>
                        <button
                            type="button"
                            wire:click="closeFormModal"
                            @click="$dispatch('loader-top-on')"
                            class="text-cod-gray-400 hover:text-cod-gray-600 dark:hover:text-cod-gray-200"
                            aria-label="Close"
                        >
                            <x-pixelarticon name="close" :size="20" />
                        </button>
                    </div>

                    <form wire:submit="saveUser" @submit="$dispatch('loader-top-on')" class="px-6 py-5 space-y-4">
                        <div>
                            <label for="user-name" class="block text-xl font-medium text-cod-gray-700 dark:text-cod-gray-300 mb-2">Name</label>
                            <input wire:model="name" id="user-name" type="text" required class="form-field w-full px-3 py-2">
                            @error('name')
                                <p class="mt-2 text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="user-email" class="block text-xl font-medium text-cod-gray-700 dark:text-cod-gray-300 mb-2">Email</label>
                            <input wire:model="email" id="user-email" type="email" required class="form-field w-full px-3 py-2">
                            @error('email')
                                <p class="mt-2 text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <label class="inline-flex items-center gap-x-3 text-xl text-cod-gray-700 dark:text-cod-gray-300">
                            <input wire:model="isAdmin" type="checkbox" class="rounded border-cod-gray-300 text-rose-600 focus:ring-rose-500">
                            Admin access
                        </label>
                        @error('isAdmin')
                            <p class="text-red-600">{{ $message }}</p>
                        @enderror

                        @if ($modalMode === 'add')
                            <p class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                A temporary password will be generated after create. The user can change it later in their profile.
                            </p>
                        @endif

                        <div class="pt-2 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div>
                                @if ($modalMode === 'edit')
                                    <button
                                        type="button"
                                        wire:click="regeneratePassword"
                                        @click="$dispatch('loader-top-on')"
                                        wire:loading.attr="disabled"
                                        wire:target="regeneratePassword"
                                        class="inline-flex items-center px-4 py-1.5 rounded-md text-xl border border-cod-gray-300 dark:border-cod-gray-600 text-cod-gray-700 dark:text-cod-gray-300 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-800 smooth-300 disabled:opacity-60"
                                    >
                                        Regenerate password
                                    </button>
                                @endif
                            </div>

                            <div class="flex items-center justify-end gap-x-3">
                                <button
                                    type="button"
                                    wire:click="closeFormModal"
                                    @click="$dispatch('loader-top-on')"
                                    class="px-4 py-1.5 rounded-md text-xl border border-cod-gray-300 dark:border-cod-gray-600 text-cod-gray-700 dark:text-cod-gray-300 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-800 smooth-300"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="saveUser"
                                    class="inline-flex items-center px-5 py-1.5 rounded-md text-xl font-medium text-white bg-rose-600 hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-500 smooth-300 disabled:opacity-60"
                                >
                                    {{ $modalMode === 'add' ? 'Create User' : 'Save Changes' }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if ($showDeleteModal)
        <div
            class="fixed inset-0 z-[100] overflow-y-auto"
            role="dialog"
            aria-modal="true"
            x-data
            x-init="document.body.style.overflow = 'hidden'"
            @keydown.escape.window="$dispatch('loader-top-on'); $wire.closeDeleteModal()"
        >
            <div class="flex min-h-screen items-center justify-center px-4 pt-20 pb-8">
                <div
                    class="fixed inset-0 bg-black/60 backdrop-blur-sm"
                    wire:click="closeDeleteModal"
                    @click="$dispatch('loader-top-on')"
                    aria-hidden="true"
                ></div>
                <div class="relative w-full max-w-lg rounded-xl bg-cod-gray-50 shadow-2xl dark:bg-cod-gray-900" @click.stop>
                    <div class="flex items-center gap-x-3 px-6 py-4 border-b border-cod-gray-200 dark:border-cod-gray-700">
                        <div class="flex-shrink-0 flex items-center justify-center w-10 h-10 rounded-full bg-red-100 dark:bg-red-900/40">
                            <svg class="h-5 w-5 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-2xl font-semibold text-cod-gray-900 dark:text-cod-gray-100">Delete User</h3>
                            <p class="text-base font-mono text-cod-gray-500 dark:text-cod-gray-400 mt-0.5 truncate max-w-xs">{{ $deletingUserName }}</p>
                        </div>
                    </div>

                    <div class="px-6 py-5">
                        <div class="rounded-md bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800 px-4 py-3 text-base text-red-800 dark:text-red-300">
                            This will permanently delete the account. This action cannot be undone.
                        </div>
                    </div>

                    <div class="px-6 py-4 border-t border-cod-gray-200 dark:border-cod-gray-700 flex items-center justify-between gap-x-4">
                        <button
                            type="button"
                            wire:click="closeDeleteModal"
                            @click="$dispatch('loader-top-on')"
                            class="px-4 py-1.5 rounded-md text-xl border border-cod-gray-300 dark:border-cod-gray-600 text-cod-gray-700 dark:text-cod-gray-300 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-800 smooth-300"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            wire:click="confirmDelete"
                            @click="$dispatch('loader-top-on')"
                            wire:loading.attr="disabled"
                            wire:target="confirmDelete"
                            class="inline-flex items-center gap-x-2 px-5 py-1.5 rounded-md text-xl font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 smooth-300 disabled:opacity-60"
                        >
                            <svg wire:loading wire:target="confirmDelete" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                            </svg>
                            <span wire:loading.remove wire:target="confirmDelete">Delete</span>
                            <span wire:loading wire:target="confirmDelete">Deleting…</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</x-container>
