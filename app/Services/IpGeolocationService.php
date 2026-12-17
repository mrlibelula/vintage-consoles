<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class IpGeolocationService
{
    /**
     * Resolve a human-readable location for a public IP address.
     *
     * Returns null for private/reserved/invalid IPs, disabled lookups, or API failures.
     * Successful and failed lookups are cached so chat/registration traffic does not
     * repeatedly hit external APIs for the same IP.
     */
    public function lookup(?string $ip): ?string
    {
        if (! config('services.geoip.enabled', true)) {
            return null;
        }

        $ip = trim((string) $ip);
        if ($ip === '' || ! $this->isPublicIp($ip)) {
            return null;
        }

        $cacheKey = 'geoip:v1:'.$ip;
        $ttlDays = max(1, (int) config('services.geoip.cache_ttl_days', 30));
        $missTtlMinutes = 10;

        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            return is_string($cached) && $cached !== '' ? $cached : null;
        }

        try {
            $location = $this->lookupIpWhoIs($ip) ?? $this->lookupIpApi($ip);
        } catch (Throwable $e) {
            Log::warning('GeoIP lookup exception', [
                'ip' => $ip,
                'message' => $e->getMessage(),
            ]);
            $location = null;
        }

        if ($location !== null) {
            Cache::put($cacheKey, $location, now()->addDays($ttlDays));
        } else {
            Cache::put($cacheKey, '', now()->addMinutes($missTtlMinutes));
        }

        return $location;
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    private function lookupIpWhoIs(string $ip): ?string
    {
        $response = Http::timeout($this->timeout())
            ->acceptJson()
            ->get('https://ipwho.is/'.urlencode($ip));

        if (! $response->successful()) {
            return null;
        }

        $payload = $response->json();
        if (! is_array($payload) || ($payload['success'] ?? false) !== true) {
            return null;
        }

        return $this->formatLocation(
            isset($payload['city']) ? (string) $payload['city'] : null,
            isset($payload['region']) ? (string) $payload['region'] : null,
            isset($payload['country_code']) ? (string) $payload['country_code'] : null,
        );
    }

    private function lookupIpApi(string $ip): ?string
    {
        $response = Http::timeout($this->timeout())
            ->acceptJson()
            ->get('http://ip-api.com/json/'.urlencode($ip), [
                'fields' => 'status,city,regionName,countryCode',
            ]);

        if (! $response->successful()) {
            return null;
        }

        $payload = $response->json();
        if (! is_array($payload) || ($payload['status'] ?? null) !== 'success') {
            return null;
        }

        return $this->formatLocation(
            isset($payload['city']) ? (string) $payload['city'] : null,
            isset($payload['regionName']) ? (string) $payload['regionName'] : null,
            isset($payload['countryCode']) ? (string) $payload['countryCode'] : null,
        );
    }

    private function formatLocation(?string $city, ?string $region, ?string $countryCode): ?string
    {
        $parts = [];

        $city = $this->cleanPart($city);
        $region = $this->cleanPart($region);
        $countryCode = $this->cleanPart($countryCode);

        if ($city !== null) {
            $parts[] = $city;
        }

        if ($region !== null && ($city === null || strcasecmp($city, $region) !== 0)) {
            $parts[] = $region;
        }

        if ($countryCode !== null) {
            $parts[] = strtoupper($countryCode);
        }

        if ($parts === []) {
            return null;
        }

        return implode(', ', $parts);
    }

    private function cleanPart(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    private function timeout(): int
    {
        return max(1, (int) config('services.geoip.timeout', 2));
    }
}
