<?php

use App\Livewire\Admin\VisitorAudit;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
});

function visitorAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

function seedVisitorLogs(): void
{
    $user = User::factory()->create(['name' => 'Player One', 'email' => 'player@example.com']);
    $admin = User::factory()->create(['name' => 'Site Admin', 'email' => 'admin@example.com']);
    $admin->assignRole('admin');

    VisitorLog::query()->create([
        'user_id' => $user->id,
        'is_admin' => false,
        'session_id' => 'sess-player',
        'ip_address' => '203.0.113.10',
        'location' => 'Caracas, Capital District, VE',
        'path' => '/emulator/nes/contra',
        'route_name' => 'play',
        'console_short_name' => 'nes',
        'game_slug' => 'contra',
        'referer' => 'https://example.com/',
        'user_agent' => 'Mozilla/5.0 Firefox/121.0',
        'browser' => 'Firefox',
        'device_type' => 'desktop',
        'created_at' => now(),
    ]);

    VisitorLog::query()->create([
        'user_id' => null,
        'is_admin' => false,
        'session_id' => 'sess-guest',
        'ip_address' => '198.51.100.20',
        'location' => 'Bogotá, Cundinamarca, CO',
        'path' => '/games/genres/action',
        'route_name' => 'genres',
        'console_short_name' => null,
        'game_slug' => null,
        'referer' => null,
        'user_agent' => 'Mozilla/5.0 Chrome/120.0',
        'browser' => 'Chrome',
        'device_type' => 'mobile',
        'created_at' => now()->subDays(2),
    ]);

    VisitorLog::query()->create([
        'user_id' => $admin->id,
        'is_admin' => true,
        'session_id' => 'sess-admin',
        'ip_address' => '127.0.0.1',
        'path' => '/admin/games',
        'route_name' => 'admin.games',
        'console_short_name' => null,
        'game_slug' => null,
        'referer' => null,
        'user_agent' => 'Mozilla/5.0 Chrome/120.0',
        'browser' => 'Chrome',
        'device_type' => 'desktop',
        'created_at' => now(),
    ]);

    VisitorLog::query()->create([
        'user_id' => null,
        'is_admin' => false,
        'session_id' => 'sess-old',
        'ip_address' => '192.0.2.1',
        'path' => '/',
        'route_name' => 'home',
        'console_short_name' => null,
        'game_slug' => null,
        'referer' => null,
        'user_agent' => 'Mozilla/5.0',
        'browser' => 'Other',
        'device_type' => 'desktop',
        'created_at' => now()->subDays(45),
    ]);
}

describe('Access control', function () {
    it('redirects guests to login', function () {
        $this->get('/admin/visitors')->assertRedirect('/login');
    });

    it('forbids non-admin users', function () {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin/visitors')->assertStatus(403);
    });

    it('allows admin users', function () {
        $admin = visitorAdmin();

        $this->actingAs($admin)->get('/admin/visitors')
            ->assertOk()
            ->assertSeeLivewire('admin.visitor-audit');
    });
});

describe('Visitor audit filters', function () {
    it('hides admin visits by default', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->assertSet('hideAdmins', true)
            ->assertSee('Player One')
            ->assertDontSee('Site Admin');
    });

    it('can show admin visits when toggle is off', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->set('hideAdmins', false)
            ->assertSee('Site Admin');
    });

    it('filters by visitor type guest', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->set('visitorType', 'guest')
            ->assertSee('/games/genres/action')
            ->assertViewHas('logs', function ($logs) {
                return $logs->count() === 1
                    && $logs->first()->user_id === null
                    && $logs->first()->path === '/games/genres/action';
            });
    });

    it('filters by section play', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->set('section', 'play')
            ->assertSee('contra')
            ->assertDontSee('/games/genres/action');
    });

    it('filters by search term', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->set('search', '203.0.113.10')
            ->assertSee('Player One')
            ->assertDontSee('/games/genres/action');
    });

    it('shows and filters by visit location', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->assertSee('Caracas, Capital District, VE')
            ->assertSee('203.0.113.10')
            ->set('search', 'Bogotá')
            ->assertSee('/games/genres/action')
            ->assertSee('198.51.100.20')
            ->assertViewHas('logs', function ($logs) {
                return $logs->count() === 1
                    && $logs->first()->location === 'Bogotá, Cundinamarca, CO'
                    && $logs->first()->path === '/games/genres/action';
            });
    });

    it('shows today stats for non-admin visits', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->assertViewHas('stats', function (array $stats) {
                return $stats['visits_today'] === 1
                    && $stats['authenticated_today'] === 1
                    && $stats['guest_today'] === 0
                    && $stats['top_game_today']?->game_slug === 'contra';
            });
    });

    it('prunes logs older than 30 days', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        expect(VisitorLog::query()->count())->toBe(4);

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->call('pruneOld')
            ->assertSee('Pruned 1 visit');

        expect(VisitorLog::query()->count())->toBe(3)
            ->and(VisitorLog::query()->where('session_id', 'sess-old')->exists())->toBeFalse();
    });

    it('builds user highlight widgets and can filter by clicking a user', function () {
        seedVisitorLogs();
        $admin = visitorAdmin();

        $component = Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->assertSee('Most active')
            ->assertSee('Recent users')
            ->assertSee('New users')
            ->assertViewHas('userHighlights', function (array $highlights) {
                return $highlights['most_active']->count() >= 1
                    && $highlights['recent']->count() >= 1
                    && $highlights['new_users']->count() >= 1
                    && $highlights['most_active']->contains(fn ($row) => $row->user?->name === 'Player One')
                    && $highlights['most_active']->doesntContain(fn ($row) => $row->user?->name === 'Site Admin');
            });

        $component->call('filterBySearch', 'Player One')
            ->assertSet('search', 'Player One')
            ->assertSee('Player One')
            ->assertDontSee('/games/genres/action');
    });

    it('turns off the top loader after pagination completes', function () {
        $admin = visitorAdmin();

        foreach (range(1, 3) as $i) {
            VisitorLog::query()->create([
                'user_id' => null,
                'is_admin' => false,
                'session_id' => "sess-page-{$i}",
                'ip_address' => "203.0.113.{$i}",
                'path' => "/page-{$i}",
                'route_name' => 'home',
                'console_short_name' => null,
                'game_slug' => null,
                'referer' => null,
                'user_agent' => 'Mozilla/5.0',
                'browser' => 'Chrome',
                'device_type' => 'desktop',
                'created_at' => now()->subMinutes($i),
            ]);
        }

        Livewire::actingAs($admin)
            ->test(VisitorAudit::class)
            ->set('perPage', 1)
            ->call('nextPage')
            ->assertDispatched('loader-top-off')
            ->assertDispatched('skeleton-lista-off');
    });
});
