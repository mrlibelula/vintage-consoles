<?php

use App\Models\Console;
use App\Models\Game;
use App\Models\GamePlaySession;
use App\Models\User;
use App\Services\IpGeolocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

    $this->mock(IpGeolocationService::class, function ($mock) {
        $mock->shouldReceive('lookup')->andReturn('Caracas, VE');
    });
});

function telemetryGame(): Game
{
    $console = Console::factory()->nes()->create();

    return Game::factory()->create([
        'console_id' => $console->id,
        'title' => 'Contra',
        'slug' => 'contra',
    ]);
}

function validPayload(Game $game, array $overrides = []): array
{
    return array_merge([
        'play_token' => (string) Str::uuid(),
        'game_id' => $game->id,
        'emulator' => 'emulatorjs',
        'active_seconds' => 20,
        'input_events' => 4,
        'input_sources' => ['keyboard'],
        'guest_token' => 'guesttokentest123',
        'started_at' => now()->subSeconds(25)->toIso8601String(),
    ], $overrides);
}

describe('Play telemetry store', function () {
    it('rejects bots', function () {
        $game = telemetryGame();

        $this->withHeader('User-Agent', 'Googlebot/2.1')
            ->postJson(route('play-telemetry.sessions.store'), validPayload($game))
            ->assertNoContent();

        expect(GamePlaySession::query()->count())->toBe(0);
    });

    it('rejects sessions below the qualification threshold', function () {
        $game = telemetryGame();

        $this->postJson(route('play-telemetry.sessions.store'), validPayload($game, [
            'active_seconds' => 10,
            'input_events' => 2,
        ]))->assertStatus(422);

        expect(GamePlaySession::query()->count())->toBe(0);
    });

    it('records a qualified guest play session', function () {
        $game = telemetryGame();
        $payload = validPayload($game);

        $this->postJson(route('play-telemetry.sessions.store'), $payload)
            ->assertCreated()
            ->assertJson([
                'ok' => true,
                'play_token' => $payload['play_token'],
                'merged' => false,
            ]);

        $session = GamePlaySession::query()->first();

        expect($session)->not->toBeNull()
            ->and($session->user_id)->toBeNull()
            ->and($session->guest_token)->toBe('guesttokentest123')
            ->and($session->game_id)->toBe($game->id)
            ->and($session->console_short_name)->toBe('nes')
            ->and($session->game_title)->toBe('Contra')
            ->and($session->active_seconds)->toBe(20)
            ->and($session->input_events)->toBe(4)
            ->and($session->input_sources)->toBe('keyboard')
            ->and($session->location)->toBe('Caracas, VE')
            ->and($session->qualified_at)->not->toBeNull();
    });

    it('records a qualified registered play session', function () {
        $game = telemetryGame();
        $user = User::factory()->create();
        $user->assignRole('user');

        $payload = validPayload($game, ['guest_token' => null]);

        $this->actingAs($user)
            ->postJson(route('play-telemetry.sessions.store'), $payload)
            ->assertCreated();

        $session = GamePlaySession::query()->first();

        expect($session->user_id)->toBe($user->id)
            ->and($session->guest_token)->toBeNull()
            ->and($session->is_admin)->toBeFalse();
    });

    it('is idempotent for the same play_token', function () {
        $game = telemetryGame();
        $payload = validPayload($game);

        $this->postJson(route('play-telemetry.sessions.store'), $payload)->assertCreated();
        $this->postJson(route('play-telemetry.sessions.store'), array_merge($payload, [
            'active_seconds' => 40,
            'input_events' => 12,
            'input_sources' => ['keyboard', 'gamepad'],
        ]))->assertOk()->assertJson(['merged' => false]);

        expect(GamePlaySession::query()->count())->toBe(1)
            ->and(GamePlaySession::query()->first()->active_seconds)->toBe(40)
            ->and(GamePlaySession::query()->first()->input_events)->toBe(12)
            ->and(GamePlaySession::query()->first()->input_sources)->toBe('keyboard,gamepad');
    });

    it('merges reloads within the five minute window for the same actor and game', function () {
        $game = telemetryGame();
        $first = validPayload($game, ['guest_token' => 'sameguesttoken999']);

        $this->postJson(route('play-telemetry.sessions.store'), $first)->assertCreated();

        $secondToken = (string) Str::uuid();
        $response = $this->postJson(route('play-telemetry.sessions.store'), validPayload($game, [
            'play_token' => $secondToken,
            'guest_token' => 'sameguesttoken999',
            'active_seconds' => 35,
            'input_events' => 8,
        ]));

        $response->assertOk()->assertJson([
            'ok' => true,
            'play_token' => $first['play_token'],
            'merged' => true,
        ]);

        expect(GamePlaySession::query()->count())->toBe(1)
            ->and(GamePlaySession::query()->first()->active_seconds)->toBe(35);
    });
});

describe('Play telemetry heartbeat', function () {
    it('updates active seconds monotonically and marks ended', function () {
        $game = telemetryGame();
        $payload = validPayload($game);

        $this->postJson(route('play-telemetry.sessions.store'), $payload)->assertCreated();

        $this->postJson(route('play-telemetry.sessions.heartbeat', ['playToken' => $payload['play_token']]), [
            'active_seconds' => 55,
            'input_events' => 20,
            'input_sources' => ['keyboard', 'pointer'],
            'guest_token' => 'guesttokentest123',
            'ended' => true,
        ])->assertOk();

        $session = GamePlaySession::query()->first();

        expect($session->active_seconds)->toBe(55)
            ->and($session->input_events)->toBe(20)
            ->and($session->input_sources)->toBe('keyboard,pointer')
            ->and($session->ended_at)->not->toBeNull();
    });

    it('does not decrease active seconds on heartbeat', function () {
        $game = telemetryGame();
        $payload = validPayload($game, ['active_seconds' => 50]);

        $this->postJson(route('play-telemetry.sessions.store'), $payload)->assertCreated();

        $this->postJson(route('play-telemetry.sessions.heartbeat', ['playToken' => $payload['play_token']]), [
            'active_seconds' => 30,
            'input_events' => 2,
            'guest_token' => 'guesttokentest123',
        ])->assertOk();

        expect(GamePlaySession::query()->first()->active_seconds)->toBe(50);
    });

    it('forbids heartbeat from a different guest token', function () {
        $game = telemetryGame();
        $payload = validPayload($game, ['guest_token' => 'ownerguesttoken01']);

        $this->postJson(route('play-telemetry.sessions.store'), $payload)->assertCreated();

        // New session so ownership cannot fall back to matching Laravel session id.
        $this->withSession(['_token' => 'different-session'])
            ->postJson(route('play-telemetry.sessions.heartbeat', ['playToken' => $payload['play_token']]), [
                'active_seconds' => 40,
                'input_events' => 5,
                'guest_token' => 'otherguesttoken02',
            ])->assertForbidden();
    });
});
