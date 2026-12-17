<?php

use App\Livewire\Admin\AdminMenu;
use App\Models\Console;
use App\Models\Game;
use App\Models\GamePlaySession;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    Storage::fake('local');
    Storage::fake('data');
});

function menuAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

describe('Access control', function () {
    it('redirects guests to login', function () {
        $this->get('/admin')->assertRedirect('/login');
    });

    it('forbids non-admin users', function () {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin')->assertStatus(403);
    });

    it('allows admin users', function () {
        $admin = menuAdmin();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSeeLivewire('admin.admin-menu')
            ->assertSee('Admin Panel')
            ->assertSee('Play Audit')
            ->assertSee('Visitor Audit')
            ->assertSee('Game Manager');
    });
});

describe('Admin menu content', function () {
    it('shows live quick stats on cards', function () {
        $console = Console::factory()->nes()->create();
        $game = Game::factory()->create([
            'console_id' => $console->id,
            'title' => 'Contra',
            'slug' => 'contra',
        ]);

        GamePlaySession::query()->create([
            'play_token' => (string) Str::uuid(),
            'user_id' => null,
            'is_admin' => false,
            'guest_token' => 'gueststats01',
            'session_id' => 'sess-stats',
            'game_id' => $game->id,
            'console_id' => $console->id,
            'console_short_name' => 'nes',
            'game_slug' => 'contra',
            'game_title' => 'Contra',
            'emulator' => 'emulatorjs',
            'active_seconds' => 30,
            'input_events' => 5,
            'input_sources' => 'keyboard',
            'ip_address' => '203.0.113.10',
            'browser' => 'Chrome',
            'device_type' => 'desktop',
            'started_at' => now()->subMinutes(2),
            'qualified_at' => now()->subMinute(),
            'last_heartbeat_at' => now()->subMinute(),
        ]);

        VisitorLog::query()->create([
            'user_id' => null,
            'is_admin' => false,
            'session_id' => 'sess-visit',
            'ip_address' => '203.0.113.11',
            'path' => '/',
            'route_name' => 'home',
            'console_short_name' => null,
            'game_slug' => null,
            'referer' => null,
            'user_agent' => 'Mozilla/5.0',
            'browser' => 'Chrome',
            'device_type' => 'desktop',
            'created_at' => now(),
        ]);

        Storage::disk('data')->put('chat/1.'.$game->id.'.json', json_encode([
            [
                'id' => 1,
                'user_id' => 1,
                'message' => 'hello',
                'timestamp' => now()->toDateTimeString(),
            ],
        ]));

        $admin = menuAdmin();

        Livewire::actingAs($admin)
            ->test(AdminMenu::class)
            ->assertSee('1 today')
            ->assertSee('1 visits today')
            ->assertSee('1 rooms')
            ->assertSee('1 messages')
            ->assertSee('1 games');
    });

    it('replaces individual admin links in the navigation with Admin Panel', function () {
        $admin = menuAdmin();

        $html = $this->actingAs($admin)
            ->get('/')
            ->assertOk()
            ->assertSee('Admin Panel')
            ->getContent();

        expect($html)
            ->toContain(route('admin.index', absolute: false))
            ->not->toContain('href="'.route('admin.games', absolute: false).'"')
            ->not->toContain('href="'.route('admin.visitors', absolute: false).'"')
            ->not->toContain('href="'.route('admin.chats', absolute: false).'"');
    });
});
