<?php

namespace App\Livewire\Admin;

use App\Models\Console;
use App\Models\Game;
use App\Models\User;
use App\Service\Tool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class ChatAudit extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'console')]
    public string $consoleFilter = 'all';

    #[Url]
    public bool $hideEmpty = true;

    #[Url(as: 'room')]
    public ?string $selectedKey = null;

    #[Url]
    public string $view = 'rooms';

    #[Url(as: 'sort')]
    public string $sortBy = 'last_activity';

    #[Url(as: 'dir')]
    public string $sortDir = 'desc';

    public function selectRoom(string $key): void
    {
        $this->selectedKey = $key;
        $this->loaderOff();
    }

    public function clearSelection(): void
    {
        $this->selectedKey = null;
        $this->loaderOff();
    }

    public function setView(string $view): void
    {
        if (! in_array($view, ['rooms', 'messages'], true)) {
            $this->loaderOff();

            return;
        }

        if ($this->view === $view) {
            $this->loaderOff();

            return;
        }

        $this->view = $view;

        if ($view === 'messages') {
            $this->sortBy = 'timestamp';
            $this->sortDir = 'desc';
        } else {
            $this->sortBy = 'last_activity';
            $this->sortDir = 'desc';
        }

        $this->loaderOff();
    }

    public function filterByUser(string $query): void
    {
        $this->search = trim($query);
        $this->setView('messages');
    }

    public function sortByColumn(string $column): void
    {
        $allowed = $this->view === 'messages'
            ? ['game', 'author', 'timestamp']
            : ['game', 'msgs', 'last_activity', 'latest'];

        if (! in_array($column, $allowed, true)) {
            $this->loaderOff();

            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
            $this->loaderOff();

            return;
        }

        $this->sortBy = $column;
        $this->sortDir = in_array($column, ['game', 'latest', 'author'], true) ? 'asc' : 'desc';
        $this->loaderOff();
    }

    public function updatedSearch(): void
    {
        $this->loaderOff();
    }

    public function updatedConsoleFilter(): void
    {
        $this->loaderOff();
    }

    public function updatedHideEmpty(): void
    {
        $this->loaderOff();
    }

    public function refreshActivity(): void
    {
        // Poll-only refresh — do not flash the top loader.
    }

    private function loaderOff(): void
    {
        Tool::loadersOff($this, ['loader-top-off']);
    }

    public function render()
    {
        $rooms = $this->scanRooms();
        $consoleFiltered = $this->applyConsoleAndEmptyFilters($rooms);

        $filteredRooms = $this->view === 'rooms'
            ? $this->sortRooms($this->filterRoomsBySearch($consoleFiltered))
            : $this->sortRooms($consoleFiltered->when($this->hideEmpty, fn (Collection $c) => $c->where('message_count', '>', 0))->values());

        $flatMessages = $this->view === 'messages'
            ? $this->sortFlatMessages($this->buildFlatMessages($consoleFiltered))
            : collect();

        $statsSource = $this->view === 'messages'
            ? $consoleFiltered->when($this->hideEmpty, fn (Collection $c) => $c->where('message_count', '>', 0))->values()
            : $filteredRooms;

        $stats = $this->buildStats($statsSource);

        $selected = $this->selectedKey
            ? $rooms->firstWhere('key', $this->selectedKey)
            : null;

        $selectedMessages = $selected
            ? $selected['messages']
            : [];

        return view('livewire.admin.chat-audit', [
            'rooms' => $filteredRooms->values(),
            'flatMessages' => $flatMessages->values(),
            'stats' => $stats,
            'selected' => $selected,
            'selectedMessages' => $selectedMessages,
            'consoles' => Console::query()->orderBy('id')->get(['id', 'short_name', 'long_name']),
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function scanRooms(): Collection
    {
        $disk = Storage::disk('data');
        $files = collect($disk->files('chat'))
            ->filter(fn (string $path) => str_ends_with(strtolower($path), '.json'))
            ->values();

        $parsedKeys = $files->map(function (string $path) {
            $base = pathinfo($path, PATHINFO_FILENAME);
            if (! preg_match('/^(\d+)\.(\d+)$/', $base, $matches)) {
                return null;
            }

            return [
                'path' => $path,
                'key' => $base,
                'console_id' => (int) $matches[1],
                'game_id' => (int) $matches[2],
            ];
        })->filter()->values();

        $consoleIds = $parsedKeys->pluck('console_id')->unique()->all();
        $gameIds = $parsedKeys->pluck('game_id')->unique()->all();

        $consoles = Console::query()
            ->whereIn('id', $consoleIds)
            ->get(['id', 'short_name', 'long_name'])
            ->keyBy('id');

        $games = Game::query()
            ->whereIn('id', $gameIds)
            ->get(['id', 'console_id', 'title', 'slug'])
            ->keyBy(fn (Game $game) => $game->console_id.'.'.$game->id);

        $rooms = $parsedKeys->map(function (array $meta) use ($disk, $consoles, $games) {
            $raw = $disk->get($meta['path']);
            $decoded = json_decode($raw ?: '[]', true);
            $messages = is_array($decoded) ? array_values($decoded) : [];

            $messages = array_values(array_filter(
                $messages,
                fn ($message) => is_array($message) && trim((string) ($message['message'] ?? '')) !== ''
            ));

            usort($messages, function (array $a, array $b) {
                return strcmp((string) ($a['timestamp'] ?? ''), (string) ($b['timestamp'] ?? ''));
            });

            $last = $messages === [] ? null : $messages[array_key_last($messages)];
            $game = $games->get($meta['key']);
            $console = $consoles->get($meta['console_id']);

            $modifiedAt = null;
            try {
                $modifiedAt = $disk->lastModified($meta['path']);
            } catch (\Throwable) {
                $modifiedAt = null;
            }

            $lastUserId = isset($last['user_id']) && $last['user_id'] !== null
                ? (int) $last['user_id']
                : null;

            return [
                'key' => $meta['key'],
                'path' => $meta['path'],
                'console_id' => $meta['console_id'],
                'game_id' => $meta['game_id'],
                'console_short_name' => $console?->short_name,
                'console_long_name' => $console?->long_name,
                'game_title' => $game?->title,
                'game_slug' => $game?->slug,
                'message_count' => count($messages),
                'last_message_at' => isset($last['timestamp']) ? (string) $last['timestamp'] : null,
                'last_preview' => isset($last['message']) ? (string) $last['message'] : null,
                'last_user_id' => $lastUserId,
                'last_username' => isset($last['username']) ? (string) $last['username'] : null,
                'last_author' => null,
                'participants' => [],
                'messages' => $messages,
                'modified_at' => $modifiedAt,
            ];
        });

        $userIds = $rooms
            ->flatMap(fn (array $room) => collect($room['messages'])->pluck('user_id'))
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $users = User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        return $rooms->map(function (array $room) use ($users) {
            $room['messages'] = array_map(function (array $message) use ($users) {
                $userId = isset($message['user_id']) && $message['user_id'] !== null
                    ? (int) $message['user_id']
                    : null;
                $user = $userId !== null ? $users->get($userId) : null;

                $ip = isset($message['ip']) ? trim((string) $message['ip']) : '';
                $location = isset($message['location']) ? trim((string) $message['location']) : '';

                return array_merge($message, [
                    'user_id' => $userId,
                    'display_name' => $user?->name
                        ?? (isset($message['username']) ? (string) $message['username'] : null)
                        ?? ($userId === null ? 'Guest' : 'User #'.$userId),
                    'display_email' => $user?->email,
                    'ip' => $ip !== '' ? $ip : null,
                    'location' => $location !== '' ? $location : null,
                ]);
            }, $room['messages']);

            $participants = collect($room['messages'])
                ->map(fn (array $message) => (string) ($message['display_name'] ?? 'Guest'))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $room['participants'] = $participants;

            $latestMessage = $room['messages'] === []
                ? null
                : $room['messages'][array_key_last($room['messages'])];

            if ($room['last_preview'] === null) {
                $room['last_author'] = null;
            } elseif (! empty($latestMessage['display_name'])) {
                $room['last_author'] = (string) $latestMessage['display_name'];
            } elseif ($room['last_user_id'] !== null) {
                $room['last_author'] = $users->get($room['last_user_id'])?->name
                    ?? ('User #'.$room['last_user_id']);
            } else {
                $room['last_author'] = $room['last_username'] ?: 'Guest';
            }

            unset($room['last_username']);

            return $room;
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rooms
     * @return Collection<int, array<string, mixed>>
     */
    private function applyConsoleAndEmptyFilters(Collection $rooms): Collection
    {
        return $rooms
            ->when($this->consoleFilter !== 'all', function (Collection $collection) {
                $consoleId = (int) $this->consoleFilter;

                return $collection->where('console_id', $consoleId);
            })
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rooms
     * @return Collection<int, array<string, mixed>>
     */
    private function filterRoomsBySearch(Collection $rooms): Collection
    {
        return $rooms
            ->when($this->hideEmpty, fn (Collection $collection) => $collection->where('message_count', '>', 0))
            ->when(trim($this->search) !== '', function (Collection $collection) {
                $needle = mb_strtolower(trim($this->search));

                return $collection->filter(function (array $room) use ($needle) {
                    $haystacks = [
                        (string) ($room['game_title'] ?? ''),
                        (string) ($room['game_slug'] ?? ''),
                        (string) ($room['console_short_name'] ?? ''),
                        (string) ($room['last_preview'] ?? ''),
                        (string) ($room['last_author'] ?? ''),
                        (string) $room['key'],
                        implode(' ', $room['participants'] ?? []),
                    ];

                    foreach ($haystacks as $haystack) {
                        if (str_contains(mb_strtolower($haystack), $needle)) {
                            return true;
                        }
                    }

                    foreach ($room['messages'] as $message) {
                        $body = (string) ($message['message'] ?? '');
                        $displayName = (string) ($message['display_name'] ?? '');
                        $displayEmail = (string) ($message['display_email'] ?? '');
                        $username = (string) ($message['username'] ?? '');
                        $ip = (string) ($message['ip'] ?? '');
                        $location = (string) ($message['location'] ?? '');

                        if (str_contains(mb_strtolower($body), $needle)
                            || str_contains(mb_strtolower($displayName), $needle)
                            || str_contains(mb_strtolower($displayEmail), $needle)
                            || str_contains(mb_strtolower($username), $needle)
                            || str_contains(mb_strtolower($ip), $needle)
                            || str_contains(mb_strtolower($location), $needle)) {
                            return true;
                        }
                    }

                    return false;
                });
            })
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rooms
     * @return Collection<int, array<string, mixed>>
     */
    private function buildFlatMessages(Collection $rooms): Collection
    {
        $needle = mb_strtolower(trim($this->search));

        return $rooms
            ->when($this->hideEmpty, fn (Collection $collection) => $collection->where('message_count', '>', 0))
            ->flatMap(function (array $room) {
                return collect($room['messages'])->map(function (array $message, int $index) use ($room) {
                    return [
                        'id' => ($message['id'] ?? $index).'-'.$room['key'],
                        'room_key' => $room['key'],
                        'console_id' => $room['console_id'],
                        'game_id' => $room['game_id'],
                        'console_short_name' => $room['console_short_name'],
                        'game_title' => $room['game_title'],
                        'game_slug' => $room['game_slug'],
                        'user_id' => $message['user_id'] ?? null,
                        'display_name' => (string) ($message['display_name'] ?? 'Guest'),
                        'display_email' => $message['display_email'] ?? null,
                        'ip' => $message['ip'] ?? null,
                        'location' => $message['location'] ?? null,
                        'message' => (string) ($message['message'] ?? ''),
                        'timestamp' => isset($message['timestamp']) ? (string) $message['timestamp'] : null,
                    ];
                });
            })
            ->when($needle !== '', function (Collection $collection) use ($needle) {
                return $collection->filter(function (array $row) use ($needle) {
                    $haystacks = [
                        (string) ($row['game_title'] ?? ''),
                        (string) ($row['game_slug'] ?? ''),
                        (string) ($row['console_short_name'] ?? ''),
                        (string) ($row['display_name'] ?? ''),
                        (string) ($row['display_email'] ?? ''),
                        (string) ($row['ip'] ?? ''),
                        (string) ($row['location'] ?? ''),
                        (string) ($row['message'] ?? ''),
                        (string) ($row['room_key'] ?? ''),
                    ];

                    foreach ($haystacks as $haystack) {
                        if (str_contains(mb_strtolower($haystack), $needle)) {
                            return true;
                        }
                    }

                    return false;
                });
            })
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rooms
     * @return Collection<int, array<string, mixed>>
     */
    private function sortRooms(Collection $rooms): Collection
    {
        $ascending = $this->sortDir === 'asc';

        $sorted = match ($this->sortBy) {
            'game' => $rooms->sortBy(
                fn (array $room) => mb_strtolower((string) ($room['game_title'] ?? ('game #'.$room['game_id']))),
                SORT_NATURAL
            ),
            'msgs' => $rooms->sortBy(fn (array $room) => (int) $room['message_count']),
            'latest' => $rooms->sortBy(
                fn (array $room) => mb_strtolower((string) ($room['last_author'] ?? '')),
                SORT_NATURAL
            ),
            default => $rooms->sortBy(
                fn (array $room) => (string) ($room['last_message_at']
                    ?? ($room['modified_at'] ? Carbon::createFromTimestamp($room['modified_at'])->toDateTimeString() : '')
                    ?? '')
            ),
        };

        return ($ascending ? $sorted : $sorted->reverse())->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $messages
     * @return Collection<int, array<string, mixed>>
     */
    private function sortFlatMessages(Collection $messages): Collection
    {
        $ascending = $this->sortDir === 'asc';

        $sorted = match ($this->sortBy) {
            'game' => $messages->sortBy(
                fn (array $row) => mb_strtolower((string) ($row['game_title'] ?? ('game #'.$row['game_id']))),
                SORT_NATURAL
            ),
            'author' => $messages->sortBy(
                fn (array $row) => mb_strtolower((string) ($row['display_name'] ?? '')),
                SORT_NATURAL
            ),
            default => $messages->sortBy(fn (array $row) => (string) ($row['timestamp'] ?? '')),
        };

        return ($ascending ? $sorted : $sorted->reverse())->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rooms
     * @return array{
     *   rooms_with_messages: int,
     *   total_messages: int,
     *   messages_today: int,
     *   top_room: array<string, mixed>|null
     * }
     */
    private function buildStats(Collection $rooms): array
    {
        $withMessages = $rooms->where('message_count', '>', 0);
        $today = now()->toDateString();

        $messagesToday = $withMessages->sum(function (array $room) use ($today) {
            return collect($room['messages'])->filter(function (array $message) use ($today) {
                $timestamp = (string) ($message['timestamp'] ?? '');

                return str_starts_with($timestamp, $today);
            })->count();
        });

        $topRoom = $withMessages->sortByDesc('message_count')->first();

        return [
            'rooms_with_messages' => $withMessages->count(),
            'total_messages' => $withMessages->sum('message_count'),
            'messages_today' => $messagesToday,
            'top_room' => $topRoom,
        ];
    }
}
