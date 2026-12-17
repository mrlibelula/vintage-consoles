<?php

use App\Livewire\Admin\UserManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
});

function userManagerAdmin(): User
{
    $admin = User::factory()->create([
        'name' => 'Site Admin',
        'email' => 'admin@example.com',
    ]);
    $admin->assignRole(['admin', 'user']);

    return $admin;
}

describe('Access control', function () {
    it('redirects guests to login', function () {
        $this->get('/admin/users')->assertRedirect('/login');
    });

    it('forbids non-admin users', function () {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin/users')->assertStatus(403);
    });

    it('allows admin users', function () {
        $admin = userManagerAdmin();

        $this->actingAs($admin)->get('/admin/users')
            ->assertStatus(200)
            ->assertSeeLivewire('admin.user-manager')
            ->assertSee('User Manager');
    });

    it('shows when each user registered', function () {
        $admin = userManagerAdmin();
        $admin->forceFill([
            'created_at' => now()->setTimezone(config('app.timezone'))->setDate(2024, 3, 15)->setTime(14, 30),
        ])->save();

        $this->actingAs($admin)->get('/admin/users')
            ->assertOk()
            ->assertSee('Registered Mar 15, 2024')
            ->assertSee('14:30');
    });
});

describe('User listing', function () {
    it('lists users and filters by search and role', function () {
        $admin = userManagerAdmin();
        $player = User::factory()->create([
            'name' => 'Player One',
            'email' => 'player@example.com',
        ]);
        $player->assignRole('user');

        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->assertSee('Site Admin')
            ->assertSee('Player One')
            ->set('search', 'player@')
            ->assertSee('Player One')
            ->assertDontSee('Site Admin')
            ->set('search', '')
            ->set('roleFilter', 'admin')
            ->assertSee('Site Admin')
            ->assertDontSee('Player One');
    });
});

describe('User CRUD', function () {
    it('creates a user with an auto-generated password and optional admin role', function () {
        $admin = userManagerAdmin();

        $component = Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openAddModal')
            ->set('name', 'New Player')
            ->set('email', 'new@example.com')
            ->set('isAdmin', true)
            ->call('saveUser')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false);

        $created = User::query()->where('email', 'new@example.com')->first();

        expect($created)->not->toBeNull()
            ->and($created->name)->toBe('New Player')
            ->and($created->email_verified_at)->not->toBeNull()
            ->and($created->hasRole('admin'))->toBeTrue()
            ->and($created->hasRole('user'))->toBeTrue()
            ->and($component->get('generatedPassword'))->not->toBeNull()
            ->and(Hash::check($component->get('generatedPassword'), $created->password))->toBeTrue();
    });

    it('updates a user name email and admin role', function () {
        $admin = userManagerAdmin();
        $player = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
        ]);
        $player->assignRole('user');

        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openEditModal', $player->id)
            ->set('name', 'Updated Name')
            ->set('email', 'updated@example.com')
            ->set('isAdmin', true)
            ->call('saveUser')
            ->assertHasNoErrors();

        $player->refresh();

        expect($player->name)->toBe('Updated Name')
            ->and($player->email)->toBe('updated@example.com')
            ->and($player->hasRole('admin'))->toBeTrue()
            ->and($player->hasRole('user'))->toBeTrue();
    });

    it('regenerates a temporary password for an existing user', function () {
        $admin = userManagerAdmin();
        $player = User::factory()->create([
            'email' => 'resetme@example.com',
            'password' => Hash::make('old-password'),
        ]);
        $player->assignRole('user');

        $component = Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openEditModal', $player->id)
            ->call('regeneratePassword')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false);

        $plain = $component->get('generatedPassword');

        expect($plain)->not->toBeNull()
            ->and(Hash::check($plain, $player->fresh()->password))->toBeTrue()
            ->and(Hash::check('old-password', $player->fresh()->password))->toBeFalse();
    });

    it('deletes another user', function () {
        $admin = userManagerAdmin();
        $player = User::factory()->create(['name' => 'Doomed']);
        $player->assignRole('user');

        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openDeleteModal', $player->id)
            ->assertSet('showDeleteModal', true)
            ->call('confirmDelete')
            ->assertSet('showDeleteModal', false);

        expect(User::query()->find($player->id))->toBeNull();
    });
});

describe('Self-protection', function () {
    it('prevents an admin from removing their own admin role', function () {
        $admin = userManagerAdmin();

        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openEditModal', $admin->id)
            ->set('isAdmin', false)
            ->call('saveUser')
            ->assertHasErrors(['isAdmin']);

        expect($admin->fresh()->hasRole('admin'))->toBeTrue();
    });

    it('prevents an admin from deleting themselves', function () {
        $admin = userManagerAdmin();

        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openDeleteModal', $admin->id)
            ->assertSet('showDeleteModal', false);

        expect(User::query()->find($admin->id))->not->toBeNull();
    });
});
