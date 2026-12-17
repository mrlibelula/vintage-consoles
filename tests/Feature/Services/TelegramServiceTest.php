<?php

use App\Models\Console;
use App\Models\Game;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

    config([
        'telegram.bot_token' => 'test-token',
        'telegram.chat_id' => '123456',
        'telegram.notifications_enabled' => true,
        'telegram.timeout' => 2,
    ]);
});

function telegramConsoleAndGame(): array
{
    $console = Console::factory()->create([
        'short_name' => 'nes',
        'long_name' => 'Nintendo Entertainment System',
    ]);
    $game = Game::factory()->create([
        'console_id' => $console->id,
        'title' => 'Super Mario Bros. 3',
        'slug' => 'super-mario-bros-3',
    ]);

    return [$console, $game];
}

it('reports configured when token, chat id, and notifications are set', function () {
    expect(app(TelegramService::class)->isConfigured())->toBeTrue();
});

it('is not configured when notifications are disabled', function () {
    config(['telegram.notifications_enabled' => false]);

    expect(app(TelegramService::class)->isConfigured())->toBeFalse();
});

it('is not configured without a bot token', function () {
    config(['telegram.bot_token' => '']);

    expect(app(TelegramService::class)->isConfigured())->toBeFalse();
});

it('sends an HTML message to Telegram', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $ok = app(TelegramService::class)->sendMessage('<b>Hello</b>');

    expect($ok)->toBeTrue();

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'api.telegram.org/bottest-token/sendMessage')
            && $request['chat_id'] === '123456'
            && $request['parse_mode'] === 'HTML'
            && $request['text'] === '<b>Hello</b>';
    });
});

it('returns false and does not throw when Telegram HTTP fails', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => false], 500),
    ]);

    expect(app(TelegramService::class)->sendMessage('fail'))->toBeFalse();
});

it('notifies chat messages for regular users with escaped content', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    [$console, $game] = telegramConsoleAndGame();
    $user = User::factory()->create([
        'name' => 'Xivitent',
        'email' => 'xivi@example.com',
    ]);
    $user->assignRole('user');

    $ok = app(TelegramService::class)->notifyChatMessage(
        $user,
        $console,
        $game,
        'hello <script>alert(1)</script>'
    );

    expect($ok)->toBeTrue();

    Http::assertSent(function ($request) {
        $text = (string) $request['text'];

        return str_contains($text, 'Vintage Consoles - Live chat')
            && str_contains($text, 'Super Mario Bros. 3')
            && str_contains($text, 'Xivitent')
            && str_contains($text, 'xivi@example.com')
            && str_contains($text, 'hello &lt;script&gt;alert(1)&lt;/script&gt;')
            && str_contains($text, 'super-mario-bros-3')
            && ! str_contains($text, 'Location:');
    });
});

it('includes location in telegram chat alerts when provided', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    [$console, $game] = telegramConsoleAndGame();
    $user = User::factory()->create([
        'name' => 'Traveler',
        'email' => 'travel@example.com',
    ]);
    $user->assignRole('user');

    $ok = app(TelegramService::class)->notifyChatMessage(
        $user,
        $console,
        $game,
        'hello from abroad',
        'Lisbon, Lisbon, PT'
    );

    expect($ok)->toBeTrue();

    Http::assertSent(function ($request) {
        $text = (string) $request['text'];

        return str_contains($text, 'Location: Lisbon, Lisbon, PT')
            && str_contains($text, 'hello from abroad');
    });
});

it('skips telegram for admin chat messages', function () {
    Http::fake();

    [$console, $game] = telegramConsoleAndGame();
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $ok = app(TelegramService::class)->notifyChatMessage(
        $admin,
        $console,
        $game,
        'admin says hi'
    );

    expect($ok)->toBeFalse();
    Http::assertNothingSent();
});

it('skips empty chat messages', function () {
    Http::fake();

    [$console, $game] = telegramConsoleAndGame();
    $user = User::factory()->create();
    $user->assignRole('user');

    expect(app(TelegramService::class)->notifyChatMessage($user, $console, $game, '   '))->toBeFalse();
    Http::assertNothingSent();
});
