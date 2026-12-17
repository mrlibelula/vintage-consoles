<?php

use App\Livewire\Admin\PlayAudit;
use App\Models\Console;
use App\Models\Game;
use App\Models\GamePlaySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
});

function playAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

function seedPlaySessions(): array
{
    $nes = Console::factory()->nes()->create();
    $snes = Console::factory()->create([
        'id' => 2,
        'short_name' => 'SNES',
        'long_name' => 'Super Nintendo',
    ]);

    $contra = Game::factory()->create([
        'console_id' => $nes->id,
        'title' => 'Contra',
        'slug' => 'contra',
    ]);
    $mario = Game::factory()->create([
        'console_id' => $snes->id,
        'title' => 'Super Mario World',
        'slug' => 'super-mario-world',
    ]);

    $player = User::factory()->create(['name' => 'Player One', 'email' => 'player@example.com']);
    $admin = User::factory()->create(['name' => 'Site Admin', 'email' => 'admin@example.com']);
    $admin->assignRole('admin');

    GamePlaySession::query()->create([
        'play_token' => (string) Str::uuid(),
        'user_id' => $player->id,
        'is_admin' => false,
        'guest_token' => null,
        'session_id' => 'sess-player',
        'game_id' => $contra->id,
        'console_id' => $nes->id,
        'console_short_name' => 'nes',
        'game_slug' => 'contra',
        'game_title' => 'Contra',
        'emulator' => 'emulatorjs',
        'active_seconds' => 120,
        'input_events' => 40,
        'input_sources' => 'keyboard,gamepad',
        'ip_address' => '203.0.113.10',
        'location' => 'Caracas, VE',
        'browser' => 'Firefox',
        'device_type' => 'desktop',
        'started_at' => now()->subMinutes(5),
        'qualified_at' => now()->subMinutes(4),
        'last_heartbeat_at' => now()->subMinute(),
    ]);

    GamePlaySession::query()->create([
        'play_token' => (string) Str::uuid(),
        'user_id' => null,
        'is_admin' => false,
        'guest_token' => 'guestabc123',
        'session_id' => 'sess-guest',
        'game_id' => $mario->id,
        'console_id' => $snes->id,
        'console_short_name' => 'snes',
        'game_slug' => 'super-mario-world',
        'game_title' => 'Super Mario World',
        'emulator' => 'emulatorjs',
        'active_seconds' => 45,
        'input_events' => 10,
        'input_sources' => 'pointer',
        'ip_address' => '198.51.100.20',
        'location' => 'Bogotá, CO',
        'browser' => 'Chrome',
        'device_type' => 'mobile',
        'started_at' => now()->subDays(2)->subMinutes(2),
        'qualified_at' => now()->subDays(2),
        'last_heartbeat_at' => now()->subDays(2),
    ]);

    GamePlaySession::query()->create([
        'play_token' => (string) Str::uuid(),
        'user_id' => $admin->id,
        'is_admin' => true,
        'guest_token' => null,
        'session_id' => 'sess-admin',
        'game_id' => $contra->id,
        'console_id' => $nes->id,
        'console_short_name' => 'nes',
        'game_slug' => 'contra',
        'game_title' => 'Contra',
        'emulator' => 'emulatorjs',
        'active_seconds' => 90,
        'input_events' => 20,
        'input_sources' => 'keyboard',
        'ip_address' => '127.0.0.1',
        'location' => null,
        'browser' => 'Chrome',
        'device_type' => 'desktop',
        'started_at' => now()->subMinutes(3),
        'qualified_at' => now()->subMinutes(2),
        'last_heartbeat_at' => now()->subMinute(),
    ]);

    return compact('nes', 'snes', 'contra', 'mario', 'player', 'admin');
}

describe('Access control', function () {
    it('redirects guests to login', function () {
        $this->get('/admin/plays')->assertRedirect('/login');
    });

    it('forbids non-admin users', function () {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin/plays')->assertStatus(403);
    });

    it('allows admin users', function () {
        $admin = playAdmin();

        $this->actingAs($admin)->get('/admin/plays')
            ->assertOk()
            ->assertSeeLivewire('admin.play-audit')
            ->assertSee('Admin Panel');
    });
});

describe('Play audit filters and views', function () {
    it('hides admin plays by default', function () {
        seedPlaySessions();
        $admin = playAdmin();

        Livewire::actingAs($admin)
            ->test(PlayAudit::class)
            ->assertSee('Contra')
            ->assertSee('Player One')
            ->assertDontSee('Site Admin')
            ->assertViewHas('stats', function (array $stats) {
                return $stats['plays_in_range'] === 2
                    && $stats['authenticated'] === 1
                    && $stats['guest'] === 1;
            });
    });

    it('filters by player type and search', function () {
        seedPlaySessions();
        $admin = playAdmin();

        Livewire::actingAs($admin)
            ->test(PlayAudit::class)
            ->set('playerType', 'guest')
            ->assertSee('Super Mario World')
            ->assertDontSee('Player One')
            ->set('playerType', 'all')
            ->set('search', 'Bogotá')
            ->assertSee('Super Mario World')
            ->assertDontSee('Player One');
    });

    it('filters by console', function () {
        $seed = seedPlaySessions();
        $admin = playAdmin();

        Livewire::actingAs($admin)
            ->test(PlayAudit::class)
            ->set('consoleFilter', (string) $seed['nes']->id)
            ->assertSee('Contra')
            ->assertDontSee('Super Mario World');
    });

    it('builds by-game leaderboard and can drill into sessions', function () {
        $seed = seedPlaySessions();
        $admin = playAdmin();

        Livewire::actingAs($admin)
            ->test(PlayAudit::class)
            ->call('setView', 'games')
            ->assertSet('view', 'games')
            ->assertViewHas('games', function ($games) {
                return $games->count() === 2
                    && $games->firstWhere('game_id', $games->first()->game_id) !== null;
            })
            ->call('filterByGame', $seed['contra']->id)
            ->assertSet('view', 'sessions')
            ->assertSet('gameId', $seed['contra']->id)
            ->assertSee('Contra')
            ->assertDontSee('Super Mario World');
    });

    it('turns off the top loader after pagination completes', function () {
        $seed = seedPlaySessions();
        $admin = playAdmin();

        foreach (range(1, 3) as $i) {
            GamePlaySession::query()->create([
                'play_token' => (string) Str::uuid(),
                'user_id' => null,
                'is_admin' => false,
                'guest_token' => "guest-page-{$i}",
                'session_id' => "sess-page-{$i}",
                'game_id' => $seed['contra']->id,
                'console_id' => $seed['nes']->id,
                'console_short_name' => 'nes',
                'game_slug' => 'contra',
                'game_title' => 'Contra',
                'emulator' => 'emulatorjs',
                'active_seconds' => 20 + $i,
                'input_events' => 5,
                'input_sources' => 'keyboard',
                'ip_address' => "203.0.113.{$i}",
                'browser' => 'Chrome',
                'device_type' => 'desktop',
                'started_at' => now()->subMinutes($i + 1),
                'qualified_at' => now()->subMinutes($i),
                'last_heartbeat_at' => now()->subMinutes($i),
            ]);
        }

        Livewire::actingAs($admin)
            ->test(PlayAudit::class)
            ->set('perPage', 1)
            ->call('nextPage')
            ->assertDispatched('loader-top-off')
            ->assertDispatched('skeleton-lista-off');
    });
});
