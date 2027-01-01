<?php

declare(strict_types=1);

use Capell\Core\Contracts\Security\ResolvesHostAddresses;
use Capell\Core\Models\Site;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction;
use Capell\SocialFeeds\Actions\UpsertSocialFeedItemsAction;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\Fixtures\StaticSocialFeedHostResolver;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Support\Facades\Http;

uses(TestCase::class);

beforeEach(function (): void {
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver([
        'example.test' => ['93.184.216.34'],
    ]));
});

it('rejects oversized feeds even without a truthful content length', function (?string $length): void {
    config()->set('capell-social-feeds.max_response_bytes', 128);
    $body = '<rss version="2.0"><channel><item><guid>large</guid><title>' . str_repeat('x', 128) . '</title></item></channel></rss>';
    Http::fake(['https://example.test/feed' => Http::response($body, 200, $length === null ? [] : ['Content-Length' => $length])]);
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Large feed', 'status' => 'connected',
        'credentials' => ['feed_url' => 'https://example.test/feed'],
    ]);

    expect(SyncSocialFeedConnectionAction::make()->sync($connection)->outcome)->toBe(SocialFeedSyncOutcome::Failed)
        ->and(SocialFeedItem::query()->count())->toBe(0)
        ->and($connection->refresh()->last_sync_error)->toBe(__('capell-social-feeds::package.errors.too_large'));
})->with(['missing length' => [null], 'lying length' => ['1'], 'declared length' => ['10000']]);

it('rejects unsafe URLs in every media field at the persistence boundary', function (string $url): void {
    $connection = SocialFeedConnection::query()->create(['provider' => 'rss', 'name' => 'Unsafe media', 'status' => 'connected']);
    UpsertSocialFeedItemsAction::run($connection, [new SocialFeedPostData(
        externalId: 'unsafe',
        type: SocialFeedItemType::Image,
        mediaUrl: $url,
        thumbnailUrl: $url,
        authorAvatarUrl: $url,
    )]);

    $item = SocialFeedItem::query()->sole();
    expect($item->media_url)->toBeNull()->and($item->thumbnail_url)->toBeNull()->and($item->author_avatar_url)->toBeNull();
})->with(['javascript:alert(1)', 'data:image/svg+xml,<svg/>', '//example.test/image.jpg', 'https:///image.jpg']);

it('invalidates all render variants for the synced site after persistence', function (): void {
    config()->set('capell-social-feeds.render_cache_ttl_seconds', 300);
    $site = Site::factory()->create();
    $connection = SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(), 'provider' => 'rss', 'name' => 'Fresh feed', 'status' => 'connected',
    ]);
    $config = SocialFeedWidgetConfigData::fromState([], siteId: (int) $site->getKey());
    expect(FetchSocialFeedRenderDataAction::run($config)->items)->toBe([]);

    UpsertSocialFeedItemsAction::run($connection, [new SocialFeedPostData(
        externalId: 'fresh',
        type: SocialFeedItemType::Link,
        text: 'Fresh post',
    )]);

    expect(FetchSocialFeedRenderDataAction::run($config)->items)->toHaveCount(1);
});

it('renders external media as a placeholder without contacting its host', function (): void {
    $site = Site::factory()->create();
    $connection = SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(), 'provider' => 'rss', 'name' => 'Media feed', 'status' => 'connected',
    ]);
    UpsertSocialFeedItemsAction::run($connection, [new SocialFeedPostData(
        externalId: 'media',
        type: SocialFeedItemType::Image,
        text: 'Photo',
        permalink: 'https://third-party.test/post',
        mediaUrl: 'https://third-party.test/photo.jpg',
        thumbnailUrl: 'https://third-party.test/thumbnail.jpg',
    )]);
    $feed = FetchSocialFeedRenderDataAction::run(SocialFeedWidgetConfigData::fromState([], siteId: (int) $site->getKey()));
    $html = view('capell-social-feeds::blocks.social-feed', ['feed' => $feed])->render();

    expect($html)->not->toContain('<img')->not->toContain('src="https://third-party.test')->not->toContain('data-src="https://third-party.test')
        ->and($html)->toContain('capell-social-feed__media-placeholder', 'href="https://third-party.test/post"');
});

it('accepts a healthy feed within the byte limit', function (): void {
    $body = '<rss version="2.0"><channel><item><guid>small</guid><title>Small</title></item></channel></rss>';
    config()->set('capell-social-feeds.max_response_bytes', strlen($body));
    Http::fake(['https://example.test/feed' => Http::response($body)]);
    $connection = SocialFeedConnection::query()->create([
        'provider' => 'rss', 'name' => 'Small feed', 'status' => 'connected',
        'credentials' => ['feed_url' => 'https://example.test/feed'],
    ]);
    expect(SyncSocialFeedConnectionAction::make()->sync($connection)->outcome)->toBe(SocialFeedSyncOutcome::Succeeded)
        ->and(SocialFeedItem::query()->count())->toBe(1);
});
