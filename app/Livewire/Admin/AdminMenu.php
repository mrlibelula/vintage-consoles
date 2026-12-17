<?php

namespace App\Livewire\Admin;

use App\Models\AppFont;
use App\Models\Console;
use App\Models\Game;
use App\Models\GamePlaySession;
use App\Models\User;
use App\Models\VisitorLog;
use App\Services\BackupService;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AdminMenu extends Component
{
    public function render()
    {
        return view('livewire.admin.admin-menu', [
            'groups' => $this->buildGroups(),
        ]);
    }

    /**
     * @return list<array{title: string, items: list<array<string, mixed>>}>
     */
    private function buildGroups(): array
    {
        $playsToday = GamePlaySession::query()
            ->excludingAdmins()
            ->where('qualified_at', '>=', now()->startOfDay())
            ->count();

        $playsTotal = GamePlaySession::query()->excludingAdmins()->count();

        $visitsToday = VisitorLog::query()
            ->where('is_admin', false)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        $chatStats = $this->chatQuickStats();

        return [
            [
                'title' => 'Catalog & System',
                'items' => [
                    [
                        'route' => 'admin.games',
                        'icon' => 'gamepad',
                        'title' => 'Game Manager',
                        'description' => 'Manage games, ROMs, and console catalogs.',
                        'stat' => number_format(Game::query()->count()).' games · '.number_format(Console::query()->count()).' consoles',
                    ],
                    [
                        'route' => 'admin.users',
                        'icon' => 'user',
                        'title' => 'User Manager',
                        'description' => 'Create accounts and assign admin access.',
                        'stat' => number_format(User::query()->count()).' registered users',
                    ],
                    [
                        'route' => 'admin.fonts',
                        'icon' => 'font',
                        'title' => 'Font Manager',
                        'description' => 'Install typefaces and set the global app font.',
                        'stat' => number_format(AppFont::query()->count()).' fonts installed',
                    ],
                    [
                        'route' => 'admin.backup',
                        'icon' => 'save',
                        'title' => 'Backup / Restore',
                        'description' => 'Create ZIP backups and restore catalog data.',
                        'stat' => number_format(count(app(BackupService::class)->listBackups())).' backups on disk',
                    ],
                ],
            ],
            [
                'title' => 'Audits & Analytics',
                'items' => [
                    [
                        'route' => 'admin.plays',
                        'icon' => 'trophy',
                        'title' => 'Play Audit',
                        'description' => 'Qualified play sessions from guests and registered users.',
                        'stat' => number_format($playsToday).' today · '.number_format($playsTotal).' total',
                    ],
                    [
                        'route' => 'admin.visitors',
                        'icon' => 'chart-bar',
                        'title' => 'Visitor Audit',
                        'description' => 'Human page navigation trail across the site.',
                        'stat' => number_format($visitsToday).' visits today',
                    ],
                    [
                        'route' => 'admin.chats',
                        'icon' => 'message',
                        'title' => 'Chat Activity',
                        'description' => 'Per-game chat rooms and recent messages.',
                        'stat' => number_format($chatStats['rooms']).' rooms · '.number_format($chatStats['messages']).' messages',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{rooms: int, messages: int}
     */
    private function chatQuickStats(): array
    {
        try {
            $disk = Storage::disk('data');
            $files = collect($disk->files('chat'))
                ->filter(fn (string $path) => str_ends_with(strtolower($path), '.json'))
                ->values();

            $rooms = 0;
            $messages = 0;

            foreach ($files as $path) {
                $decoded = json_decode($disk->get($path) ?: '[]', true);
                if (! is_array($decoded)) {
                    continue;
                }

                $count = collect($decoded)->filter(function ($message) {
                    return is_array($message) && trim((string) ($message['message'] ?? '')) !== '';
                })->count();

                if ($count > 0) {
                    $rooms++;
                    $messages += $count;
                }
            }

            return ['rooms' => $rooms, 'messages' => $messages];
        } catch (\Throwable) {
            return ['rooms' => 0, 'messages' => 0];
        }
    }
}
