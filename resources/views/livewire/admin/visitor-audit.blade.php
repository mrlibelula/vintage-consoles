<x-container class="mt-6 sm:mt-10">
    <div class="max-w-7xl mx-auto">
        <x-admin.back-link />

        <div class="mb-8">
            <div class="flex items-center gap-x-3">
                <x-pixelarticon
                    name="user"
                    :size="32"
                    class="text-cod-gray-900 dark:text-cod-gray-100"
                />
                <h1 class="text-3xl text-cod-gray-900 dark:text-cod-gray-100">Visitor Audit</h1>
            </div>
            <p class="mt-2 text-xl text-cod-gray-600 dark:text-cod-gray-400">
                Human page navigation trail. Bots and crawlers are excluded. Chat alerts go to Telegram separately.
            </p>
        </div>

        @if (session()->has('success'))
            <div class="mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline">{{ session('success') }}</span>
            </div>
        @endif

        {{-- Summary --}}
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-6">
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Visits today</div>
                <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['visits_today'] }}</div>
            </div>
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Unique today</div>
                <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['unique_today'] }}</div>
            </div>
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Logged-in today</div>
                <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['authenticated_today'] }}</div>
            </div>
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Guests today</div>
                <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['guest_today'] }}</div>
            </div>
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3 col-span-2 lg:col-span-1">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Top game today</div>
                <div class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate" title="{{ $stats['top_game_today']->game_slug ?? '—' }}">
                    @if ($stats['top_game_today'])
                        {{ $stats['top_game_today']->game_slug }}
                        <span class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                            ({{ strtoupper($stats['top_game_today']->console_short_name ?? '') }} · {{ $stats['top_game_today']->visits }})
                        </span>
                    @else
                        —
                    @endif
                </div>
            </div>
        </div>

        {{-- User highlights --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mb-2">Most active</div>
                <div class="space-y-2">
                    @forelse ($userHighlights['most_active'] as $row)
                        <div wire:key="most-active-{{ $row->user_id }}" class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <button
                                    type="button"
                                    wire:click="filterBySearch(@js($row->user?->name ?? ''))"
                                    class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate hover:underline text-left"
                                >
                                    {{ $row->user?->name ?? ('User #'.$row->user_id) }}
                                </button>
                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">
                                    {{ $row->visits }} visit{{ (int) $row->visits === 1 ? '' : 's' }}
                                </div>
                            </div>
                            @if ($row->user?->name)
                                <a
                                    href="{{ route('admin.chats', ['view' => 'messages', 'q' => $row->user->name]) }}"
                                    class="shrink-0 text-base text-rose-700 dark:text-rose-300 hover:underline"
                                >
                                    Chats
                                </a>
                            @endif
                        </div>
                    @empty
                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">No registered visits.</div>
                    @endforelse
                </div>
            </div>

            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mb-2">Recent users</div>
                <div class="space-y-2">
                    @forelse ($userHighlights['recent'] as $row)
                        <div wire:key="recent-user-{{ $row->user_id }}" class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <button
                                    type="button"
                                    wire:click="filterBySearch(@js($row->user?->name ?? ''))"
                                    class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate hover:underline text-left"
                                >
                                    {{ $row->user?->name ?? ('User #'.$row->user_id) }}
                                </button>
                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                    @php
                                        try {
                                            $seen = \Illuminate\Support\Carbon::parse($row->last_seen_at)->timezone(config('app.timezone'));
                                        } catch (\Throwable) {
                                            $seen = null;
                                        }
                                    @endphp
                                    {{ $seen?->format('M j, Y H:i') ?? '—' }}
                                </div>
                            </div>
                            @if ($row->user?->name)
                                <a
                                    href="{{ route('admin.chats', ['view' => 'messages', 'q' => $row->user->name]) }}"
                                    class="shrink-0 text-base text-rose-700 dark:text-rose-300 hover:underline"
                                >
                                    Chats
                                </a>
                            @endif
                        </div>
                    @empty
                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">No recent users.</div>
                    @endforelse
                </div>
            </div>

            <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 mb-2">New users</div>
                <div class="space-y-2">
                    @forelse ($userHighlights['new_users'] as $user)
                        <div wire:key="new-user-{{ $user->id }}" class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <button
                                    type="button"
                                    wire:click="filterBySearch(@js($user->name))"
                                    class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate hover:underline text-left"
                                >
                                    {{ $user->name }}
                                </button>
                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                    Joined {{ $user->created_at?->timezone(config('app.timezone'))->format('M j, Y') ?? '—' }}
                                </div>
                            </div>
                            <a
                                href="{{ route('admin.chats', ['view' => 'messages', 'q' => $user->name]) }}"
                                class="shrink-0 text-base text-rose-700 dark:text-rose-300 hover:underline"
                            >
                                Chats
                            </a>
                        </div>
                    @empty
                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">No users yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Filters --}}
        <div class="bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg p-4 mb-6">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3">
                <div class="xl:col-span-2">
                    <label for="visitor-search" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Search</label>
                    <input
                        id="visitor-search"
                        type="search"
                        wire:model.live.debounce.400ms="search"
                        placeholder="User, email, IP, location, path, game…"
                        class="form-field w-full px-3 py-2 text-xl"
                    >
                </div>

                <div>
                    <label for="visitor-type" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Visitor</label>
                    <select id="visitor-type" wire:model.live="visitorType" class="form-field w-full px-3 py-2 text-xl">
                        <option value="all">All</option>
                        <option value="authenticated">Authenticated</option>
                        <option value="guest">Guest</option>
                    </select>
                </div>

                <div>
                    <label for="visitor-section" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Section</label>
                    <select id="visitor-section" wire:model.live="section" class="form-field w-full px-3 py-2 text-xl">
                        <option value="all">All</option>
                        <option value="play">Game Play</option>
                        <option value="consoles">Consoles</option>
                        <option value="explore">Explore</option>
                        <option value="admin">Admin</option>
                        <option value="other">Other</option>
                    </select>
                </div>

                <div>
                    <label for="visitor-range" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Range</label>
                    <select id="visitor-range" wire:model.live="range" class="form-field w-full px-3 py-2 text-xl">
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

                <button
                    type="button"
                    wire:click="pruneOld"
                    wire:confirm="Delete visitor logs older than 30 days?"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center gap-x-2 px-4 py-1.5 rounded-md text-xl border border-cod-gray-300 dark:border-cod-gray-600 text-cod-gray-700 dark:text-cod-gray-200 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700 transition disabled:opacity-60"
                >
                    Prune &gt; 30 days
                </button>
            </div>
        </div>

        {{-- Table --}}
        <div class="bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-left">
                    <thead class="border-b border-cod-gray-200 dark:border-cod-gray-700 text-base text-cod-gray-500 dark:text-cod-gray-400">
                        <tr>
                            <th class="px-4 py-3 font-medium">When</th>
                            <th class="px-4 py-3 font-medium">Visitor</th>
                            <th class="px-4 py-3 font-medium">Page</th>
                            <th class="px-4 py-3 font-medium">Browser</th>
                            <th class="px-4 py-3 font-medium">IP</th>
                            <th class="px-4 py-3 font-medium">Referer</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-cod-gray-200 dark:divide-cod-gray-700">
                        @forelse ($logs as $log)
                            <tr wire:key="visitor-log-{{ $log->id }}" class="text-xl text-cod-gray-800 dark:text-cod-gray-200">
                                <td class="px-4 py-3 whitespace-nowrap align-top">
                                    <div>{{ $log->created_at?->timezone(config('app.timezone'))->format('M j, Y') }}</div>
                                    <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                        {{ $log->created_at?->timezone(config('app.timezone'))->format('H:i:s') }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    @if ($log->user)
                                        <div class="font-medium">{{ $log->user->name }}</div>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 truncate max-w-[12rem]">{{ $log->user->email }}</div>
                                    @else
                                        <div class="text-cod-gray-500 dark:text-cod-gray-400">Guest</div>
                                    @endif
                                    @if ($log->is_admin)
                                        <span class="mt-1 inline-block text-sm bg-rose-100 dark:bg-rose-900/50 text-rose-700 dark:text-rose-300 px-1.5 py-0.5 rounded">Admin</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top">
                                    @if ($log->route_name === 'play' && $log->console_short_name && $log->game_slug)
                                        <a
                                            href="{{ route('play', ['console_short_name' => $log->console_short_name, 'game_title_slug' => $log->game_slug]) }}"
                                            class="text-rose-700 dark:text-rose-300 hover:underline"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            {{ $log->game_slug }}
                                        </a>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 uppercase">{{ $log->console_short_name }}</div>
                                    @else
                                        <a
                                            href="{{ url($log->path) }}"
                                            class="text-rose-700 dark:text-rose-300 hover:underline break-all"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            {{ $log->path }}
                                        </a>
                                        @if ($log->route_name)
                                            <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">{{ $log->route_name }}</div>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap align-top">
                                    <div>{{ $log->browser ?: '—' }}</div>
                                    <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 capitalize">{{ $log->device_type ?: '—' }}</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap align-top">
                                    @if ($log->location)
                                        <div class="text-base text-cod-gray-800 dark:text-cod-gray-200">{{ $log->location }}</div>
                                    @endif
                                    <div @class([
                                        'font-mono text-base',
                                        'text-cod-gray-800 dark:text-cod-gray-200' => ! $log->location,
                                        'text-cod-gray-500 dark:text-cod-gray-400' => (bool) $log->location,
                                    ])>
                                        {{ $log->ip_address ?: '—' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top max-w-[14rem]">
                                    @if ($log->referer)
                                        <span class="block truncate text-base text-cod-gray-600 dark:text-cod-gray-400" title="{{ $log->referer }}">
                                            {{ $log->referer }}
                                        </span>
                                    @else
                                        <span class="text-cod-gray-400 dark:text-cod-gray-600">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-xl text-cod-gray-500 dark:text-cod-gray-400">
                                    No visits match these filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($logs->hasPages())
                <div class="px-4 py-3 border-t border-cod-gray-200 dark:border-cod-gray-700">
                    {{ $logs->links() }}
                </div>
            @endif
        </div>
    </div>
</x-container>
