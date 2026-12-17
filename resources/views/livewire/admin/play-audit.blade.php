<x-container class="mt-6 sm:mt-10">
    <div class="max-w-7xl mx-auto">
        <x-admin.back-link />

        <div class="mb-8">
            <div class="flex items-center gap-x-3">
                <x-pixelarticon
                    name="gamepad"
                    :size="32"
                    class="text-cod-gray-900 dark:text-cod-gray-100"
                />
                <h1 class="text-3xl text-cod-gray-900 dark:text-cod-gray-100">Play Audit</h1>
            </div>
            <p class="mt-2 text-xl text-cod-gray-600 dark:text-cod-gray-400">
                Qualified play sessions only — emulator booted, real input, and at least 15 seconds of active playtime.
            </p>
        </div>

        {{-- Summary --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Plays in range</div>
                <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['plays_in_range'] }}</div>
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">{{ $stats['plays_today'] }} today</div>
            </div>
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Unique players</div>
                <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['unique_players'] }}</div>
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                    {{ $stats['authenticated'] }} registered · {{ $stats['guest'] }} guest
                </div>
            </div>
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Total playtime</div>
                <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">
                    {{ \App\Models\GamePlaySession::formatDuration($stats['total_playtime']) }}
                </div>
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                    Avg {{ \App\Models\GamePlaySession::formatDuration($stats['avg_playtime']) }}
                </div>
            </div>
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Top game</div>
                <div class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate" title="{{ $stats['top_game']->game_title ?? '' }}">
                    @if ($stats['top_game'])
                        {{ $stats['top_game']->game_title }}
                        <span class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                            ({{ strtoupper($stats['top_game']->console_short_name ?? '') }} · {{ $stats['top_game']->plays }})
                        </span>
                    @else
                        —
                    @endif
                </div>
            </div>
        </div>

        {{-- Highlights --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mb-2">Top games</div>
                <div class="space-y-2">
                    @forelse ($highlights['top_games'] as $row)
                        <button
                            type="button"
                            wire:key="top-game-{{ $row->game_id }}"
                            wire:click="filterByGame({{ (int) $row->game_id }})"
                            class="flex w-full items-start justify-between gap-2 text-left hover:underline"
                        >
                            <div class="min-w-0">
                                <div class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate">{{ $row->game_title }}</div>
                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 uppercase">{{ $row->console_short_name }}</div>
                            </div>
                            <div class="shrink-0 text-base text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">
                                {{ $row->plays }} · {{ \App\Models\GamePlaySession::formatDuration((int) $row->total_seconds) }}
                            </div>
                        </button>
                    @empty
                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">No plays yet.</div>
                    @endforelse
                </div>
            </div>

            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mb-2">Most active players</div>
                <div class="space-y-2">
                    @forelse ($highlights['most_active'] as $row)
                        <div wire:key="most-active-{{ $row->user_id }}" class="flex items-start justify-between gap-2">
                            <button
                                type="button"
                                wire:click="filterBySearch(@js($row->user?->name ?? ''))"
                                class="min-w-0 text-left hover:underline"
                            >
                                <div class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate">
                                    {{ $row->user?->name ?? ('User #'.$row->user_id) }}
                                </div>
                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">
                                    {{ $row->plays }} play{{ (int) $row->plays === 1 ? '' : 's' }}
                                </div>
                            </button>
                            <div class="shrink-0 text-base text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">
                                {{ \App\Models\GamePlaySession::formatDuration((int) $row->total_seconds) }}
                            </div>
                        </div>
                    @empty
                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">No registered plays.</div>
                    @endforelse
                </div>
            </div>

            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mb-2">Console breakdown</div>
                <div class="space-y-2">
                    @forelse ($highlights['consoles'] as $row)
                        <div wire:key="console-{{ $row->console_id }}" class="flex items-center justify-between gap-2">
                            <div class="text-xl text-cod-gray-900 dark:text-cod-gray-100 uppercase">{{ $row->console_short_name }}</div>
                            <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">
                                {{ $row->plays }} · {{ \App\Models\GamePlaySession::formatDuration((int) $row->total_seconds) }}
                            </div>
                        </div>
                    @empty
                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">No console data.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Filters --}}
        <div class="bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg p-4 mb-6">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3">
                <div class="xl:col-span-2">
                    <label for="play-search" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Search</label>
                    <input
                        id="play-search"
                        type="search"
                        wire:model.live.debounce.400ms="search"
                        placeholder="User, email, game, IP, location…"
                        class="form-field w-full px-3 py-2 text-xl"
                    >
                </div>

                <div>
                    <label for="play-player-type" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Player</label>
                    <select id="play-player-type" wire:model.live="playerType" class="form-field w-full px-3 py-2 text-xl">
                        <option value="all">All</option>
                        <option value="authenticated">Authenticated</option>
                        <option value="guest">Guest</option>
                    </select>
                </div>

                <div>
                    <label for="play-console" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Console</label>
                    <select id="play-console" wire:model.live="consoleFilter" class="form-field w-full px-3 py-2 text-xl">
                        <option value="all">All</option>
                        @foreach ($consoles as $console)
                            <option value="{{ $console->id }}">{{ $console->long_name }} ({{ $console->short_name }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="play-range" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Range</label>
                    <select id="play-range" wire:model.live="range" class="form-field w-full px-3 py-2 text-xl">
                        <option value="today">Today</option>
                        <option value="7d">Last 7 days</option>
                        <option value="30d">Last 30 days</option>
                        <option value="all">All time</option>
                    </select>
                </div>
            </div>

            <div class="mt-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <label class="inline-flex items-center gap-x-2 cursor-pointer">
                    <input
                        type="checkbox"
                        wire:model.live="hideAdmins"
                        class="h-4 w-4 rounded border-cod-gray-300 dark:border-cod-gray-600 text-rose-600 focus:ring-rose-500"
                    >
                    <span class="text-xl text-cod-gray-800 dark:text-cod-gray-200">Hide admins</span>
                </label>

                <div class="inline-flex rounded-md border border-cod-gray-300 dark:border-cod-gray-600 overflow-hidden">
                    <button
                        type="button"
                        wire:click="setView('sessions')"
                        @class([
                            'px-3 py-1.5 text-xl transition',
                            'bg-rose-600 text-white' => $view === 'sessions',
                            'text-cod-gray-700 dark:text-cod-gray-200 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700' => $view !== 'sessions',
                        ])
                    >
                        Sessions
                    </button>
                    <button
                        type="button"
                        wire:click="setView('games')"
                        @class([
                            'px-3 py-1.5 text-xl transition border-l border-cod-gray-300 dark:border-cod-gray-600',
                            'bg-rose-600 text-white' => $view === 'games',
                            'text-cod-gray-700 dark:text-cod-gray-200 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700' => $view !== 'games',
                        ])
                    >
                        By Game
                    </button>
                </div>
            </div>

            @if ($activeGameLabel)
                <div class="mt-3 flex items-center gap-x-2 text-xl text-cod-gray-700 dark:text-cod-gray-300">
                    <span>Filtered to <span class="font-medium">{{ $activeGameLabel }}</span></span>
                    <button
                        type="button"
                        wire:click="clearGameFilter"
                        class="text-rose-700 dark:text-rose-300 hover:underline text-base"
                    >
                        Clear
                    </button>
                </div>
            @endif
        </div>

        @if ($view === 'games')
            <div class="bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left">
                        <thead class="border-b border-cod-gray-200 dark:border-cod-gray-700 text-base text-cod-gray-500 dark:text-cod-gray-400">
                            <tr>
                                <th class="px-4 py-3 font-medium">Game</th>
                                <th class="px-4 py-3 font-medium">Plays</th>
                                <th class="px-4 py-3 font-medium">Unique</th>
                                <th class="px-4 py-3 font-medium">Playtime</th>
                                <th class="px-4 py-3 font-medium">Avg</th>
                                <th class="px-4 py-3 font-medium">Last played</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cod-gray-200 dark:divide-cod-gray-700">
                            @forelse ($games as $row)
                                <tr wire:key="game-row-{{ $row->game_id }}" class="text-xl text-cod-gray-800 dark:text-cod-gray-200">
                                    <td class="px-4 py-3 align-top">
                                        <button
                                            type="button"
                                            wire:click="filterByGame({{ (int) $row->game_id }})"
                                            class="text-left text-rose-700 dark:text-rose-300 hover:underline"
                                        >
                                            {{ $row->game_title }}
                                        </button>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 uppercase">{{ $row->console_short_name }}</div>
                                    </td>
                                    <td class="px-4 py-3 align-top tabular-nums">
                                        <div>{{ $row->plays }}</div>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                            {{ (int) $row->registered_plays }} reg · {{ (int) $row->guest_plays }} guest
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top tabular-nums">{{ (int) $row->unique_players }}</td>
                                    <td class="px-4 py-3 align-top tabular-nums">
                                        {{ \App\Models\GamePlaySession::formatDuration((int) $row->total_seconds) }}
                                    </td>
                                    <td class="px-4 py-3 align-top tabular-nums">
                                        {{ \App\Models\GamePlaySession::formatDuration((int) round((float) $row->avg_seconds)) }}
                                    </td>
                                    <td class="px-4 py-3 align-top whitespace-nowrap">
                                        @php
                                            try {
                                                $last = $row->last_played_at
                                                    ? \Illuminate\Support\Carbon::parse($row->last_played_at)->timezone(config('app.timezone'))
                                                    : null;
                                            } catch (\Throwable) {
                                                $last = null;
                                            }
                                        @endphp
                                        {{ $last?->format('M j, Y H:i') ?? '—' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center text-xl text-cod-gray-500 dark:text-cod-gray-400">
                                        No qualified plays match these filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left">
                        <thead class="border-b border-cod-gray-200 dark:border-cod-gray-700 text-base text-cod-gray-500 dark:text-cod-gray-400">
                            <tr>
                                <th class="px-4 py-3 font-medium">When</th>
                                <th class="px-4 py-3 font-medium">Player</th>
                                <th class="px-4 py-3 font-medium">Game</th>
                                <th class="px-4 py-3 font-medium">Playtime</th>
                                <th class="px-4 py-3 font-medium">Browser</th>
                                <th class="px-4 py-3 font-medium">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cod-gray-200 dark:divide-cod-gray-700">
                            @forelse ($sessions as $session)
                                <tr wire:key="play-session-{{ $session->id }}" class="text-xl text-cod-gray-800 dark:text-cod-gray-200">
                                    <td class="px-4 py-3 whitespace-nowrap align-top">
                                        <div>{{ $session->qualified_at?->timezone(config('app.timezone'))->format('M j, Y') }}</div>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                            {{ $session->qualified_at?->timezone(config('app.timezone'))->format('H:i:s') }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        @if ($session->user)
                                            <div class="font-medium">{{ $session->user->name }}</div>
                                            <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 truncate max-w-[12rem]">{{ $session->user->email }}</div>
                                        @else
                                            <div class="text-cod-gray-500 dark:text-cod-gray-400">Guest</div>
                                        @endif
                                        @if ($session->is_admin)
                                            <span class="mt-1 inline-block text-sm bg-rose-100 dark:bg-rose-900/50 text-rose-700 dark:text-rose-300 px-1.5 py-0.5 rounded">Admin</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <a
                                            href="{{ route('play', ['console_short_name' => $session->console_short_name, 'game_title_slug' => $session->game_slug]) }}"
                                            class="text-rose-700 dark:text-rose-300 hover:underline"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            {{ $session->game_title }}
                                        </a>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 uppercase">
                                            {{ $session->console_short_name }} · {{ $session->emulator }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <div class="tabular-nums">{{ \App\Models\GamePlaySession::formatDuration((int) $session->active_seconds) }}</div>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                            {{ (int) $session->input_events }} input{{ (int) $session->input_events === 1 ? '' : 's' }}
                                            @if ($session->input_sources)
                                                · {{ str_replace(',', ', ', $session->input_sources) }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap align-top">
                                        <div>{{ $session->browser ?: '—' }}</div>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 capitalize">{{ $session->device_type ?: '—' }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap align-top">
                                        @if ($session->location)
                                            <div class="text-base text-cod-gray-800 dark:text-cod-gray-200">{{ $session->location }}</div>
                                        @endif
                                        <div @class([
                                            'font-mono text-base',
                                            'text-cod-gray-800 dark:text-cod-gray-200' => ! $session->location,
                                            'text-cod-gray-500 dark:text-cod-gray-400' => (bool) $session->location,
                                        ])>
                                            {{ $session->ip_address ?: '—' }}
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center text-xl text-cod-gray-500 dark:text-cod-gray-400">
                                        No qualified plays match these filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($sessions->hasPages())
                    <div class="px-4 py-3 border-t border-cod-gray-200 dark:border-cod-gray-700">
                        {{ $sessions->links() }}
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-container>
