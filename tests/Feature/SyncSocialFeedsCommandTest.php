<?php

declare(strict_types=1);

use Capell\Core\Contracts\Security\ResolvesHostAddresses;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\Fixtures\StaticSocialFeedHostResolver;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

uses(TestCase::class);

it('syncs connected social feed connections from the console command', function (): void {
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver([
        'example.test' => ['93.184.216.34'],
    ]));

    Http::fake([
        'https://example.test/feed.xml' => Http::response(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0">
                <channel>
                    <item>
                        <guid>command-post</guid>
                        <title>Command synced post</title>
                        <link>https://example.test/posts/command</link>
                        <pubDate>Wed, 04 Jun 2026 12:00:00 GMT</pubDate>
                    </item>
                </channel>
            </rss>
            XML, 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'News',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    $exitCode = Artisan::call('capell:social-feeds:sync', ['--all' => true, '--limit' => 5]);

    expect($exitCode)->toBe(0)
        ->and(SocialFeedItem::query()->where('external_id', 'command-post')->exists())->toBeTrue();
});

it('never fetches feeds from hosts resolving to internal addresses that PHP treats as public', function (string $address): void {
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver([
        'internal-feed.example.test' => [$address],
    ]));
    Http::fake();

    SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Internal',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://internal-feed.example.test/feed.xml'],
    ]);

    Artisan::call('capell:social-feeds:sync', ['--all' => true, '--limit' => 5]);

    Http::assertNothingSent();
})->with([
    'carrier-grade NAT' => '100.64.0.10',
    'benchmarking range' => '198.18.0.10',
]);

it('exits with a failure code when a connection fails, while still syncing the others', function (): void {
    config()->set('capell-social-feeds.http.retry_times', 1);
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver([
        'good.test' => ['93.184.216.34'],
        'bad.test' => ['93.184.216.35'],
    ]));

    Http::fake([
        'https://good.test/feed.xml' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><item><guid>good-post</guid><title>Good</title></item></channel></rss>', 200),
        'https://bad.test/feed.xml' => Http::response('Server error', 500),
    ]);

    SocialFeedConnection::query()->create(['provider' => 'rss', 'name' => 'Bad', 'status' => SocialFeedConnectionStatus::Connected, 'credentials' => ['feed_url' => 'https://bad.test/feed.xml']]);
    SocialFeedConnection::query()->create(['provider' => 'rss', 'name' => 'Good', 'status' => SocialFeedConnectionStatus::Connected, 'credentials' => ['feed_url' => 'https://good.test/feed.xml']]);

    $exitCode = Artisan::call('capell:social-feeds:sync', ['--all' => true]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('One connection failed')
        ->and(SocialFeedItem::query()->where('external_id', 'good-post')->exists())->toBeTrue();
});

it('retries a failed connection on the next scheduled run so its posts do not stay stale', function (): void {
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver(['example.test' => ['93.184.216.34']]));
    $connection = SocialFeedConnection::query()->create(['provider' => 'rss', 'name' => 'Flaky', 'status' => SocialFeedConnectionStatus::Connected, 'credentials' => ['feed_url' => 'https://example.test/feed.xml']]);

    Http::fake(['https://example.test/feed.xml' => Http::sequence()
        ->push('Down', 503)
        ->push('<?xml version="1.0"?><rss version="2.0"><channel><item><guid>back</guid><title>Back</title></item></channel></rss>', 200)]);
    config()->set('capell-social-feeds.http.retry_times', 1);
    expect(Artisan::call('capell:social-feeds:sync', ['--all' => true]))->toBe(1)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error);

    expect(Artisan::call('capell:social-feeds:sync', ['--all' => true]))->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Connected)
        ->and(SocialFeedItem::query()->where('external_id', 'back')->exists())->toBeTrue();
});

it('leaves a deliberately disconnected connection alone', function (): void {
    Http::fake();
    SocialFeedConnection::query()->create(['provider' => 'rss', 'name' => 'Off', 'status' => SocialFeedConnectionStatus::Disconnected, 'credentials' => ['feed_url' => 'https://example.test/feed.xml']]);

    expect(Artisan::call('capell:social-feeds:sync', ['--all' => true]))->toBe(0);
    Http::assertNothingSent();
});
