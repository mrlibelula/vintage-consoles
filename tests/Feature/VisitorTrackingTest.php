<?php

use App\Models\Console;
use App\Models\Game;
use App\Models\User;
use App\Models\VisitorLog;
use App\Services\IpGeolocationService;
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

it('stores resolved geolocation on visitor logs', function () {
    $this->mock(IpGeolocationService::class, function ($mock) {
        $mock->shouldReceive('lookup')
            ->once()
            ->andReturn('Dallas, Texas, US');
    });

    $this->withHeaders(humanUa())
        ->get(route('about'))
        ->assertOk();

    $log = VisitorLog::query()->first();

    expect($log)->not->toBeNull()
        ->and($log->ip_address)->not->toBeEmpty()
        ->and($log->location)->toBe('Dallas, Texas, US');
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
    $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName('game.serve');

    expect($route->excludedMiddleware())->toContain('web');

    $response = $this->withHeaders(humanUa())
        ->get(route('game.serve', ['console' => 'nes', 'filename' => 'missing.nes']))
        ->assertNotFound();

    expect($response->headers->getCookies())->toBeEmpty()
        ->and(VisitorLog::query()->count())->toBe(0);
});

it('resolves /dashboard to the dashboard route instead of home with console dashboard', function () {
    Console::factory()->create(['id' => 1, 'short_name' => 'nes', 'long_name' => 'NES']);

    $this->withHeaders(humanUa())
        ->get('/dashboard')
        ->assertOk();

    $log = VisitorLog::query()->first();

    expect($log)->not->toBeNull()
        ->and($log->route_name)->toBe('dashboard')
        ->and($log->console_short_name)->toBeNull();
});

it('accepts valid console short names case-insensitively on home and dashboard routes', function () {
    Console::factory()->create(['id' => 1, 'short_name' => 'nes', 'long_name' => 'NES']);
    Console::factory()->create(['id' => 2, 'short_name' => 'snes', 'long_name' => 'SNES']);

    $this->withHeaders(humanUa())->get('/')->assertOk();
    $this->withHeaders(humanUa())->get('/NES')->assertOk();
    $this->withHeaders(humanUa())->get('/dashboard/snes')->assertOk();

    $logs = VisitorLog::query()->orderBy('id')->get();

    expect($logs)->toHaveCount(3)
        ->and($logs[0]->route_name)->toBe('home')
        ->and($logs[0]->console_short_name)->toBeNull()
        ->and($logs[1]->route_name)->toBe('home')
        ->and($logs[1]->console_short_name)->toBe('NES')
        ->and($logs[2]->route_name)->toBe('dashboard')
        ->and($logs[2]->console_short_name)->toBe('snes');
});

it('returns 404 and skips logging for unknown single-segment paths', function () {
    $this->withHeaders(humanUa())
        ->get('/wp-login.php')
        ->assertNotFound();

    expect(VisitorLog::query()->count())->toBe(0);
});
