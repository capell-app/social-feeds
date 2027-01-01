<?php

declare(strict_types=1);

use Capell\Core\Contracts\Security\ResolvesHostAddresses;
use Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\Fixtures\StaticSocialFeedHostResolver;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

uses(TestCase::class);

beforeEach(function (): void {
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver(['example.test' => ['93.184.216.34']]));
});

function unusualFeed(string $items, string $address = 'https://example.test/feed.xml'): SocialFeedConnection
{
    Http::fake(['https://example.test/*' => static fn () => Http::response('<rss version="2.0"><channel><title>News</title>' . $items . '</channel></rss>')]);

    return SocialFeedConnection::query()->create(['provider' => 'rss', 'name' => 'News', 'status' => 'connected', 'credentials' => ['feed_url' => $address]]);
}

it('knows a post without ID and address again at the next fetch', function (): void {
    $connection = unusualFeed('<item><title>Open day</title><pubDate>Tue, 02 Jun 2026 10:00:00 GMT</pubDate></item><item><title>Closed</title></item>');

    expect(SyncSocialFeedConnectionAction::run($connection, 10))->toBe(2)
        ->and(SyncSocialFeedConnectionAction::run($connection->refresh(), 10))->toBe(2)
        ->and(SocialFeedItem::query()->orderBy('text')->pluck('text')->all())->toBe(['Closed', 'Open day']);
});

it('saves a post with a very long ID and author, and one that the feed names twice', function (): void {
    $long = '<item><guid>' . str_repeat('g', 300) . '</guid><title>Long</title><author>' . str_repeat('ä', 300) . '</author></item>';
    $connection = unusualFeed($long . $long . '<item><guid>short</guid><title>Short</title></item>');

    SyncSocialFeedConnectionAction::run($connection, 10);

    $post = SocialFeedItem::query()->where('text', 'Long')->sole();
    expect(mb_strlen($post->external_id))->toBeLessThanOrEqual(255)
        ->and(mb_strlen((string) $post->author_name))->toBe(255)
        ->and(SocialFeedItem::query()->where('external_id', 'short')->exists())->toBeTrue();
});

it('takes a picture for a picture and leaves a sound file out', function (): void {
    $connection = unusualFeed(
        '<item><guid>episode</guid><title>Episode</title><enclosure url="https://example.test/a.mp3" type="audio/mpeg" length="1"/></item>'
        . '<item><guid>photo</guid><title>Photo</title><enclosure url="https://example.test/a.mp3" type="audio/mpeg" length="1"/><enclosure url="https://example.test/a.jpg" type="image/jpeg" length="1"/></item>',
    );

    SyncSocialFeedConnectionAction::run($connection, 10);

    expect(SocialFeedItem::query()->pluck('media_url', 'external_id')->all())->toBe(['episode' => null, 'photo' => 'https://example.test/a.jpg']);
});

it('reports a feed that cannot be reached without its address', function (): void {
    Exceptions::fake();
    config()->set('capell-social-feeds.http.retry_times', 1);
    Http::fake(static fn () => throw new ConnectionException('cURL error 28 for https://example.test/feed.xml?key=private-key-1'));
    $connection = SocialFeedConnection::query()->create(['provider' => 'rss', 'name' => 'News', 'status' => 'connected', 'credentials' => ['feed_url' => 'https://example.test/feed.xml?key=private-key-1']]);

    SyncSocialFeedConnectionAction::run($connection, 10);

    expect($connection->refresh()->last_sync_error)->toBe(__('capell-social-feeds::package.errors.unreachable'));
    Exceptions::assertReported(static fn (RuntimeException $exception): bool => ! str_contains((string) $exception, 'private-key-1'));
});
