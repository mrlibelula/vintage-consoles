<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class GamePlaySession extends Model
{
    use HasFactory;

    protected $fillable = [
        'play_token',
        'user_id',
        'is_admin',
        'guest_token',
        'session_id',
        'game_id',
        'console_id',
        'console_short_name',
        'game_slug',
        'game_title',
        'emulator',
        'active_seconds',
        'input_events',
        'input_sources',
        'ip_address',
        'location',
        'browser',
        'device_type',
        'started_at',
        'qualified_at',
        'last_heartbeat_at',
        'ended_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'is_admin' => 'boolean',
        'game_id' => 'integer',
        'console_id' => 'integer',
        'active_seconds' => 'integer',
        'input_events' => 'integer',
        'started_at' => 'datetime',
        'qualified_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function console(): BelongsTo
    {
        return $this->belongsTo(Console::class);
    }

    public function scopeExcludingAdmins(Builder $query): Builder
    {
        return $query->where('is_admin', false);
    }

    public function scopeInRange(Builder $query, ?Carbon $from): Builder
    {
        if ($from === null) {
            return $query;
        }

        return $query->where('qualified_at', '>=', $from);
    }

    public function scopeForPlayerType(Builder $query, string $type): Builder
    {
        return match ($type) {
            'authenticated' => $query->whereNotNull('user_id'),
            'guest' => $query->whereNull('user_id'),
            default => $query,
        };
    }

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return $seconds.'s';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remain = $seconds % 60;

        if ($hours > 0) {
            return sprintf('%dh %02dm', $hours, $minutes);
        }

        if ($remain === 0) {
            return sprintf('%dm', $minutes);
        }

        return sprintf('%dm %02ds', $minutes, $remain);
    }
}
