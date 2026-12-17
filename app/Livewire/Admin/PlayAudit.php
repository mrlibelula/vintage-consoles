<?php

namespace App\Livewire\Admin;

use App\Models\Console;
use App\Models\GamePlaySession;
use App\Service\Tool;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class PlayAudit extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $playerType = 'all';

    #[Url(as: 'console')]
    public string $consoleFilter = 'all';

    #[Url]
    public string $range = '7d';

    #[Url]
    public bool $hideAdmins = true;

    #[Url]
    public string $view = 'sessions';

    #[Url(as: 'game')]
    public ?int $gameId = null;

    public int $perPage = 25;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingPlayerType(): void
    {
        $this->resetPage();
    }

    public function updatingConsoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatingRange(): void
    {
        $this->resetPage();
    }

    public function updatingHideAdmins(): void
    {
        $this->resetPage();
    }

    public function updatingView(): void
    {
        $this->resetPage();
    }

    public function updatedPage(): void
    {
        Tool::loadersOff($this);
    }

    public function setView(string $view): void
    {
        if (! in_array($view, ['sessions', 'games'], true)) {
            Tool::loadersOff($this, ['loader-top-off']);

            return;
        }

        $this->view = $view;
        $this->resetPage();
        Tool::loadersOff($this, ['loader-top-off']);
    }

    public function filterByGame(int $gameId): void
    {
        $this->gameId = $gameId > 0 ? $gameId : null;
        $this->view = 'sessions';
        $this->resetPage();
        Tool::loadersOff($this, ['loader-top-off']);
    }

    public function clearGameFilter(): void
    {
        $this->gameId = null;
        $this->resetPage();
        Tool::loadersOff($this, ['loader-top-off']);
    }

    public function filterBySearch(string $term): void
    {
        $this->search = trim($term);
        $this->resetPage();
    }

    public function render()
    {
        $base = $this->filteredQuery();

        $sessions = null;
        $games = null;

        if ($this->view === 'games') {
            $games = $this->buildGameLeaderboard(clone $base);
        } else {
            /** @var LengthAwarePaginator $sessions */
            $sessions = (clone $base)
                ->with(['user:id,name,email'])
                ->orderByDesc('qualified_at')
                ->orderByDesc('id')
                ->paginate($this->perPage);
        }

        return view('livewire.admin.play-audit', [
            'sessions' => $sessions,
            'games' => $games,
            'stats' => $this->buildStats(clone $base),
            'highlights' => $this->buildHighlights(),
            'consoles' => Console::query()->orderBy('id')->get(['id', 'short_name', 'long_name']),
            'activeGameLabel' => $this->activeGameLabel(),
        ]);
    }

    /**
     * @return array{
     *   plays_in_range: int,
     *   plays_today: int,
     *   unique_players: int,
     *   total_playtime: int,
     *   avg_playtime: int,
     *   authenticated: int,
     *   guest: int,
     *   top_game: object|null
     * }
     */
    private function buildStats(Builder $base): array
    {
        $playsInRange = (clone $base)->count();
        $totalPlaytime = (int) ((clone $base)->sum('active_seconds') ?? 0);
        $authenticated = (clone $base)->whereNotNull('user_id')->count();
        $guest = (clone $base)->whereNull('user_id')->count();

        $uniqueRegistered = (clone $base)->whereNotNull('user_id')->distinct()->count('user_id');
        $uniqueGuests = (clone $base)
            ->whereNull('user_id')
            ->whereNotNull('guest_token')
            ->distinct()
            ->count('guest_token');
        $uniqueGuestSessions = (clone $base)
            ->whereNull('user_id')
            ->whereNull('guest_token')
            ->whereNotNull('session_id')
            ->distinct()
            ->count('session_id');

        $todayStart = now()->startOfDay();
        $playsToday = $this->filteredQuery(ignoreRange: true)
            ->where('qualified_at', '>=', $todayStart)
            ->count();

        $topGame = (clone $base)
            ->selectRaw('game_id, game_title, game_slug, console_short_name, COUNT(*) as plays, SUM(active_seconds) as total_seconds')
            ->groupBy('game_id', 'game_title', 'game_slug', 'console_short_name')
            ->orderByDesc('plays')
            ->first();

        return [
            'plays_in_range' => $playsInRange,
            'plays_today' => $playsToday,
            'unique_players' => $uniqueRegistered + $uniqueGuests + $uniqueGuestSessions,
            'total_playtime' => $totalPlaytime,
            'avg_playtime' => $playsInRange > 0 ? (int) round($totalPlaytime / $playsInRange) : 0,
            'authenticated' => $authenticated,
            'guest' => $guest,
            'top_game' => $topGame,
        ];
    }

    /**
     * @return array{
     *   top_games: Collection<int, object>,
     *   most_active: Collection<int, object>,
     *   consoles: Collection<int, object>
     * }
     */
    private function buildHighlights(): array
    {
        $base = $this->filteredQuery();

        $topGames = (clone $base)
            ->selectRaw('game_id, game_title, game_slug, console_short_name, COUNT(*) as plays, SUM(active_seconds) as total_seconds')
            ->groupBy('game_id', 'game_title', 'game_slug', 'console_short_name')
            ->orderByDesc('plays')
            ->limit(5)
            ->get();

        $mostActive = (clone $base)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) as plays, SUM(active_seconds) as total_seconds, MAX(qualified_at) as last_played_at')
            ->groupBy('user_id')
            ->orderByDesc('total_seconds')
            ->limit(5)
            ->with('user:id,name,email')
            ->get();

        $consoles = (clone $base)
            ->selectRaw('console_id, console_short_name, COUNT(*) as plays, SUM(active_seconds) as total_seconds')
            ->groupBy('console_id', 'console_short_name')
            ->orderByDesc('plays')
            ->get();

        return [
            'top_games' => $topGames,
            'most_active' => $mostActive,
            'consoles' => $consoles,
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function buildGameLeaderboard(Builder $base): Collection
    {
        $driver = DB::connection()->getDriverName();
        $uniqueExpr = $driver === 'sqlite'
            ? "COUNT(DISTINCT CASE WHEN user_id IS NOT NULL THEN CAST(user_id AS TEXT) ELSE COALESCE(guest_token, session_id, play_token) END)"
            : 'COUNT(DISTINCT COALESCE(CAST(user_id AS CHAR), guest_token, session_id, play_token))';

        return $base
            ->selectRaw("
                game_id,
                game_title,
                game_slug,
                console_short_name,
                COUNT(*) as plays,
                SUM(CASE WHEN user_id IS NOT NULL THEN 1 ELSE 0 END) as registered_plays,
                SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) as guest_plays,
                {$uniqueExpr} as unique_players,
                SUM(active_seconds) as total_seconds,
                AVG(active_seconds) as avg_seconds,
                MAX(qualified_at) as last_played_at
            ")
            ->groupBy('game_id', 'game_title', 'game_slug', 'console_short_name')
            ->orderByDesc('plays')
            ->orderByDesc('total_seconds')
            ->get();
    }

    private function filteredQuery(bool $ignoreRange = false): Builder
    {
        $query = GamePlaySession::query()->whereNotNull('qualified_at');

        if ($this->hideAdmins) {
            $query->excludingAdmins();
        }

        if (! $ignoreRange) {
            $from = $this->rangeStart();
            if ($from !== null) {
                $query->inRange($from);
            }
        }

        $query->forPlayerType($this->playerType);

        if ($this->consoleFilter !== 'all') {
            $query->where('console_id', (int) $this->consoleFilter);
        }

        if ($this->gameId) {
            $query->where('game_id', $this->gameId);
        }

        $search = trim($this->search);
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $builder) use ($like) {
                $builder->where('game_title', 'like', $like)
                    ->orWhere('game_slug', 'like', $like)
                    ->orWhere('console_short_name', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhere('location', 'like', $like)
                    ->orWhere('browser', 'like', $like)
                    ->orWhere('play_token', 'like', $like)
                    ->orWhereHas('user', function (Builder $userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        return $query;
    }

    private function rangeStart(): ?Carbon
    {
        return match ($this->range) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };
    }

    private function activeGameLabel(): ?string
    {
        if (! $this->gameId) {
            return null;
        }

        $row = GamePlaySession::query()
            ->where('game_id', $this->gameId)
            ->orderByDesc('qualified_at')
            ->first(['game_title', 'console_short_name']);

        if (! $row) {
            return 'Game #'.$this->gameId;
        }

        return $row->game_title.' ('.strtoupper((string) $row->console_short_name).')';
    }
}
