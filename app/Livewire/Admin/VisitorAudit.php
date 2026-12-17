<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Models\VisitorLog;
use App\Service\Tool;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class VisitorAudit extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $visitorType = 'all';

    #[Url]
    public string $section = 'all';

    #[Url]
    public string $range = '7d';

    #[Url]
    public bool $hideAdmins = true;

    public int $perPage = 25;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingVisitorType(): void
    {
        $this->resetPage();
    }

    public function updatingSection(): void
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

    public function updatedPage(): void
    {
        Tool::loadersOff($this);
    }

    public function pruneOld(): void
    {
        $deleted = VisitorLog::query()
            ->where('created_at', '<', now()->subDays(30))
            ->delete();

        session()->flash('success', "Pruned {$deleted} visit".($deleted === 1 ? '' : 's').' older than 30 days.');
    }

    public function filterBySearch(string $term): void
    {
        $this->search = trim($term);
        $this->resetPage();
    }

    public function render()
    {
        $base = $this->filteredQuery();

        /** @var LengthAwarePaginator $logs */
        $logs = (clone $base)
            ->with(['user:id,name,email'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage);

        $todayStart = now()->startOfDay();
        $todayQuery = $this->filteredQuery(ignoreRange: true)
            ->where('created_at', '>=', $todayStart);

        $uniqueWithSession = (clone $todayQuery)
            ->whereNotNull('session_id')
            ->distinct()
            ->count('session_id');
        $uniqueWithoutSession = (clone $todayQuery)
            ->whereNull('session_id')
            ->count();

        $stats = [
            'visits_today' => (clone $todayQuery)->count(),
            'unique_today' => $uniqueWithSession + $uniqueWithoutSession,
            'authenticated_today' => (clone $todayQuery)->whereNotNull('user_id')->count(),
            'guest_today' => (clone $todayQuery)->whereNull('user_id')->count(),
            'top_game_today' => (clone $todayQuery)
                ->whereNotNull('game_slug')
                ->selectRaw('game_slug, console_short_name, COUNT(*) as visits')
                ->groupBy('game_slug', 'console_short_name')
                ->orderByDesc('visits')
                ->first(),
        ];

        return view('livewire.admin.visitor-audit', [
            'logs' => $logs,
            'stats' => $stats,
            'userHighlights' => $this->buildUserHighlights(),
        ]);
    }

    /**
     * @return array{
     *   most_active: Collection<int, object>,
     *   recent: Collection<int, object>,
     *   new_users: Collection<int, User>
     * }
     */
    private function buildUserHighlights(): array
    {
        $mostActiveQuery = VisitorLog::query()
            ->whereNotNull('user_id')
            ->when($this->hideAdmins, fn (Builder $query) => $query->where('is_admin', false));

        $from = $this->rangeStart();
        if ($from !== null) {
            $mostActiveQuery->where('created_at', '>=', $from);
        }

        $mostActive = $mostActiveQuery
            ->selectRaw('user_id, COUNT(*) as visits, MAX(created_at) as last_seen_at')
            ->groupBy('user_id')
            ->orderByDesc('visits')
            ->limit(5)
            ->with('user:id,name,email')
            ->get();

        $recent = VisitorLog::query()
            ->whereNotNull('user_id')
            ->when($this->hideAdmins, fn (Builder $query) => $query->where('is_admin', false))
            ->selectRaw('user_id, MAX(created_at) as last_seen_at, COUNT(*) as visits')
            ->groupBy('user_id')
            ->orderByDesc('last_seen_at')
            ->limit(5)
            ->with('user:id,name,email')
            ->get();

        $newUsersQuery = User::query()->orderByDesc('created_at')->limit(5);

        if ($this->hideAdmins) {
            $newUsersQuery->whereDoesntHave('roles', function (Builder $query) {
                $query->where('name', 'admin');
            });
        }

        return [
            'most_active' => $mostActive,
            'recent' => $recent,
            'new_users' => $newUsersQuery->get(['id', 'name', 'email', 'created_at']),
        ];
    }

    private function filteredQuery(bool $ignoreRange = false): Builder
    {
        $query = VisitorLog::query();

        if ($this->hideAdmins) {
            $query->where('is_admin', false);
        }

        if (! $ignoreRange) {
            $from = $this->rangeStart();
            if ($from !== null) {
                $query->where('created_at', '>=', $from);
            }
        }

        if ($this->visitorType === 'authenticated') {
            $query->whereNotNull('user_id');
        } elseif ($this->visitorType === 'guest') {
            $query->whereNull('user_id');
        }

        if ($this->section !== 'all') {
            $this->applySectionFilter($query, $this->section);
        }

        $search = trim($this->search);
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $builder) use ($like) {
                $builder->where('path', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhere('location', 'like', $like)
                    ->orWhere('game_slug', 'like', $like)
                    ->orWhere('console_short_name', 'like', $like)
                    ->orWhere('route_name', 'like', $like)
                    ->orWhereHas('user', function (Builder $userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        return $query;
    }

    private function applySectionFilter(Builder $query, string $section): void
    {
        match ($section) {
            'play' => $query->where('route_name', 'play'),
            'consoles' => $query->whereIn('route_name', ['home', 'dashboard']),
            'explore' => $query->whereIn('route_name', ['genres', 'publishers']),
            'admin' => $query->where(function (Builder $builder) {
                $builder->where('path', 'like', '/admin%')
                    ->orWhere('route_name', 'like', 'admin.%');
            }),
            'other' => $query->where(function (Builder $builder) {
                $builder->where(function (Builder $inner) {
                    $inner->whereNotIn('route_name', [
                        'play', 'home', 'dashboard', 'genres', 'publishers',
                    ])->orWhereNull('route_name');
                })->where('path', 'not like', '/admin%')
                    ->where(function (Builder $inner) {
                        $inner->whereNull('route_name')
                            ->orWhere('route_name', 'not like', 'admin.%');
                    });
            }),
            default => null,
        };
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
}
