<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GamePlaySession;
use App\Services\IpGeolocationService;
use App\Support\BotDetector;
use App\Support\BrowserLabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class GamePlayTelemetryController extends Controller
{
    public const MIN_ACTIVE_SECONDS = 15;

    public const MERGE_WINDOW_MINUTES = 5;

    public function store(Request $request): JsonResponse
    {
        if (BotDetector::isBot($request)) {
            return response()->json(['ok' => false, 'reason' => 'bot'], 204);
        }

        $validated = $request->validate([
            'play_token' => ['required', 'uuid'],
            'game_id' => ['required', 'integer', 'min:1'],
            'emulator' => ['required', 'string', Rule::in(['emulatorjs', 'jsdos'])],
            'active_seconds' => ['required', 'integer', 'min:'.self::MIN_ACTIVE_SECONDS, 'max:86400'],
            'input_events' => ['required', 'integer', 'min:1', 'max:1000000'],
            'input_sources' => ['nullable', 'array', 'max:8'],
            'input_sources.*' => ['string', Rule::in(['keyboard', 'pointer', 'gamepad', 'arcade'])],
            'guest_token' => ['nullable', 'string', 'max:64'],
            'started_at' => ['nullable', 'date'],
            'ended' => ['sometimes', 'boolean'],
        ]);

        $game = Game::query()->with('console')->find((int) $validated['game_id']);
        if (! $game || ! $game->console) {
            return response()->json(['ok' => false, 'reason' => 'game_not_found'], 404);
        }

        $user = $request->user();
        $guestToken = $this->normalizeGuestToken($validated['guest_token'] ?? null, $user !== null);
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;
        $now = now();
        $startedAt = $this->resolveStartedAt($validated['started_at'] ?? null, (int) $validated['active_seconds'], $now);
        $activeSeconds = $this->clampActiveSeconds((int) $validated['active_seconds'], $startedAt, $now);
        $inputSources = $this->normalizeInputSources($validated['input_sources'] ?? []);
        $ended = (bool) ($validated['ended'] ?? false);

        try {
            $existingByToken = GamePlaySession::query()
                ->where('play_token', $validated['play_token'])
                ->first();

            if ($existingByToken) {
                $this->applyHeartbeat($existingByToken, $activeSeconds, (int) $validated['input_events'], $inputSources, $ended, $now);

                return response()->json([
                    'ok' => true,
                    'play_token' => $existingByToken->play_token,
                    'merged' => false,
                ]);
            }

            $mergeCandidate = $this->findMergeCandidate(
                gameId: $game->id,
                userId: $user?->id,
                guestToken: $guestToken,
                sessionId: $sessionId,
                now: $now,
            );

            if ($mergeCandidate) {
                $this->applyHeartbeat($mergeCandidate, $activeSeconds, (int) $validated['input_events'], $inputSources, $ended, $now);

                return response()->json([
                    'ok' => true,
                    'play_token' => $mergeCandidate->play_token,
                    'merged' => true,
                ]);
            }

            $ua = (string) $request->userAgent();
            $ip = $request->ip();

            $session = GamePlaySession::query()->create([
                'play_token' => $validated['play_token'],
                'user_id' => $user?->id,
                'is_admin' => $user ? $user->hasRole('admin') : false,
                'guest_token' => $guestToken,
                'session_id' => $sessionId,
                'game_id' => $game->id,
                'console_id' => $game->console_id,
                'console_short_name' => strtolower((string) $game->console->short_name),
                'game_slug' => $game->slug,
                'game_title' => $game->title,
                'emulator' => $validated['emulator'],
                'active_seconds' => $activeSeconds,
                'input_events' => (int) $validated['input_events'],
                'input_sources' => $inputSources,
                'ip_address' => $ip,
                'location' => app(IpGeolocationService::class)->lookup($ip),
                'browser' => BrowserLabel::name($ua),
                'device_type' => BrowserLabel::deviceType($ua),
                'started_at' => $startedAt,
                'qualified_at' => $now,
                'last_heartbeat_at' => $now,
                'ended_at' => $ended ? $now : null,
            ]);

            return response()->json([
                'ok' => true,
                'play_token' => $session->play_token,
                'merged' => false,
            ], 201);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'reason' => 'server_error'], 500);
        }
    }

    public function heartbeat(Request $request, string $playToken): JsonResponse
    {
        if (BotDetector::isBot($request)) {
            return response()->json(['ok' => false, 'reason' => 'bot'], 204);
        }

        if (! Str::isUuid($playToken)) {
            return response()->json(['ok' => false, 'reason' => 'invalid_token'], 422);
        }

        $validated = $request->validate([
            'active_seconds' => ['required', 'integer', 'min:'.self::MIN_ACTIVE_SECONDS, 'max:86400'],
            'input_events' => ['required', 'integer', 'min:1', 'max:1000000'],
            'input_sources' => ['nullable', 'array', 'max:8'],
            'input_sources.*' => ['string', Rule::in(['keyboard', 'pointer', 'gamepad', 'arcade'])],
            'guest_token' => ['nullable', 'string', 'max:64'],
            'ended' => ['sometimes', 'boolean'],
        ]);

        $session = GamePlaySession::query()->where('play_token', $playToken)->first();
        if (! $session) {
            return response()->json(['ok' => false, 'reason' => 'not_found'], 404);
        }

        if (! $this->actorOwnsSession($request, $session)) {
            return response()->json(['ok' => false, 'reason' => 'forbidden'], 403);
        }

        $now = now();
        $activeSeconds = $this->clampActiveSeconds(
            (int) $validated['active_seconds'],
            $session->started_at ?? $now,
            $now
        );
        $inputSources = $this->normalizeInputSources($validated['input_sources'] ?? []);
        $ended = (bool) ($validated['ended'] ?? false);

        $this->applyHeartbeat($session, $activeSeconds, (int) $validated['input_events'], $inputSources, $ended, $now);

        return response()->json([
            'ok' => true,
            'play_token' => $session->play_token,
        ]);
    }

    private function findMergeCandidate(
        int $gameId,
        ?int $userId,
        ?string $guestToken,
        ?string $sessionId,
        Carbon $now,
    ): ?GamePlaySession {
        $query = GamePlaySession::query()
            ->where('game_id', $gameId)
            ->where('last_heartbeat_at', '>=', $now->copy()->subMinutes(self::MERGE_WINDOW_MINUTES))
            ->orderByDesc('last_heartbeat_at');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        } elseif ($guestToken !== null) {
            $query->whereNull('user_id')->where('guest_token', $guestToken);
        } elseif ($sessionId !== null) {
            $query->whereNull('user_id')->where('session_id', $sessionId);
        } else {
            return null;
        }

        return $query->first();
    }

    private function applyHeartbeat(
        GamePlaySession $session,
        int $activeSeconds,
        int $inputEvents,
        ?string $inputSources,
        bool $ended,
        Carbon $now,
    ): void {
        $session->active_seconds = max((int) $session->active_seconds, $activeSeconds);
        $session->input_events = max((int) $session->input_events, $inputEvents);
        $session->input_sources = $this->mergeInputSources($session->input_sources, $inputSources);
        $session->last_heartbeat_at = $now;

        if ($ended) {
            $session->ended_at = $now;
        }

        $session->save();
    }

    private function actorOwnsSession(Request $request, GamePlaySession $session): bool
    {
        $user = $request->user();

        if ($session->user_id !== null) {
            return $user !== null && (int) $user->id === (int) $session->user_id;
        }

        if ($user !== null) {
            // Guest session claimed later by a logged-in user — allow if same Laravel session.
            $sessionId = $request->hasSession() ? $request->session()->getId() : null;

            return $sessionId !== null && $sessionId === $session->session_id;
        }

        $guestToken = $this->normalizeGuestToken($request->input('guest_token'), false);
        if ($guestToken !== null && $session->guest_token !== null) {
            return hash_equals($session->guest_token, $guestToken);
        }

        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        return $sessionId !== null && $sessionId === $session->session_id;
    }

    private function resolveStartedAt(mixed $raw, int $activeSeconds, Carbon $now): Carbon
    {
        if (is_string($raw) && trim($raw) !== '') {
            try {
                $parsed = Carbon::parse($raw);
                if ($parsed->lte($now) && $parsed->gte($now->copy()->subDay())) {
                    return $parsed;
                }
            } catch (Throwable) {
                // fall through
            }
        }

        return $now->copy()->subSeconds(max($activeSeconds, self::MIN_ACTIVE_SECONDS));
    }

    private function clampActiveSeconds(int $activeSeconds, Carbon $startedAt, Carbon $now): int
    {
        $wallClockMax = max(self::MIN_ACTIVE_SECONDS, $startedAt->diffInSeconds($now) + 30);

        return min(max($activeSeconds, self::MIN_ACTIVE_SECONDS), min(86400, $wallClockMax));
    }

    private function normalizeGuestToken(mixed $value, bool $isAuthenticated): ?string
    {
        if ($isAuthenticated) {
            return null;
        }

        $token = trim((string) $value);
        if ($token === '' || strlen($token) > 64) {
            return null;
        }

        if (! preg_match('/^[A-Za-z0-9_-]+$/', $token)) {
            return null;
        }

        return $token;
    }

    /**
     * @param  array<int, mixed>  $sources
     */
    private function normalizeInputSources(array $sources): ?string
    {
        $allowed = ['keyboard', 'pointer', 'gamepad', 'arcade'];
        $clean = [];

        foreach ($sources as $source) {
            $value = strtolower(trim((string) $source));
            if (in_array($value, $allowed, true) && ! in_array($value, $clean, true)) {
                $clean[] = $value;
            }
        }

        return $clean === [] ? null : implode(',', $clean);
    }

    private function mergeInputSources(?string $existing, ?string $incoming): ?string
    {
        $parts = array_filter(array_merge(
            $existing ? explode(',', $existing) : [],
            $incoming ? explode(',', $incoming) : [],
        ));

        $unique = [];
        foreach ($parts as $part) {
            $value = strtolower(trim((string) $part));
            if ($value !== '' && ! in_array($value, $unique, true)) {
                $unique[] = $value;
            }
        }

        return $unique === [] ? null : implode(',', $unique);
    }
}
