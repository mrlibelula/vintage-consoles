<?php

namespace App\Support;

use Illuminate\Http\Request;

class BotDetector
{
    /** @var list<string> */
    private const BOT_MARKERS = [
        'bot',
        'spider',
        'crawl',
        'slurp',
        'mediapartners',
        'googlebot',
        'bingbot',
        'yandex',
        'baidu',
        'duckduck',
        'facebookexternalhit',
        'facebot',
        'twitterbot',
        'linkedinbot',
        'pinterest',
        'slackbot',
        'discordbot',
        'whatsapp',
        'telegrambot',
        'applebot',
        'semrush',
        'ahrefs',
        'mj12bot',
        'dotbot',
        'petalbot',
        'bytespider',
        'gptbot',
        'claudebot',
        'anthropic',
        'chatgpt',
        'perplexity',
        'ccbot',
        'ia_archiver',
        'archive.org',
        'uptimerobot',
        'pingdom',
        'statuscake',
        'headlesschrome',
        'phantomjs',
        'selenium',
        'puppeteer',
        'playwright',
        'curl/',
        'wget/',
        'python-requests',
        'python-urllib',
        'go-http-client',
        'java/',
        'libwww',
        'httpclient',
        'okhttp',
        'scrapy',
        'axios/',
        'node-fetch',
        'postman',
        'insomnia',
        'httpie',
    ];

    public static function isBot(Request $request): bool
    {
        $ua = trim((string) $request->userAgent());
        if ($ua === '') {
            return true;
        }

        $purpose = strtolower((string) $request->header('Sec-Purpose', ''));
        $legacyPurpose = strtolower((string) $request->header('Purpose', ''));
        if (str_contains($purpose, 'prefetch') || str_contains($legacyPurpose, 'prefetch')) {
            return true;
        }

        $lower = strtolower($ua);
        foreach (self::BOT_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return false;
    }
}
