<?php

declare(strict_types=1);

use Capell\Core\Contracts\Security\ResolvesHostAddresses;
use Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction;
use Capell\SocialFeeds\Actions\UpsertSocialFeedItemsAction;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\Fixtures\StaticSocialFeedHostResolver;
use Capell\SocialFeeds\Tests\TestCase;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(TestCase::class);

beforeEach(function (): void {
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver([
        'example.test' => ['93.184.216.34'],
        'youtube.test' => ['93.184.216.34'],
    ]));
});

it('syncs rss feed items into the cached social feed table', function (): void {
    Http::fake([
        'https://example.test/feed.xml' => Http::response(<<<'XML'
            <?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0">
                <channel>
                    <title>Example Updates</title>
                    <item>
                        <title>First post</title>
                        <link>https://example.test/posts/first</link>
                        <guid>first-post</guid>
                        <description>First post summary</description>
                        <pubDate>Tue, 02 Jun 2026 10:00:00 GMT</pubDate>
                    </item>
                    <item>
                        <title>Second post</title>
                        <link>https://example.test/posts/second</link>
                        <guid>second-post</guid>
                        <description>Second post summary</description>
                        <pubDate>Tue, 02 Jun 2026 11:00:00 GMT</pubDate>
                    </item>
                </channel>
            </rss>
            XML, 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Example Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    $synced = SyncSocialFeedConnectionAction::run($connection, 10);

    expect($synced)->toBe(2)
        ->and($connection->refresh()->last_sync_error)->toBeNull()
        ->and(SocialFeedItem::query()->where('external_id', 'first-post')->exists())->toBeTrue()
        ->and(SocialFeedItem::query()->where('external_id', 'second-post')->exists())->toBeTrue();
});

it('retries a temporarily unavailable rss feed', function (): void {
    config()->set('capell-social-feeds.http.retry_times', 2);
    config()->set('capell-social-feeds.http.retry_delay_ms', 0);

    Http::fake([
        'https://example.test/feed.xml' => Http::sequence()
            ->push('Unavailable', 503)
            ->push(<<<'XML'
                <?xml version="1.0" encoding="UTF-8" ?>
                <rss version="2.0">
                    <channel>
                        <title>Example Updates</title>
                        <item>
                            <title>Recovered post</title>
                            <link>https://example.test/posts/recovered</link>
                            <guid>recovered-post</guid>
                        </item>
                    </channel>
                </rss>
                XML, 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Example Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    expect(SyncSocialFeedConnectionAction::run($connection, 10))->toBe(1);

    Http::assertSentCount(2);
});

it('keeps existing cached items when a provider request fails', function (): void {
    Http::fake([
        'https://example.test/feed.xml' => Http::response('Unavailable', 503),
    ]);

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Example Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    SocialFeedItem::query()->create([
        'connection_id' => $connection->getKey(),
        'provider' => 'rss',
        'external_id' => 'existing',
        'type' => 'link',
        'text' => 'Existing cached post',
        'permalink' => 'https://example.test/posts/existing',
        'published_at' => now(),
    ]);

    $synced = SyncSocialFeedConnectionAction::run($connection, 10);

    expect($synced)->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and(SocialFeedItem::query()->where('external_id', 'existing')->exists())->toBeTrue();
});

it('does not follow rss feed redirects to unchecked targets', function (): void {
    /** @var array<string, mixed>|null $requestOptions */
    $requestOptions = null;

    Http::fake(function (Request $request, array $options) use (&$requestOptions): PromiseInterface {
        $requestOptions = $options;

        return Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']);
    });

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Example Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    $synced = SyncSocialFeedConnectionAction::run($connection, 10);

    expect($synced)->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and($connection->last_sync_error)->toBe(__('capell-social-feeds::package.errors.moved'))
        ->and(data_get($requestOptions, 'allow_redirects'))->toBeFalse()
        ->and(data_get($requestOptions, 'curl.' . CURLOPT_RESOLVE))->toBe(['example.test:443:93.184.216.34']);

    Http::assertSentCount(1);
});

it('strips unsafe rss item links and media urls before caching feed items', function (): void {
    Http::fake([
        'https://example.test/feed.xml' => Http::response(<<<'XML'
            <?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/">
                <channel>
                    <title>Example Updates</title>
                    <item>
                        <title>Unsafe post</title>
                        <link>javascript:alert(1)</link>
                        <guid>unsafe-post</guid>
                        <description>Unsafe post summary</description>
                        <enclosure url="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==" type="image/png" />
                        <media:content url="file:///etc/passwd" />
                        <pubDate>Tue, 02 Jun 2026 10:00:00 GMT</pubDate>
                    </item>
                    <item>
                        <title>Safe post</title>
                        <link>https://example.test/posts/safe</link>
                        <guid>safe-post</guid>
                        <description>Safe post summary</description>
                        <enclosure url="https://example.test/images/safe.jpg" type="image/jpeg" />
                        <pubDate>Tue, 02 Jun 2026 11:00:00 GMT</pubDate>
                    </item>
                </channel>
            </rss>
            XML, 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Example Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    $synced = SyncSocialFeedConnectionAction::run($connection, 10);

    $unsafeItem = SocialFeedItem::query()->where('external_id', 'unsafe-post')->firstOrFail();
    $safeItem = SocialFeedItem::query()->where('external_id', 'safe-post')->firstOrFail();

    expect($synced)->toBe(2)
        ->and($unsafeItem->permalink)->toBeNull()
        ->and($unsafeItem->media_url)->toBeNull()
        ->and($unsafeItem->thumbnail_url)->toBeNull()
        ->and($safeItem->permalink)->toBe('https://example.test/posts/safe')
        ->and($safeItem->media_url)->toBe('https://example.test/images/safe.jpg')
        ->and($safeItem->thumbnail_url)->toBe('https://example.test/images/safe.jpg');
});

it('blocks rss feed urls that target private hosts', function (): void {
    Http::fake();

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Private Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'http://127.0.0.1/feed.xml'],
    ]);

    $synced = SyncSocialFeedConnectionAction::run($connection, 10);

    expect($synced)->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and($connection->last_sync_error)->toBe(__('capell-social-feeds::package.errors.host_not_allowed'));

    Http::assertNothingSent();
});

it('refuses an rss feed whose host resolves to a loopback or metadata address before sending anything', function (string $address): void {
    Http::fake();
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver(['feeds.example.test' => [$address]]));

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Rebound Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://feeds.example.test/feed.xml'],
    ]);

    expect(SyncSocialFeedConnectionAction::run($connection, 10))->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and($connection->last_sync_error)->toBe(__('capell-social-feeds::package.errors.host_not_allowed'));

    Http::assertNothingSent();
})->with(['loopback' => '127.0.0.1', 'cloud metadata' => '169.254.169.254']);

it('fetches an rss feed whose host resolves to a public address on its own port', function (): void {
    /** @var array<string, mixed>|null $requestOptions */
    $requestOptions = null;
    Http::fake(function (Request $request, array $options) use (&$requestOptions): PromiseInterface {
        $requestOptions = $options;

        return Http::response('<rss version="2.0"><channel><item><guid>public-post</guid><title>Public post</title></item></channel></rss>', 200, ['Content-Type' => 'application/rss+xml']);
    });
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver(['feeds.example.test' => ['93.184.216.34']]));

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Public Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://feeds.example.test:8443/feed.xml'],
    ]);

    expect(SyncSocialFeedConnectionAction::run($connection, 10))->toBe(1)
        ->and(data_get($requestOptions, 'curl.' . CURLOPT_RESOLVE))->toBe(['feeds.example.test:8443:93.184.216.34'])
        ->and(data_get($requestOptions, 'proxy'))->toBe('');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://feeds.example.test:8443/feed.xml');
});

it('refuses an rss feed url that carries credentials before sending anything', function (): void {
    Http::fake();
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver(['feeds.example.test' => ['93.184.216.34']]));

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Credentialed Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://reader:secret@feeds.example.test/feed.xml'],
    ]);

    expect(SyncSocialFeedConnectionAction::run($connection, 10))->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error);

    Http::assertNothingSent();
});

it('fetches a private rss feed only when private feed urls are explicitly allowed', function (): void {
    config()->set('capell-social-feeds.allow_private_feed_urls', true);
    Http::fake([
        'http://127.0.0.1/feed.xml' => Http::response('<rss version="2.0"><channel><item><guid>internal-post</guid><title>Internal post</title></item></channel></rss>', 200),
    ]);

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Internal Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'http://127.0.0.1/feed.xml'],
    ]);

    expect(SyncSocialFeedConnectionAction::run($connection, 10))->toBe(1);

    Http::assertSentCount(1);
});

it('syncs configured social providers through feed url credentials', function (): void {
    Http::fake([
        'https://youtube.test/channel.xml' => Http::response(<<<'XML'
            <?xml version="1.0" encoding="UTF-8" ?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <entry>
                    <id>video-1</id>
                    <title>Launch walkthrough</title>
                    <link href="https://youtube.test/watch/video-1" />
                    <published>2026-06-03T09:00:00Z</published>
                    <author><name>Capell TV</name></author>
                </entry>
            </feed>
            XML, 200, ['Content-Type' => 'application/atom+xml']),
    ]);

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'tiktok',
        'name' => 'Capell TV',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://youtube.test/channel.xml'],
    ]);

    $synced = SyncSocialFeedConnectionAction::run($connection, 10);

    expect($synced)->toBe(1)
        ->and($connection->refresh()->last_sync_error)->toBeNull()
        ->and(SocialFeedItem::query()->where('provider', 'tiktok')->where('external_id', 'video-1')->exists())->toBeTrue();
});

it('marks configured social providers as errored when feed url is missing', function (): void {
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'x',
        'name' => 'Capell Social',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => [],
    ]);

    $synced = SyncSocialFeedConnectionAction::run($connection, 10);

    expect($synced)->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and($connection->last_sync_error)->toContain('requires a feed_url credential');
});

it('prunes cached feed items beyond the configured per-connection retention limit', function (): void {
    config()->set('capell-social-feeds.retention_items', 2);

    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Example Updates',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    $synced = UpsertSocialFeedItemsAction::run($connection, [
        socialFeedPost('old-post', 'Old post', 3),
        socialFeedPost('middle-post', 'Middle post', 2),
        socialFeedPost('new-post', 'New post', 1),
    ]);

    expect($synced)->toBe(3)
        ->and(SocialFeedItem::query()->where('connection_id', $connection->getKey())->count())->toBe(2)
        ->and(SocialFeedItem::query()->where('external_id', 'old-post')->exists())->toBeFalse()
        ->and(SocialFeedItem::query()->where('external_id', 'middle-post')->exists())->toBeTrue()
        ->and(SocialFeedItem::query()->where('external_id', 'new-post')->exists())->toBeTrue();
});

it('drops unsafe permalink schemes when upserting provider posts', function (): void {
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss',
        'name' => 'Example Updates',
        'status' => SocialFeedConnectionStatus::Connected,
    ]);

    UpsertSocialFeedItemsAction::run($connection, [
        new SocialFeedPostData(
            externalId: 'unsafe-direct-post',
            type: SocialFeedItemType::Link,
            text: 'Unsafe direct post',
            permalink: 'javascript:alert(1)',
            publishedAt: now()->toImmutable(),
            raw: [],
        ),
    ]);

    expect(SocialFeedItem::query()->where('external_id', 'unsafe-direct-post')->value('permalink'))->toBeNull();
});

function socialFeedPost(string $externalId, string $text, int $daysAgo): SocialFeedPostData
{
    return new SocialFeedPostData(
        externalId: $externalId,
        type: SocialFeedItemType::Link,
        text: $text,
        permalink: "https://example.test/posts/{$externalId}",
        authorName: 'Example Author',
        publishedAt: now()->subDays($daysAgo)->toImmutable(),
        raw: [],
    );
}

it('distinguishes unsuccessful RSS responses from a healthy empty feed', function (string $body, int $httpStatus, bool $succeeds): void {
    Http::preventStrayRequests();
    Http::fake(['https://example.test/feed.xml' => Http::response($body, $httpStatus)]);
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Response test', 'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);
    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($connection);
    expect($result->outcome)->toBe($succeeds ? SocialFeedSyncOutcome::Succeeded : SocialFeedSyncOutcome::Failed)
        ->and($result->count)->toBe(0)
        ->and($connection->refresh()->sync_status)->toBe($succeeds ? 'idle' : 'failed')
        ->and($connection->status)->toBe($succeeds ? SocialFeedConnectionStatus::Connected : SocialFeedConnectionStatus::Error);
})->with([
    'HTTP failure' => ['Unavailable', 503, false],
    'unchecked redirect' => ['', 302, false],
    'invalid XML' => ['<rss', 200, false],
    'unexpected XML' => ['<html><body>Login required</body></html>', 200, false],
    'empty RSS' => ['<rss version="2.0"><channel><title>Empty</title></channel></rss>', 200, true],
    'empty Atom' => ['<feed xmlns="http://www.w3.org/2005/Atom"><title>Empty</title></feed>', 200, true],
]);

it('requires an RSS URL and preserves inactive state even with explicit retry and stale records', function (string $status): void {
    Http::fake();
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Inactive', 'status' => 'connected', 'credentials' => [],
    ]);
    $action = resolve(SyncSocialFeedConnectionAction::class);
    expect($action->sync($connection)->outcome)->toBe(SocialFeedSyncOutcome::Failed);
    expect($connection->refresh()->last_sync_error)->not->toBeNull();

    $connection->update(['status' => 'connected']);
    SocialFeedConnection::query()->whereKey($connection->getKey())->update(['status' => $status]);
    expect($action->sync($connection, retryFailed: true)->outcome)->toBe(SocialFeedSyncOutcome::Skipped)
        ->and($connection->refresh()->status->value)->toBe($status);
    Http::assertNothingSent();
})->with(['disconnected', 'pending']);

it('does not automatically retry an error connection', function (): void {
    Http::fake();
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Failed', 'status' => 'error', 'sync_status' => 'failed', 'credentials' => [],
    ]);
    expect(resolve(SyncSocialFeedConnectionAction::class)->sync($connection)->outcome)->toBe(SocialFeedSyncOutcome::Skipped)
        ->and(SyncSocialFeedConnectionAction::run($connection))->toBe(0)
        ->and($connection->refresh()->sync_status)->toBe('failed');
    Http::assertNothingSent();
});

it('redacts fetch-time and current credentials when they rotate during a failed RSS request', function (SocialFeedConnectionStatus $status, string $oldUrl, string $newUrl): void {
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Rotating credentials', 'status' => $status,
        'credentials' => ['feed_url' => $oldUrl],
    ]);
    config()->set('capell-social-feeds.http.retry_times', 1);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($connection, $oldUrl, $newUrl): never {
        expect($request->url())->toBe($oldUrl);
        SocialFeedConnection::query()->whereKey($connection->getKey())->firstOrFail()->update(['credentials' => ['feed_url' => $newUrl]]);

        throw new RuntimeException('cURL error 28 while requesting ' . $request->url() . '; current URL ' . $newUrl);
    });

    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($connection, retryFailed: $status === SocialFeedConnectionStatus::Error);

    expect($result->outcome)->toBe(SocialFeedSyncOutcome::Failed)
        ->and($result->count)->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and($connection->sync_status)->toBe('failed')
        ->and($connection->credentials)->toBe(['feed_url' => $newUrl])
        ->and($connection->last_sync_error)->toBe('cURL error 28 while requesting [redacted]; current URL [redacted]')
        ->and($connection->last_sync_error)->not->toContain('CREDENTIAL-SENTINEL')->not->toContain('auth=')
        ->and($connection->last_synced_at)->toBeNull()
        ->and($connection->items()->count())->toBe(0);
})->with([SocialFeedConnectionStatus::Connected, SocialFeedConnectionStatus::Error])->with([
    'distinct credentials' => ['https://example.test/feed.xml?auth=OLD-CREDENTIAL-SENTINEL-123456', 'https://example.test/feed.xml?auth=NEW-CREDENTIAL-SENTINEL-654321'],
    'old URL is a prefix of the new URL' => ['https://example.test/feed-sentinel-url', 'https://example.test/feed-sentinel-url?auth=NEW-CREDENTIAL-SENTINEL-654321'],
    'new URL is a prefix of the old URL' => ['https://example.test/feed-sentinel-url?auth=OLD-CREDENTIAL-SENTINEL-123456', 'https://example.test/feed-sentinel-url'],
]);

it('preserves a deliberate disconnect while an upstream request is in flight', function (int $responseStatus): void {
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Disconnecting', 'status' => 'connected',
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);
    Http::fake(function () use ($connection, $responseStatus) {
        SocialFeedConnection::query()->whereKey($connection->getKey())->update(['status' => 'disconnected']);

        return Http::response('<rss version="2.0"><channel><item><guid>too-late</guid></item></channel></rss>', $responseStatus);
    });
    config()->set('capell-social-feeds.http.retry_times', 1);
    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($connection, retryFailed: true);
    expect($result->outcome)->toBe(SocialFeedSyncOutcome::Skipped)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Disconnected)
        ->and($connection->items()->count())->toBe(0);
})->with([200, 403]);

it('preserves a disconnect during item persistence on an explicit Error retry', function (): void {
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Disconnecting retry', 'status' => 'error', 'sync_status' => 'failed',
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);
    Http::preventStrayRequests();
    Http::fake(['https://example.test/feed.xml' => Http::response('<rss version="2.0"><channel><item><guid>persisted-post</guid></item></channel></rss>')]);
    $disconnected = false;
    DB::listen(function (QueryExecuted $query) use ($connection, &$disconnected): void {
        if ($disconnected || ! str_starts_with(strtolower($query->sql), 'insert into') || ! str_contains($query->sql, 'social_feed_items')) {
            return;
        }

        $disconnected = true;
        SocialFeedConnection::query()->whereKey($connection->getKey())->update(['status' => 'disconnected']);
    });

    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($connection, retryFailed: true);
    expect($disconnected)->toBeTrue()
        ->and($result->outcome)->toBe(SocialFeedSyncOutcome::Skipped)
        ->and($result->count)->toBe(0)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Disconnected)
        ->and($connection->sync_status)->toBe('idle')
        ->and($connection->last_synced_at)->toBeNull()
        ->and($connection->last_sync_error)->toBeNull();
});

it('preserves a disconnect made while preparing the failure write on an Error retry', function (): void {
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Disconnecting failure', 'status' => 'error', 'sync_status' => 'failed',
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);
    config()->set('capell-social-feeds.http.retry_times', 1);
    Http::preventStrayRequests();
    Http::fake(['https://example.test/feed.xml' => Http::response('Unavailable', 503)]);
    $disconnected = false;
    DB::connection()->beforeExecuting(function (string $sql, array $bindings) use ($connection, &$disconnected): void {
        if ($disconnected || ! str_starts_with(strtolower($sql), 'update') || ! str_contains($sql, 'social_feed_connections') || ! in_array('failed', $bindings, true)) {
            return;
        }

        $disconnected = true;
        SocialFeedConnection::query()->whereKey($connection->getKey())->update(['status' => 'disconnected']);
    });

    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($connection, retryFailed: true);
    expect($disconnected)->toBeTrue()
        ->and($result->outcome)->toBe(SocialFeedSyncOutcome::Skipped)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Disconnected)
        ->and($connection->sync_status)->toBe('idle')
        ->and($connection->last_sync_error)->toBeNull()
        ->and($connection->last_synced_at)->toBeNull();
});
