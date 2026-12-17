<?php

namespace App\Http\Middleware;

use App\Models\VisitorLog;
use App\Services\IpGeolocationService;
use App\Support\BotDetector;
use App\Support\BrowserLabel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TrackVisitorNavigation
{
    /** @var list<string> */
    private const EXCLUDED_ROUTE_NAMES = [
        'player',
        'dosplayer',
        'game.serve',
        'debug.auth',
        'login.google',
        'login.google.callback',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->shouldTrack($request, $response)) {
            $this->record($request);
        }

        return $response;
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            return false;
        }

        if (BotDetector::isBot($request)) {
            return false;
        }

        if ($this->isLivewireUpdate($request)) {
            return false;
        }

        if ($request->expectsJson() || $request->ajax()) {
            // Allow Livewire navigate page transitions (they may set X-Livewire-Navigate).
            if (! $request->headers->has('X-Livewire-Navigate')) {
                return false;
            }
        }

        $path = '/'.ltrim($request->path(), '/');
        if (str_starts_with($path, '/livewire')) {
            return false;
        }

        $routeName = $request->route()?->getName();
        if ($routeName !== null) {
            if (in_array($routeName, self::EXCLUDED_ROUTE_NAMES, true)) {
                return false;
            }

            if (str_starts_with($routeName, 'player-data.') || str_starts_with($routeName, 'play-telemetry.')) {
                return false;
            }
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if ($contentType !== '' && ! str_contains($contentType, 'text/html')) {
            return false;
        }

        return true;
    }

    private function isLivewireUpdate(Request $request): bool
    {
        if ($request->headers->has('X-Livewire') && ! $request->headers->has('X-Livewire-Navigate')) {
            return true;
        }

        return false;
    }

    private function record(Request $request): void
    {
        try {
            $user = $request->user();
            $ua = (string) $request->userAgent();
            $route = $request->route();

            $ip = $request->ip();

            VisitorLog::query()->create([
                'user_id' => $user?->id,
                'is_admin' => $user ? $user->hasRole('admin') : false,
                'session_id' => $request->hasSession() ? $request->session()->getId() : null,
                'ip_address' => $ip,
                'location' => app(IpGeolocationService::class)->lookup($ip),
                'path' => '/'.ltrim($request->path(), '/'),
                'route_name' => $route?->getName(),
                'console_short_name' => $this->stringParam($route?->parameter('console_short_name')),
                'game_slug' => $this->stringParam($route?->parameter('game_title_slug')),
                'referer' => $this->truncate((string) $request->headers->get('referer', ''), 1000),
                'user_agent' => $this->truncate($ua, 2000),
                'browser' => BrowserLabel::name($ua),
                'device_type' => BrowserLabel::deviceType($ua),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function stringParam(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->truncate((string) $value, 255);
    }

    private function truncate(string $value, int $max): string
    {
        if ($value === '') {
            return $value;
        }

        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }
}
