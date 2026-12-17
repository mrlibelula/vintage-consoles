<?php

use App\Models\Console;
use App\Models\Game;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
});

function humanUa(): array
{
    return [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
    ];
}

it('logs a human GET navigation', function () {
    $this->withHeaders(humanUa())
        ->get(route('about'))
        ->assertOk();

    $log = VisitorLog::query()->first();

    expect(VisitorLog::query()->count())->toBe(1)
        ->and($log->path)->toBe('/creator/about')
        ->and($log->route_name)->toBe('about')
        ->and($log->browser)->toBe('Chrome')
        ->and($log->device_type)->toBe('desktop')
        ->and($log->is_admin)->toBeFalse()
        ->and($log->user_id)->toBeNull();
});

it('logs authenticated users and tags admins', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->withHeaders(humanUa())
        ->get(route('about'))
        ->assertOk();

    $log = VisitorLog::query()->first();

    expect($log->user_id)->toBe($admin->id)
        ->and($log->is_admin)->toBeTrue();
});

it('logs Livewire navigate page transitions', function () {
    $this->withHeaders(array_merge(humanUa(), [
        'X-Livewire-Navigate' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
    ]))
        ->get(route('about'))
        ->assertOk();

    expect(VisitorLog::query()->count())->toBe(1);
});

it('records console and game slug on play pages', function () {
    $console = Console::factory()->create([
        'short_name' => 'nes',
        'long_name' => 'Nintendo Entertainment System',
    ]);
    Game::factory()->create([
        'console_id' => $console->id,
        'title' => 'Contra',
        'slug' => 'contra',
        'rom' => 'contra.nes',
    ]);

    $this->withHeaders(humanUa())
        ->get(route('play', ['console_short_name' => 'nes', 'game_title_slug' => 'contra']))
        ->assertOk();

    $log = VisitorLog::query()->where('route_name', 'play')->first();

    expect($log)->not->toBeNull()
        ->and($log->console_short_name)->toBe('nes')
        ->and($log->game_slug)->toBe('contra');
});

it('ignores bot user agents', function () {
    $this->withHeaders([
        'User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    ])->get(route('about'))->assertOk();

    expect(VisitorLog::query()->count())->toBe(0);
});

it('ignores empty user agents', function () {
    $this->withHeaders(['User-Agent' => ''])
        ->get(route('about'))
        ->assertOk();

    expect(VisitorLog::query()->count())->toBe(0);
});

it('ignores prefetch requests', function () {
    $this->withHeaders(array_merge(humanUa(), [
        'Sec-Purpose' => 'prefetch',
    ]))->get(route('about'))->assertOk();

    expect(VisitorLog::query()->count())->toBe(0);
});

it('ignores Livewire update requests', function () {
    $this->withHeaders(array_merge(humanUa(), [
        'X-Livewire' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
    ]))->get(route('about'))->assertOk();

    expect(VisitorLog::query()->count())->toBe(0);
});

it('ignores ROM serve routes', function () {
    $this->withHeaders(humanUa())
        ->get(route('game.serve', ['console' => 'nes', 'filename' => 'missing.nes']))
        ->assertNotFound();

    expect(VisitorLog::query()->count())->toBe(0);
});
