<?php

use App\Services\IpGeolocationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    config([
        'services.geoip.enabled' => true,
        'services.geoip.timeout' => 2,
        'services.geoip.cache_ttl_days' => 30,
        'cache.default' => 'array',
    ]);
});

it('returns null for private and invalid ips without calling apis', function () {
    Http::fake();

    $service = app(IpGeolocationService::class);

    expect($service->lookup('127.0.0.1'))->toBeNull()
        ->and($service->lookup('10.0.0.1'))->toBeNull()
        ->and($service->lookup('192.168.1.1'))->toBeNull()
        ->and($service->lookup('not-an-ip'))->toBeNull()
        ->and($service->lookup(null))->toBeNull()
        ->and($service->lookup(''))->toBeNull();

    Http::assertNothingSent();
});

it('looks up a public ip via ipwho.is', function () {
    Http::fake([
        'ipwho.is/*' => Http::response([
            'success' => true,
            'city' => 'Mountain View',
            'region' => 'California',
            'country_code' => 'US',
        ], 200),
    ]);

    $location = app(IpGeolocationService::class)->lookup('8.8.8.8');

    expect($location)->toBe('Mountain View, California, US');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'ipwho.is/8.8.8.8'));
});

it('falls back to ip-api when ipwho.is fails', function () {
    Http::fake([
        'ipwho.is/*' => Http::response(['success' => false], 200),
        'ip-api.com/*' => Http::response([
            'status' => 'success',
            'city' => 'Ashburn',
            'regionName' => 'Virginia',
            'countryCode' => 'US',
        ], 200),
    ]);

    $location = app(IpGeolocationService::class)->lookup('1.1.1.1');

    expect($location)->toBe('Ashburn, Virginia, US');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'ip-api.com/json/1.1.1.1'));
});

it('caches successful lookups so subsequent calls skip http', function () {
    Http::fake([
        'ipwho.is/*' => Http::response([
            'success' => true,
            'city' => 'London',
            'region' => 'England',
            'country_code' => 'GB',
        ], 200),
    ]);

    $service = app(IpGeolocationService::class);

    expect($service->lookup('9.9.9.9'))->toBe('London, England, GB')
        ->and($service->lookup('9.9.9.9'))->toBe('London, England, GB');

    Http::assertSentCount(1);
});

it('returns null safely when both providers fail', function () {
    Http::fake([
        'ipwho.is/*' => Http::response('down', 500),
        'ip-api.com/*' => Http::response(['status' => 'fail'], 200),
    ]);

    expect(app(IpGeolocationService::class)->lookup('8.8.4.4'))->toBeNull();
});

it('skips lookups when geoip is disabled', function () {
    config(['services.geoip.enabled' => false]);
    Http::fake();

    expect(app(IpGeolocationService::class)->lookup('8.8.8.8'))->toBeNull();
    Http::assertNothingSent();
});
