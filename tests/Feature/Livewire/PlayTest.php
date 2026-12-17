<?php

use App\Livewire\Play;
use App\Models\Console;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

// ─────────────────────────────────────────────────────────────────────────────
// Seed helpers
// ─────────────────────────────────────────────────────────────────────────────

function playNesConsole(): Console
{
    return Console::factory()->create([
        'id'         => 1,
        'short_name' => 'nes',
        'long_name'  => 'Nintendo Entertainment System',
    ]);
}

function playNesGame(Console $console, array $attrs = []): Game
{
    return Game::factory()->create(array_merge([
        'console_id'        => $console->id,
        'title'             => 'Super Mario Bros.',
        'slug'              => 'super-mario-bros',
        'rom'               => 'mario.nes',
        'save_state_support'=> true,
    ], $attrs));
}

beforeEach(function () {
    Storage::fake('data');
});

// ─────────────────────────────────────────────────────────────────────────────
// Mounting
// ─────────────────────────────────────────────────────────────────────────────

describe('Play component mounting', function () {
    it('mounts successfully with a valid console and game', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])->assertStatus(200);
    });

    it('aborts with 404 for an unknown game slug', function () {
        playNesConsole();

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'non-existent-game',
        ])->assertStatus(404);
    });

    it('renders the play view', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])->assertViewIs('livewire.play');
    });

    it('sets accordion togglers to true by default', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
        ->assertSet('accordion_toggler.description', true)
        ->assertSet('accordion_toggler.screenshots', true)
        ->assertSet('accordion_toggler.videos', true)
        ->assertSet('accordion_toggler.artworks', true)
        ->assertSet('accordion_toggler.similar', true);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Chat Message Management
// ─────────────────────────────────────────────────────────────────────────────

describe('Chat message management', function () {
    it('generates the correct chat file path', function () {
        $console = playNesConsole();
        $game    = playNesGame($console);

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->instance()->chatFilePath())
            ->toBe("chat/{$console->id}.{$game->id}.json");
    });

    it('returns empty array when no chat file exists', function () {
        $console = playNesConsole();
        playNesGame($console);

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->instance()->getMessages())->toEqual([]);
    });

    it('returns messages when chat file exists', function () {
        $console  = playNesConsole();
        $game     = playNesGame($console);
        $messages = [
            ['id' => 1, 'message' => 'Hello!', 'timestamp' => '2024-01-01 10:00:00'],
        ];

        Storage::disk('data')->put("chat/{$console->id}.{$game->id}.json", json_encode($messages));

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        $result = $component->instance()->getMessages();

        expect($result)->toHaveCount(1)
            ->and($result[0]['message'])->toBe('Hello!');
    });

    it('returns 0 for last message ID when no messages exist', function () {
        $console = playNesConsole();
        playNesGame($console);

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->instance()->getLastInsertedMessageId())->toEqual(0);
    });

    it('returns the highest message ID from sorted messages', function () {
        $console  = playNesConsole();
        $game     = playNesGame($console);
        $messages = [
            ['id' => 1, 'message' => 'First',  'timestamp' => '2024-01-01'],
            ['id' => 3, 'message' => 'Third',  'timestamp' => '2024-01-01'],
            ['id' => 2, 'message' => 'Second', 'timestamp' => '2024-01-01'],
        ];

        Storage::disk('data')->put("chat/{$console->id}.{$game->id}.json", json_encode($messages));

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->instance()->getLastInsertedMessageId())->toBe(3);
    });

    it('generates next message ID as lastId + 1', function () {
        $console  = playNesConsole();
        $game     = playNesGame($console);
        $messages = [
            ['id' => 1, 'message' => 'First', 'timestamp' => '2024-01-01'],
            ['id' => 2, 'message' => 'Second', 'timestamp' => '2024-01-01'],
        ];

        Storage::disk('data')->put("chat/{$console->id}.{$game->id}.json", json_encode($messages));

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->instance()->generateNewMessageId())->toBe(3);
    });

    it('writes messages to the chat file', function () {
        $console  = playNesConsole();
        $game     = playNesGame($console);
        $messages = [['id' => 1, 'message' => 'Test', 'timestamp' => '2024-01-01 10:00:00']];

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        $component->instance()->updateMessagesFile($messages);

        $path = "chat/{$console->id}.{$game->id}.json";

        expect(Storage::disk('data')->exists($path))->toBeTrue()
            ->and(json_decode(Storage::disk('data')->get($path), true))->toBe($messages);
    });

    it('appends a new message when updatedInput fires', function () {
        $console = playNesConsole();
        playNesGame($console);
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Play::class, [
                'console_short_name' => 'nes',
                'game_title_slug'    => 'super-mario-bros',
            ])
            ->set('input', 'Hello world')
            ->assertSet('input', '');
    });

    it('notifies telegram when a regular user sends a chat message', function () {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        config([
            'telegram.bot_token' => 'test-token',
            'telegram.chat_id' => '123456',
            'telegram.notifications_enabled' => true,
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        $console = playNesConsole();
        playNesGame($console);
        $user = User::factory()->create(['name' => 'Chatty']);
        $user->assignRole('user');

        Livewire::actingAs($user)
            ->test(Play::class, [
                'console_short_name' => 'nes',
                'game_title_slug' => 'super-mario-bros',
            ])
            ->set('input', 'hello from chat');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sendMessage')
                && str_contains((string) $request['text'], 'hello from chat')
                && str_contains((string) $request['text'], 'Chatty');
        });
    });

    it('does not notify telegram when an admin sends a chat message', function () {
        Http::fake();

        config([
            'telegram.bot_token' => 'test-token',
            'telegram.chat_id' => '123456',
            'telegram.notifications_enabled' => true,
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $console = playNesConsole();
        playNesGame($console);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(Play::class, [
                'console_short_name' => 'nes',
                'game_title_slug' => 'super-mario-bros',
            ])
            ->set('input', 'admin quiet message');

        Http::assertNothingSent();
    });
});

describe('USB gamepad notice', function () {
    it('shows the USB gamepad tip on non-PC games', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug' => 'super-mario-bros',
        ])->assertSee('USB gamepad supported', false);
    });

    it('hides the USB gamepad tip on PC games', function () {
        $pcConsole = Console::factory()->create([
            'short_name' => 'pc',
            'long_name' => 'PC / MS-DOS',
        ]);
        Game::factory()->create([
            'console_id' => $pcConsole->id,
            'title' => 'Doom',
            'slug' => 'doom',
            'rom' => null,
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'pc',
            'game_title_slug' => 'doom',
        ])->assertDontSee('USB gamepad supported');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Accordion and Tab Management
// ─────────────────────────────────────────────────────────────────────────────

describe('Accordion management', function () {
    it('toggles an accordion section on and off', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
        ->assertSet('accordion_toggler.description', true)
        ->call('toggle', 'description')
        ->assertSet('accordion_toggler.description', false)
        ->call('toggle', 'description')
        ->assertSet('accordion_toggler.description', true);
    });

    it('handles case-insensitive accordion names', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
        ->call('toggle', 'DESCRIPTION')
        ->assertSet('accordion_toggler.description', false);
    });
});

describe('Tab management', function () {
    it('switches to extras tab and resets info tab', function () {
        $console = playNesConsole();
        playNesGame($console, [
            'walkthrough_videos' => [
                ['title' => 'Guide', 'youtube_id' => 'dQw4w9WgXcQ'],
            ],
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
        ->assertSet('tabs.info', true)
        ->assertSet('tabs.extras', false)
        ->call('changeTab', 'extras')
        ->assertSet('tabs.info', false)
        ->assertSet('tabs.extras', true);
    });

    it('opens extras accordions when switching to the extras tab', function () {
        $console = playNesConsole();
        playNesGame($console, [
            'walkthrough_videos' => [
                ['title' => 'Guide', 'youtube_id' => 'dQw4w9WgXcQ'],
            ],
            'igdb_response' => [
                'artworks' => [
                    ['image_id' => 'ar123'],
                ],
            ],
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->call('toggle', 'videos')
            ->call('toggle', 'artworks')
            ->call('toggle', 'similar')
            ->assertSet('accordion_toggler.videos', false)
            ->assertSet('accordion_toggler.artworks', false)
            ->assertSet('accordion_toggler.similar', false)
            ->call('changeTab', 'extras')
            ->assertSet('accordion_toggler.videos', true)
            ->assertSet('accordion_toggler.artworks', true)
            ->assertSet('accordion_toggler.similar', true);
    });

    it('can switch back to info tab', function () {
        $console = playNesConsole();
        playNesGame($console, [
            'walkthrough_videos' => [
                ['title' => 'Guide', 'youtube_id' => 'dQw4w9WgXcQ'],
            ],
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
        ->call('changeTab', 'extras')
        ->call('changeTab', 'info')
        ->assertSet('tabs.info', true)
        ->assertSet('tabs.extras', false);
    });

    it('keeps the extras shell mounted after leaving the extras tab', function () {
        $console = playNesConsole();
        playNesGame($console, [
            'walkthrough_videos' => [
                ['title' => 'Guide', 'youtube_id' => 'dQw4w9WgXcQ'],
            ],
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSet('extras_shell_mounted', false)
            ->assertDontSeeHtml('video-thumb-carousel')
            ->call('changeTab', 'extras')
            ->assertSet('extras_shell_mounted', true)
            ->assertSeeHtml('video-thumb-carousel')
            ->call('changeTab', 'info')
            ->assertSet('tabs.info', true)
            ->assertSet('tabs.extras', false)
            ->assertSet('extras_shell_mounted', true)
            ->assertSeeHtml('video-thumb-carousel')
            ->assertSeeHtml('play-extras-shell-');
    });

    it('opens info accordions when switching to the info tab', function () {
        $console = playNesConsole();
        playNesGame($console, [
            'walkthrough_videos' => [
                ['title' => 'Guide', 'youtube_id' => 'dQw4w9WgXcQ'],
            ],
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->call('toggle', 'screenshots')
            ->call('toggle', 'description')
            ->assertSet('accordion_toggler.screenshots', false)
            ->assertSet('accordion_toggler.description', false)
            ->call('changeTab', 'extras')
            ->call('changeTab', 'info')
            ->assertSet('accordion_toggler.screenshots', true)
            ->assertSet('accordion_toggler.description', true);
    });

    it('ignores the removed chat tab', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
        ->assertSet('tabs.info', true)
        ->call('changeTab', 'chat')
        ->assertSet('tabs.info', true)
        ->assertSet('tabs.extras', false);
    });

    it('defaults to info tab even when extras exist', function () {
        $console = playNesConsole();
        playNesGame($console, [
            'walkthrough_videos' => [
                ['title' => 'Guide', 'youtube_id' => 'dQw4w9WgXcQ'],
            ],
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSet('igdb.has_media', true)
            ->assertSet('igdb.has_extras', true)
            ->assertSet('tabs.info', true)
            ->assertSet('tabs.extras', false)
            ->assertSee('Info')
            ->assertSee('Extras')
            ->assertSee('live chat room');
    });

    it('shows artworks in the extras tab', function () {
        $console = playNesConsole();
        playNesGame($console, [
            'igdb_response' => [
                'artworks' => [
                    ['image_id' => 'ar123'],
                ],
            ],
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSet('igdb.has_media', true)
            ->assertDontSee('Artworks')
            ->call('changeTab', 'extras')
            ->assertSee('Artworks')
            ->assertSee('@keydown.arrow-left.window.capture', false)
            ->assertSee('claimKeyboard()', false)
            ->assertSee('id="game-iframe"', false);
    });

    it('renders similar games with play links in the extras tab', function () {
        $console = playNesConsole();
        $similar = Game::factory()->create([
            'console_id' => $console->id,
            'igdb_id' => 4242,
            'title' => 'Local Twin',
            'slug' => 'local-twin',
            'rom' => 'twin.nes',
        ]);
        playNesGame($console, [
            'igdb_response' => [
                'similar_games' => [
                    ['id' => 4242, 'name' => 'Ignored', 'slug' => 'ignored'],
                ],
            ],
        ]);

        $similarUrl = route('play', [$console->short_name, $similar->slug], false);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug' => 'super-mario-bros',
        ])
            ->assertSet('igdb.has_media', true)
            ->assertSet('igdb.similar_games.0.url', route('play', [$console->short_name, $similar->slug]))
            ->assertDontSee('Similar')
            ->call('changeTab', 'extras')
            ->assertSee('Similar')
            ->assertSee('Local Twin')
            ->assertSeeHtml('similar-games-carousel')
            ->assertSeeHtml('href="'.e(url($similarUrl)).'"');
    });

    it('shows the extras tab when only a cheat sheet exists (no media)', function () {
        $console = playNesConsole();
        $game = playNesGame($console);

        app(\App\Services\CheatSheetService::class)->put($game, "# Super Mario Bros.\n\n## Cheat Codes\n- Reset + A + B — warp zone");

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSet('igdb.has_media', false)
            ->assertSet('igdb.has_extras', true)
            ->assertSet('hasCheats', true)
            ->assertSee('Extras')
            ->call('changeTab', 'extras')
            ->assertSee('Cheats')
            ->assertSee('warp zone');
    });

    it('does not show extras tab or cheats accordion without a cheat file or media', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSet('igdb.has_extras', false)
            ->assertSet('hasCheats', false)
            ->assertDontSee('Extras')
            ->assertDontSee('Cheats');
    });

    it('renders session bar and hotkeys under the emulator', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSee('Hotkeys')
            ->assertSee('Chat')
            ->assertSee('Multiplayer')
            ->assertSeeHtml('href="#play-chat"')
            ->assertSeeHtml('href="#play-multiplayer"')
            ->assertSeeHtml('id="play-chat"')
            ->assertSeeHtml('id="play-multiplayer"')
            ->assertSee('nes');
    });

    it('renders arcade coin/start controls only for arcade consoles', function () {
        $arcade = Console::factory()->create([
            'short_name' => 'arcade',
            'long_name' => 'Arcade',
        ]);
        Game::factory()->create([
            'console_id' => $arcade->id,
            'title' => 'Galaga',
            'slug' => 'galaga',
            'rom' => 'galaga.zip',
        ]);

        Livewire::test(Play::class, [
            'console_short_name' => 'arcade',
            'game_title_slug' => 'galaga',
        ])
            ->assertSee('Coin')
            ->assertSee('Start')
            ->assertSee('Hotkeys')
            ->assertDontSee('Insert Coin');

        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug' => 'super-mario-bros',
        ])
            ->assertDontSeeHtml(">Coin</button>")
            ->assertDontSee('Insert Coin');
    });

    it('renders live chat below the emulator for guests when messages omit user_id', function () {
        $console  = playNesConsole();
        $game     = playNesGame($console);
        $messages = [
            ['id' => 1, 'message' => 'Hello from legacy chat!', 'timestamp' => '2024-01-01 10:00:00'],
        ];

        Storage::disk('data')->put("chat/{$console->id}.{$game->id}.json", json_encode($messages));

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSee('Hello from legacy chat!')
            ->assertSee('Guest')
            ->assertSee('live chat room')
            ->assertSee('Live chat')
            ->assertSee('Sign in to leave a message...')
            ->assertDontSee('New message here...')
            ->assertSeeHtml('cursor-not-allowed')
            ->assertSeeHtml('disabled');
    });
});

describe('Live chat input', function () {
    it('clears input after sending a message', function () {
        $user    = User::factory()->create();
        $console = playNesConsole();
        playNesGame($console);

        $this->actingAs($user);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->set('input', 'Hello from me')
            ->assertSet('input', '');
    });

    it('shows an enabled message input for authenticated users', function () {
        $user    = User::factory()->create();
        $console = playNesConsole();
        playNesGame($console);

        $this->actingAs($user);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSee('New message here...')
            ->assertSeeHtml('aria-label="Send message"')
            ->assertDontSee('Sign in to leave a message...');
    });

    it('sends a message via sendMessage action', function () {
        $user    = User::factory()->create();
        $console = playNesConsole();
        $game    = playNesGame($console);
        $path    = "chat/{$console->id}.{$game->id}.json";

        $this->actingAs($user);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->set('input', 'Sent from button')
            ->call('sendMessage')
            ->assertSet('input', '');

        $messages = json_decode(Storage::disk('data')->get($path), true);

        expect(collect($messages)->pluck('message')->all())->toContain('Sent from button');
    });

    it('persists ip and location on chat messages', function () {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $this->mock(\App\Services\IpGeolocationService::class, function ($mock) {
            $mock->shouldReceive('lookup')
                ->once()
                ->andReturn('Seattle, Washington, US');
        });

        $user = User::factory()->create();
        $console = playNesConsole();
        $game = playNesGame($console);
        $path = "chat/{$console->id}.{$game->id}.json";

        $this->actingAs($user);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug' => 'super-mario-bros',
        ])
            ->set('input', 'Hello from Seattle')
            ->call('sendMessage')
            ->assertSet('input', '');

        $stored = collect(json_decode(Storage::disk('data')->get($path), true));
        $saved = $stored->firstWhere('message', 'Hello from Seattle');

        expect($saved)->not->toBeNull()
            ->and($saved['ip'] ?? null)->not->toBeEmpty()
            ->and($saved['location'] ?? null)->toBe('Seattle, Washington, US');
    });

    it('does not persist messages from guests', function () {
        $console = playNesConsole();
        $game    = playNesGame($console);
        $path    = "chat/{$console->id}.{$game->id}.json";

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->set('input', 'Guest should not post')
            ->assertSet('input', '');

        $messages = Storage::disk('data')->exists($path)
            ? (json_decode(Storage::disk('data')->get($path), true) ?? [])
            : [];

        expect(collect($messages)->pluck('message')->all())->not->toContain('Guest should not post');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Multiplayer lobby (UI stub)
// ─────────────────────────────────────────────────────────────────────────────

describe('Multiplayer lobby', function () {
    it('renders a disabled lobby below chat for guests', function () {
        $console = playNesConsole();
        playNesGame($console);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSee('Multiplayer')
            ->assertSee('Join lobby')
            ->assertSee('Open rooms')
            ->assertSee('No open rooms')
            ->assertSee('Host table')
            ->assertSee('Create room')
            ->assertSee('P1')
            ->assertSee('P4')
            ->assertSeeHtml('aria-label="Join lobby"')
            ->assertSeeHtml('aria-label="Host table"')
            ->assertSeeHtml('aria-label="Create room"')
            ->assertSeeHtml('disabled');
    });

    it('keeps lobby actions disabled for authenticated users', function () {
        $user    = User::factory()->create();
        $console = playNesConsole();
        playNesGame($console);

        $this->actingAs($user);

        Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ])
            ->assertSee('Multiplayer')
            ->assertSee('Join lobby')
            ->assertSee('Create room')
            ->assertSeeHtml('aria-label="Join lobby"')
            ->assertSeeHtml('aria-label="Host table"')
            ->assertSeeHtml('aria-label="Create room"')
            ->assertSeeHtml('cursor-not-allowed');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Game URL Loading
// ─────────────────────────────────────────────────────────────────────────────

describe('Game URL loading', function () {
    it('sets game_url for a non-PC console', function () {
        $console = playNesConsole();
        playNesGame($console);

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->get('game_url'))->toContain('games/serve/nes/mario.nes');
    });

    it('leaves game_url empty for a PC (ms-dos) game', function () {
        $pcConsole = Console::factory()->create([
            'short_name' => 'pc',
            'long_name'  => 'PC / MS-DOS',
        ]);
        Game::factory()->create([
            'console_id' => $pcConsole->id,
            'title'      => 'Doom',
            'slug'       => 'doom',
            'rom'        => null,
        ]);

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'pc',
            'game_title_slug'    => 'doom',
        ]);

        expect($component->get('game_url'))->toBe('');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Save Slot Counting
// ─────────────────────────────────────────────────────────────────────────────

describe('Save slot counting', function () {
    it('shows 0 save slots used when not authenticated', function () {
        $console = playNesConsole();
        playNesGame($console);

        $component = Livewire::test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->get('save_slots_used'))->toBe(0);
        expect($component->get('save_slots_occupied'))->toBe([]);
    });

    it('shows 0 save slots used for games without save state support', function () {
        $console = playNesConsole();
        playNesGame($console, ['save_state_support' => false]);
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(Play::class, [
            'console_short_name' => 'nes',
            'game_title_slug'    => 'super-mario-bros',
        ]);

        expect($component->get('save_slots_used'))->toBe(0);
        expect($component->get('save_slots_occupied'))->toBe([]);
    });
});
