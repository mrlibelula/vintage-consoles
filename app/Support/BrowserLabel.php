<?php

namespace App\Support;

class BrowserLabel
{
    /**
     * Map a User-Agent string to a pixelarticon name.
     */
    public static function icon(?string $userAgent): string
    {
        return match (self::name($userAgent)) {
            'Edge' => 'browser-edge',
            'Firefox' => 'browser-firefox',
            'Safari' => 'browser-safari',
            'Chrome', 'Opera' => 'browser-chrome',
            default => 'computer',
        };
    }

    /**
     * Human-readable browser family for audit logs.
     */
    public static function name(?string $userAgent): string
    {
        $ua = strtolower((string) $userAgent);

        if ($ua === '') {
            return 'Other';
        }

        // Order matters: Edge/Opera contain "chrome"; Chrome check after them.
        if (str_contains($ua, 'edg/') || str_contains($ua, 'edgios') || str_contains($ua, 'edga')) {
            return 'Edge';
        }

        if (str_contains($ua, 'opr/') || str_contains($ua, 'opera')) {
            return 'Opera';
        }

        if (str_contains($ua, 'firefox/') || str_contains($ua, 'fxios')) {
            return 'Firefox';
        }

        if (str_contains($ua, 'safari/') && ! str_contains($ua, 'chrome') && ! str_contains($ua, 'chromium')) {
            return 'Safari';
        }

        if (str_contains($ua, 'chrome/') || str_contains($ua, 'crios') || str_contains($ua, 'chromium')) {
            return 'Chrome';
        }

        return 'Other';
    }

    /**
     * Coarse device class for audit logs.
     */
    public static function deviceType(?string $userAgent): string
    {
        $ua = strtolower((string) $userAgent);

        if ($ua === '') {
            return 'desktop';
        }

        if (str_contains($ua, 'ipad')
            || (str_contains($ua, 'android') && ! str_contains($ua, 'mobile'))
            || str_contains($ua, 'tablet')
            || str_contains($ua, 'kindle')
            || str_contains($ua, 'silk/')
        ) {
            return 'tablet';
        }

        if (str_contains($ua, 'mobi')
            || str_contains($ua, 'iphone')
            || str_contains($ua, 'ipod')
            || str_contains($ua, 'android')
            || str_contains($ua, 'windows phone')
        ) {
            return 'mobile';
        }

        return 'desktop';
    }
}
