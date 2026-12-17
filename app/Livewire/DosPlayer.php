<?php

namespace App\Livewire;

use App\Service\Tool;
use Livewire\Component;

class DosPlayer extends Component
{
    public $enc_json_game;
    public $console_short_name;
    public $game;

    /** @var array<string, mixed> */
    public array $play_telemetry_config = [];

    public function mount(string $enc_json_game, string $console_short_name)
    {
        $this->enc_json_game = $enc_json_game;
        $this->console_short_name = $console_short_name;
        $this->game = json_decode(Tool::decode($this->enc_json_game), true);
        $this->play_telemetry_config = [
            'authenticated' => auth()->check(),
            'gameId' => (int) ($this->game['id'] ?? 0),
            'emulator' => 'jsdos',
            'startedAt' => now()->toIso8601String(),
            'endpoints' => [
                'store' => route('play-telemetry.sessions.store'),
                'heartbeat' => route('play-telemetry.sessions.heartbeat', ['playToken' => '__PLAY_TOKEN__']),
            ],
        ];
    }

    public function render()
    {
        return view('livewire.dos-player')
            ->layout('layouts.player');
    }
}
