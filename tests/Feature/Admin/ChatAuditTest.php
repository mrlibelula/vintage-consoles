<?php

use App\Livewire\Admin\ChatAudit;
use App\Models\Console;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    Storage::fake('data');
});

function chatAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

function seedChatRooms(): array
{
    $nes = Console::factory()->nes()->create();
    $snes = Console::factory()->create([
        'id' => 2,
        'short_name' => 'snes',
        'long_name' => 'Super Nintendo',
    ]);

    $contra = Game::factory()->create([
        'id' => 10,
        'console_id' => $nes->id,
        'title' => 'Contra',
        'slug' => 'contra',
    ]);

    $mario = Game::factory()->create([
        'id' => 20,
        'console_id' => $snes->id,
        'title' => 'Super Mario World',
        'slug' => 'super-mario-world',
    ]);

    $player = User::factory()->create([
        'id' => 50,
        'name' => 'Chat Player',
        'email' => 'chatplayer@example.com',
    ]);

    $xivitent = User::factory()->create([
        'id' => 51,
        'name' => 'Xivitent',
        'email' => 'negativefourluvz@gmail.com',
    ]);

    $today = now()->format('Y-m-d H:i:s');
    $yesterday = now()->subDay()->format('Y-m-d H:i:s');

    Storage::disk('data')->put('chat/1.10.json', json_encode([
        [
            'id' => 1,
            'user_id' => $xivitent->id,
            'message' => 'Ready for stage 3?',
            'timestamp' => $yesterday,
            'ip' => '203.0.113.10',
            'location' => 'Caracas, Capital District, VE',
        ],
        [
            'id' => 2,
            'user_id' => $player->id,
            'message' => 'Boss fight time',
            'timestamp' => $today,
            'ip' => '198.51.100.20',
            'location' => 'Bogotá, Cundinamarca, CO',
        ],
    ]));

    Storage::disk('data')->put('chat/2.20.json', json_encode([
        [
            'id' => 1,
            'user_id' => null,
            'username' => 'Guest',
            'message' => 'Yoshi is the best',
            'timestamp' => $yesterday,
        ],
    ]));

    Storage::disk('data')->put('chat/1.999.json', '[]');

    return compact('nes', 'snes', 'contra', 'mario', 'player', 'xivitent');
}

describe('Access control', function () {
    it('redirects guests to login', function () {
        $this->get('/admin/chats')->assertRedirect('/login');
    });

    it('forbids non-admin users', function () {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin/chats')->assertStatus(403);
    });

    it('allows admin users', function () {
        $admin = chatAdmin();

        $this->actingAs($admin)->get('/admin/chats')
            ->assertOk()
            ->assertSeeLivewire('admin.chat-audit');
    });
});

describe('Chat activity listing', function () {
    it('lists rooms with messages and hides empty rooms by default', function () {
        seedChatRooms();
        $admin = chatAdmin();

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->assertSet('hideEmpty', true)
            ->assertSee('Contra')
            ->assertSee('Super Mario World')
            ->assertSee('Chat Player')
            ->assertSee('Boss fight time')
            ->assertSee('Xivitent')
            ->assertSee('Guest')
            ->assertSee('Yoshi is the best')
            ->assertDontSee('.json')
            ->assertViewHas('stats', function (array $stats) {
                return $stats['rooms_with_messages'] === 2
                    && $stats['total_messages'] === 3
                    && $stats['messages_today'] === 1
                    && ($stats['top_room']['game_slug'] ?? null) === 'contra';
            });
    });

    it('can show empty rooms when toggle is off', function () {
        seedChatRooms();
        $admin = chatAdmin();

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->set('hideEmpty', false)
            ->assertSee('Game #999')
            ->assertDontSee('1.999.json');
    });

    it('filters by console', function () {
        seedChatRooms();
        $admin = chatAdmin();

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->set('consoleFilter', '1')
            ->assertSee('Contra')
            ->assertDontSee('Super Mario World');
    });

    it('filters by search term across game and message text', function () {
        seedChatRooms();
        $admin = chatAdmin();

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->set('search', 'Yoshi')
            ->assertSee('Super Mario World')
            ->assertDontSee('Contra');
    });

    it('shows and filters by message ip and location', function () {
        seedChatRooms();
        $admin = chatAdmin();

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->call('setView', 'messages')
            ->assertSee('Bogotá, Cundinamarca, CO')
            ->assertSee('198.51.100.20')
            ->assertSee('Caracas, Capital District, VE')
            ->set('search', '203.0.113')
            ->assertSee('Ready for stage 3?')
            ->assertDontSee('Boss fight time')
            ->set('search', 'Bogotá')
            ->assertSee('Boss fight time')
            ->assertDontSee('Ready for stage 3?');
    });

    it('filters by latest author name', function () {
        seedChatRooms();
        $admin = chatAdmin();

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->set('search', 'Chat Player')
            ->assertSee('Contra')
            ->assertDontSee('Super Mario World');
    });

    it('finds rooms by non-latest participant name and email', function () {
        seedChatRooms();
        $admin = chatAdmin();

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->set('search', 'Xivitent')
            ->assertSee('Contra')
            ->assertDontSee('Super Mario World');

        Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->set('search', 'negativefourluvz@gmail.com')
            ->assertSee('Contra')
            ->assertDontSee('Super Mario World');
    });

    it('switches to all messages view and filters by user', function () {
        seedChatRooms();
        $admin = chatAdmin();

        $component = Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->call('setView', 'messages')
            ->assertSet('view', 'messages')
            ->assertSet('sortBy', 'timestamp')
            ->assertSee('Ready for stage 3?')
            ->assertSee('Boss fight time')
            ->assertSee('Yoshi is the best');

        $component->call('filterByUser', 'Xivitent')
            ->assertSet('search', 'Xivitent')
            ->assertSet('view', 'messages')
            ->assertSee('Ready for stage 3?')
            ->assertDontSee('Boss fight time')
            ->assertDontSee('Yoshi is the best');

        expect($component->viewData('flatMessages'))->toHaveCount(1)
            ->and($component->viewData('flatMessages')->first()['display_name'])->toBe('Xivitent');
    });

    it('opens a room and shows hydrated user messages', function () {
        seedChatRooms();
        $admin = chatAdmin();

        $component = Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->call('selectRoom', '1.10')
            ->assertSet('selectedKey', '1.10')
            ->assertSee('Chat Player')
            ->assertSee('chatplayer@example.com')
            ->assertSee('Xivitent')
            ->assertSee('negativefourluvz@gmail.com')
            ->assertSee('Ready for stage 3?')
            ->assertSee('Boss fight time')
            ->assertSee('1.10.json')
            ->assertSeeHtml('wire:poll.visible.5s="refreshActivity"');

        $selectedMessages = collect($component->viewData('selectedMessages'))
            ->pluck('message')
            ->all();

        expect($selectedMessages)->toBe(['Ready for stage 3?', 'Boss fight time']);
    });

    it('toggles sorting by column ascending and descending', function () {
        seedChatRooms();
        $admin = chatAdmin();

        $component = Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->assertSet('sortBy', 'last_activity')
            ->assertSet('sortDir', 'desc');

        $byActivityDesc = $component->viewData('rooms')->pluck('game_slug')->all();
        expect($byActivityDesc[0])->toBe('contra');

        $component->call('sortByColumn', 'game')
            ->assertSet('sortBy', 'game')
            ->assertSet('sortDir', 'asc');

        $byGameAsc = $component->viewData('rooms')->pluck('game_slug')->all();
        expect($byGameAsc)->toBe(['contra', 'super-mario-world']);

        $component->call('sortByColumn', 'game')
            ->assertSet('sortDir', 'desc');

        $byGameDesc = $component->viewData('rooms')->pluck('game_slug')->all();
        expect($byGameDesc)->toBe(['super-mario-world', 'contra']);

        $component->call('sortByColumn', 'msgs')
            ->assertSet('sortBy', 'msgs')
            ->assertSet('sortDir', 'desc');

        expect($component->viewData('rooms')->first()['game_slug'])->toBe('contra');
    });

    it('refreshes room data when a new message lands on disk', function () {
        seedChatRooms();
        $admin = chatAdmin();

        $component = Livewire::actingAs($admin)
            ->test(ChatAudit::class)
            ->assertSee('Boss fight time')
            ->assertDontSee('New drop-in message');

        Storage::disk('data')->put('chat/1.10.json', json_encode([
            [
                'id' => 1,
                'user_id' => 50,
                'message' => 'Ready for stage 3?',
                'timestamp' => now()->subDay()->format('Y-m-d H:i:s'),
            ],
            [
                'id' => 2,
                'user_id' => 50,
                'message' => 'Boss fight time',
                'timestamp' => now()->subHour()->format('Y-m-d H:i:s'),
            ],
            [
                'id' => 3,
                'user_id' => 50,
                'message' => 'New drop-in message',
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ],
        ]));

        $component->call('refreshActivity')
            ->assertSee('New drop-in message')
            ->assertViewHas('stats', fn (array $stats) => $stats['total_messages'] === 4);
    });
});
