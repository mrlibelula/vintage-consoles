<div wire:poll.visible.5s="refreshActivity">
    <x-container class="mt-6 sm:mt-10">
        <div class="max-w-7xl mx-auto">
            <x-admin.back-link />

            <div class="mb-8">
                <div class="flex items-center gap-x-3">
                    <x-pixelarticon
                        name="message"
                        :size="32"
                        class="text-cod-gray-900 dark:text-cod-gray-100"
                    />
                    <h1 class="text-3xl text-cod-gray-900 dark:text-cod-gray-100">Chat Activity</h1>
                </div>
                <p class="mt-2 text-xl text-cod-gray-600 dark:text-cod-gray-400">
                    Live view of per-game chat files in storage. Updates every 5 seconds while this tab is visible.
                </p>
            </div>

            {{-- Summary --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
                <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                    <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Active rooms</div>
                    <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['rooms_with_messages'] }}</div>
                </div>
                <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                    <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Total messages</div>
                    <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['total_messages'] }}</div>
                </div>
                <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                    <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Messages today</div>
                    <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100 tabular-nums">{{ $stats['messages_today'] }}</div>
                </div>
                <div class="rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-3">
                    <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">Most active</div>
                    <div class="text-xl text-cod-gray-900 dark:text-cod-gray-100 truncate" title="{{ $stats['top_room']['game_title'] ?? '' }}">
                        @if ($stats['top_room'])
                            {{ $stats['top_room']['game_title'] ?? ('Game #'.$stats['top_room']['game_id']) }}
                            <span class="text-base text-cod-gray-500 dark:text-cod-gray-400">
                                ({{ strtoupper($stats['top_room']['console_short_name'] ?? '') }} · {{ $stats['top_room']['message_count'] }})
                            </span>
                        @else
                            —
                        @endif
                    </div>
                </div>
            </div>

            {{-- Filters --}}
            <div class="bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg p-4 mb-6">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <span class="text-base text-cod-gray-500 dark:text-cod-gray-400 mr-1">View</span>
                    <button
                        type="button"
                        wire:click="setView('rooms')"
                        @click="$dispatch('loader-top-on')"
                        @class([
                            'px-3 py-1.5 rounded-md text-xl transition',
                            'bg-rose-600 text-white' => $view === 'rooms',
                            'border border-cod-gray-300 dark:border-cod-gray-600 text-cod-gray-700 dark:text-cod-gray-200 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700' => $view !== 'rooms',
                        ])
                    >
                        By Room
                    </button>
                    <button
                        type="button"
                        wire:click="setView('messages')"
                        @click="$dispatch('loader-top-on')"
                        @class([
                            'px-3 py-1.5 rounded-md text-xl transition',
                            'bg-rose-600 text-white' => $view === 'messages',
                            'border border-cod-gray-300 dark:border-cod-gray-600 text-cod-gray-700 dark:text-cod-gray-200 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700' => $view !== 'messages',
                        ])
                    >
                        All Messages
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                    <div class="xl:col-span-2">
                        <label for="chat-search" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Search</label>
                        <input
                            id="chat-search"
                            type="search"
                            wire:model.live.debounce.400ms="search"
                            @input="$dispatch('loader-top-on')"
                            placeholder="Game, user, email, IP, location, message…"
                            class="form-field w-full px-3 py-2 text-xl"
                        >
                    </div>

                    <div>
                        <label for="chat-console" class="block text-base text-cod-gray-600 dark:text-cod-gray-400 mb-1">Console</label>
                        <select
                            id="chat-console"
                            wire:model.live="consoleFilter"
                            @change="$dispatch('loader-top-on')"
                            class="form-field w-full px-3 py-2 text-xl"
                        >
                            <option value="all">All</option>
                            @foreach ($consoles as $console)
                                <option value="{{ $console->id }}">{{ strtoupper($console->short_name) }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if ($view === 'rooms')
                        <div class="flex items-end">
                            <label class="inline-flex items-center gap-x-2 cursor-pointer pb-2">
                                <input
                                    type="checkbox"
                                    wire:model.live="hideEmpty"
                                    @change="$dispatch('loader-top-on')"
                                    class="h-4 w-4 rounded border-cod-gray-300 dark:border-cod-gray-600 text-rose-600 focus:ring-rose-500"
                                >
                                <span class="text-xl text-cod-gray-800 dark:text-cod-gray-200">Hide empty rooms</span>
                            </label>
                        </div>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 {{ $selected ? 'xl:grid-cols-5' : '' }} gap-6">
                <div class="{{ $selected ? 'xl:col-span-3' : '' }} bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg overflow-hidden">
                    <div class="overflow-x-auto">
                        @if ($view === 'rooms')
                            <table class="min-w-full text-left">
                                <thead class="border-b border-cod-gray-200 dark:border-cod-gray-700 text-base text-cod-gray-500 dark:text-cod-gray-400">
                                    <tr>
                                        @foreach ([
                                            'game' => 'Game',
                                            'msgs' => 'Msgs',
                                            'last_activity' => 'Last activity',
                                            'latest' => 'Latest',
                                        ] as $column => $label)
                                            <th class="px-4 py-3 font-medium">
                                                <button
                                                    type="button"
                                                    wire:click="sortByColumn('{{ $column }}')"
                                                    @click="$dispatch('loader-top-on')"
                                                    class="inline-flex items-center gap-x-1 hover:text-cod-gray-800 dark:hover:text-cod-gray-200 {{ $sortBy === $column ? 'text-cod-gray-800 dark:text-cod-gray-100' : '' }}"
                                                >
                                                    <span>{{ $label }}</span>
                                                    @if ($sortBy === $column)
                                                        <span class="tabular-nums" aria-hidden="true">{{ $sortDir === 'asc' ? '↑' : '↓' }}</span>
                                                        <span class="sr-only">{{ $sortDir === 'asc' ? 'ascending' : 'descending' }}</span>
                                                    @endif
                                                </button>
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-cod-gray-200 dark:divide-cod-gray-700">
                                    @forelse ($rooms as $room)
                                        <tr
                                            wire:key="chat-room-{{ $room['key'] }}"
                                            wire:click="selectRoom('{{ $room['key'] }}')"
                                            @click="$dispatch('loader-top-on')"
                                            class="text-xl text-cod-gray-800 dark:text-cod-gray-200 cursor-pointer transition {{ $selected && $selected['key'] === $room['key'] ? 'bg-rose-50 dark:bg-rose-950/40' : 'hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700/60' }}"
                                        >
                                            <td class="px-4 py-3 align-top">
                                                @if ($room['console_short_name'] && $room['game_slug'])
                                                    <a
                                                        href="{{ route('play', ['console_short_name' => $room['console_short_name'], 'game_title_slug' => $room['game_slug']]) }}"
                                                        class="text-rose-700 dark:text-rose-300 hover:underline"
                                                        target="_blank"
                                                        rel="noopener"
                                                        wire:click.stop
                                                    >
                                                        {{ $room['game_title'] ?? $room['game_slug'] }}
                                                    </a>
                                                @else
                                                    <div class="font-medium">{{ $room['game_title'] ?? ('Game #'.$room['game_id']) }}</div>
                                                @endif
                                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 uppercase">
                                                    {{ $room['console_short_name'] ?? ('console '.$room['console_id']) }}
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap align-top tabular-nums">
                                                {{ $room['message_count'] }}
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap align-top">
                                                @if ($room['last_message_at'])
                                                    @php
                                                        try {
                                                            $lastAt = \Illuminate\Support\Carbon::parse($room['last_message_at'])->timezone(config('app.timezone'));
                                                        } catch (\Throwable) {
                                                            $lastAt = null;
                                                        }
                                                    @endphp
                                                    @if ($lastAt)
                                                        <div>{{ $lastAt->format('M j, Y') }}</div>
                                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">{{ $lastAt->format('H:i:s') }}</div>
                                                    @else
                                                        <span class="text-cod-gray-400 dark:text-cod-gray-600">{{ $room['last_message_at'] }}</span>
                                                    @endif
                                                @else
                                                    <span class="text-cod-gray-400 dark:text-cod-gray-600">—</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 align-top max-w-[16rem]">
                                                @if ($room['last_preview'])
                                                    <button
                                                        type="button"
                                                        wire:click.stop="filterByUser(@js($room['last_author'] ?? ''))"
                                                        @click.stop="$dispatch('loader-top-on')"
                                                        class="font-medium text-cod-gray-900 dark:text-cod-gray-100 truncate hover:underline text-left"
                                                        title="{{ $room['last_author'] }}"
                                                    >
                                                        {{ $room['last_author'] ?? '—' }}
                                                    </button>
                                                    <span class="block truncate text-base text-cod-gray-500 dark:text-cod-gray-400" title="{{ $room['last_preview'] }}">
                                                        {{ $room['last_preview'] }}
                                                    </span>
                                                    @if (count($room['participants'] ?? []) > 1)
                                                        <div class="mt-1 truncate text-sm text-sky-600 dark:text-sky-400" title="{{ implode(', ', $room['participants']) }}">
                                                            {{ implode(', ', $room['participants']) }}
                                                        </div>
                                                    @endif
                                                @else
                                                    <span class="text-cod-gray-400 dark:text-cod-gray-600">Empty</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-4 py-10 text-center text-xl text-cod-gray-500 dark:text-cod-gray-400">
                                                No chat rooms match these filters.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        @else
                            <table class="min-w-full text-left">
                                <thead class="border-b border-cod-gray-200 dark:border-cod-gray-700 text-base text-cod-gray-500 dark:text-cod-gray-400">
                                    <tr>
                                        @foreach ([
                                            'game' => 'Game',
                                            'author' => 'User',
                                            'timestamp' => 'When',
                                        ] as $column => $label)
                                            <th class="px-4 py-3 font-medium">
                                                <button
                                                    type="button"
                                                    wire:click="sortByColumn('{{ $column }}')"
                                                    @click="$dispatch('loader-top-on')"
                                                    class="inline-flex items-center gap-x-1 hover:text-cod-gray-800 dark:hover:text-cod-gray-200 {{ $sortBy === $column ? 'text-cod-gray-800 dark:text-cod-gray-100' : '' }}"
                                                >
                                                    <span>{{ $label }}</span>
                                                    @if ($sortBy === $column)
                                                        <span class="tabular-nums" aria-hidden="true">{{ $sortDir === 'asc' ? '↑' : '↓' }}</span>
                                                        <span class="sr-only">{{ $sortDir === 'asc' ? 'ascending' : 'descending' }}</span>
                                                    @endif
                                                </button>
                                            </th>
                                        @endforeach
                                        <th class="px-4 py-3 font-medium">Message</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-cod-gray-200 dark:divide-cod-gray-700">
                                    @forelse ($flatMessages as $row)
                                        <tr
                                            wire:key="chat-msg-row-{{ $row['id'] }}"
                                            wire:click="selectRoom('{{ $row['room_key'] }}')"
                                            @click="$dispatch('loader-top-on')"
                                            class="text-xl text-cod-gray-800 dark:text-cod-gray-200 cursor-pointer transition {{ $selected && $selected['key'] === $row['room_key'] ? 'bg-rose-50 dark:bg-rose-950/40' : 'hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700/60' }}"
                                        >
                                            <td class="px-4 py-3 align-top">
                                                <div class="truncate">{{ $row['game_title'] ?? ('Game #'.$row['game_id']) }}</div>
                                                <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 uppercase">
                                                    {{ $row['console_short_name'] ?? ('console '.$row['console_id']) }}
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 align-top max-w-[12rem]">
                                                <button
                                                    type="button"
                                                    wire:click.stop="filterByUser(@js($row['display_name']))"
                                                    @click.stop="$dispatch('loader-top-on')"
                                                    class="font-medium text-cod-gray-900 dark:text-cod-gray-100 truncate hover:underline text-left"
                                                >
                                                    {{ $row['display_name'] }}
                                                </button>
                                                @if (! empty($row['display_email']))
                                                    <div class="truncate text-base text-cod-gray-500 dark:text-cod-gray-400">{{ $row['display_email'] }}</div>
                                                @endif
                                                @if (! empty($row['location']) || ! empty($row['ip']))
                                                    <div class="truncate text-base text-cod-gray-500 dark:text-cod-gray-400">
                                                        @if (! empty($row['location']))
                                                            {{ $row['location'] }}
                                                        @endif
                                                        @if (! empty($row['ip']))
                                                            @if (! empty($row['location']))
                                                                <span class="text-cod-gray-400 dark:text-cod-gray-500">·</span>
                                                            @endif
                                                            <span class="font-mono">{{ $row['ip'] }}</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap align-top">
                                                @if ($row['timestamp'])
                                                    @php
                                                        try {
                                                            $when = \Illuminate\Support\Carbon::parse($row['timestamp'])->timezone(config('app.timezone'));
                                                        } catch (\Throwable) {
                                                            $when = null;
                                                        }
                                                    @endphp
                                                    @if ($when)
                                                        <div>{{ $when->format('M j, Y') }}</div>
                                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400">{{ $when->format('H:i:s') }}</div>
                                                    @else
                                                        <span class="text-cod-gray-400 dark:text-cod-gray-600">{{ $row['timestamp'] }}</span>
                                                    @endif
                                                @else
                                                    <span class="text-cod-gray-400 dark:text-cod-gray-600">—</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 align-top max-w-[20rem]">
                                                <span class="block truncate" title="{{ $row['message'] }}">{{ $row['message'] }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-4 py-10 text-center text-xl text-cod-gray-500 dark:text-cod-gray-400">
                                                No messages match these filters.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>

                {{-- Message detail --}}
                @if ($selected)
                    <div class="xl:col-span-2 bg-cod-gray-50 dark:bg-cod-gray-800 shadow rounded-lg overflow-hidden flex flex-col min-h-[24rem] max-h-[40rem]">
                        <div class="px-4 py-3 border-b border-cod-gray-200 dark:border-cod-gray-700 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-xl leading-tight text-cod-gray-900 dark:text-cod-gray-100 truncate">
                                    {{ $selected['game_title'] ?? ('Game #'.$selected['game_id']) }}
                                </div>
                                <div class="text-base leading-tight text-cod-gray-500 dark:text-cod-gray-400 uppercase">
                                    {{ $selected['console_short_name'] ?? ('console '.$selected['console_id']) }}
                                    · {{ $selected['message_count'] }} message{{ $selected['message_count'] === 1 ? '' : 's' }}
                                </div>
                                <div class="mt-1 text-sm leading-none normal-case text-cod-gray-400 dark:text-cod-gray-500">{{ $selected['key'] }}.json</div>
                            </div>
                            <button
                                type="button"
                                wire:click="clearSelection"
                                @click="$dispatch('loader-top-on')"
                                class="shrink-0 text-base leading-none text-cod-gray-500 hover:text-cod-gray-800 dark:hover:text-cod-gray-200"
                            >
                                Close
                            </button>
                        </div>

                        <div class="flex-1 overflow-y-auto px-4 py-3">
                            @forelse ($selectedMessages as $message)
                                <div wire:key="chat-msg-{{ $selected['key'] }}-{{ $message['id'] ?? $loop->index }}" @class(['pb-3 mb-3 border-b border-cod-gray-200/70 dark:border-cod-gray-700/70' => ! $loop->last])>
                                    <div class="flex items-baseline justify-between gap-x-3">
                                        <div class="min-w-0 text-base leading-tight text-cod-gray-900 dark:text-cod-gray-100">
                                            <button
                                                type="button"
                                                wire:click="filterByUser(@js($message['display_name']))"
                                                @click="$dispatch('loader-top-on')"
                                                class="font-medium hover:underline"
                                            >{{ $message['display_name'] }}</button>
                                            @if (! empty($message['display_email']))
                                                <span class="ml-1 text-sm font-normal text-cod-gray-500 dark:text-cod-gray-400">{{ $message['display_email'] }}</span>
                                            @endif
                                            @if (! empty($message['location']) || ! empty($message['ip']))
                                                <div class="mt-0.5 text-sm font-normal text-cod-gray-500 dark:text-cod-gray-400">
                                                    @if (! empty($message['location']))
                                                        {{ $message['location'] }}
                                                    @endif
                                                    @if (! empty($message['ip']))
                                                        @if (! empty($message['location']))
                                                            <span class="text-cod-gray-400 dark:text-cod-gray-500">·</span>
                                                        @endif
                                                        <span class="font-mono">{{ $message['ip'] }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                        <div class="shrink-0 text-sm leading-tight text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">{{ $message['timestamp'] ?? '—' }}</div>
                                    </div>
                                    {{-- Keep message flush in the tag: whitespace-pre-wrap preserves Blade indentation otherwise --}}
                                    <p class="mt-1 text-left text-base leading-tight text-cod-gray-800 dark:text-cod-gray-200 whitespace-pre-wrap break-words">{{ $message['message'] ?? '' }}</p>
                                </div>
                            @empty
                                <div class="py-10 text-center text-base text-cod-gray-500 dark:text-cod-gray-400">
                                    No messages in this room.
                                </div>
                            @endforelse
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </x-container>
</div>
