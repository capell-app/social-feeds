<?php

declare(strict_types=1);

use Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Support\SocialFeedProviderRegistry;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

uses(TestCase::class);

/** @param array<string, mixed> $credentials */
function nativeConnection(string $provider, array $credentials): SocialFeedConnection
{
    return SocialFeedConnection::query()->create([
        'provider' => $provider,
        'name' => ucfirst($provider) . ' feed',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => $credentials,
    ]);
}

it("reads an account's own posts from Bluesky, skipping reposts", function (): void {
    Http::fake([
        'https://public.api.bsky.app/*' => Http::response(['feed' => [
            ['post' => [
                'uri' => 'at://did:plc:abc/app.bsky.feed.post/3kown',
                'author' => ['handle' => 'studio.bsky.social', 'displayName' => 'Studio', 'avatar' => 'https://cdn.example.test/a.jpg'],
                'record' => ['text' => 'Our own post', 'createdAt' => '2026-11-01T10:00:00Z'],
                'embed' => ['images' => [['thumb' => 'https://cdn.example.test/t.jpg', 'fullsize' => 'https://cdn.example.test/f.jpg']]],
            ]],
            ['post' => [
                'uri' => 'at://did:plc:xyz/app.bsky.feed.post/3krepost',
                'author' => ['handle' => 'other.bsky.social'],
                'record' => ['text' => 'Someone else', 'createdAt' => '2026-11-02T10:00:00Z'],
            ], 'reason' => ['$type' => 'app.bsky.feed.defs#reasonRepost']],
        ]]),
    ]);

    $connection = nativeConnection('bluesky', ['handle' => '@studio.bsky.social']);

    expect(SyncSocialFeedConnectionAction::run($connection))->toBe(1);

    $item = SocialFeedItem::query()->sole();

    expect($item->text)->toBe('Our own post')
        ->and($item->permalink)->toBe('https://bsky.app/profile/studio.bsky.social/post/3kown')
        ->and($item->type)->toBe('image')
        ->and($item->thumbnail_url)->toBe('https://cdn.example.test/t.jpg')
        ->and($item->author_name)->toBe('Studio');

    Http::assertSent(static fn ($request): bool => str_contains($request->url(), 'actor=studio.bsky.social'));
});

it("reads a channel's uploads from YouTube with the key in a header, never the address", function (): void {
    Http::fake([
        'https://www.googleapis.com/youtube/v3/playlistItems*' => Http::response(['items' => [[
            'snippet' => [
                'title' => 'New video',
                'channelTitle' => 'Studio',
                'publishedAt' => '2026-11-03T09:00:00Z',
                'resourceId' => ['videoId' => 'abc123XYZ'],
                'thumbnails' => ['high' => ['url' => 'https://i.ytimg.example.test/high.jpg']],
            ],
        ]]]),
    ]);

    $connection = nativeConnection('youtube', ['api_key' => 'AIzaSecretKey123', 'channel_id' => 'UCabcdefghij1234567890']);

    expect(SyncSocialFeedConnectionAction::run($connection))->toBe(1);

    $item = SocialFeedItem::query()->sole();

    expect($item->type)->toBe('video')
        ->and($item->permalink)->toBe('https://www.youtube.com/watch?v=abc123XYZ')
        ->and($item->thumbnail_url)->toBe('https://i.ytimg.example.test/high.jpg');

    Http::assertSent(static fn ($request): bool => str_contains($request->url(), 'playlistId=UUabcdefghij1234567890')
        && ! str_contains($request->url(), 'AIzaSecretKey123')
        && $request->header('x-goog-api-key') === ['AIzaSecretKey123']);
});

it('asks for the YouTube key to be replaced when YouTube rejects it, but not when the quota is spent', function (): void {
    $rejected = nativeConnection('youtube', ['api_key' => 'AIzaBadKey123456', 'channel_id' => 'UCabcdefghij1234567890']);
    Http::fake(['https://www.googleapis.com/*' => Http::sequence()
        ->push(['error' => ['code' => 400, 'errors' => [['reason' => 'keyInvalid']]]], 400)
        ->push(['error' => ['code' => 403, 'errors' => [['reason' => 'quotaExceeded']]]], 403)]);

    expect(SyncSocialFeedConnectionAction::run($rejected))->toBe(0)
        ->and($rejected->refresh()->needsReconnect())->toBeTrue();

    $throttled = nativeConnection('youtube', ['api_key' => 'AIzaGoodKey12345', 'channel_id' => 'UCabcdefghij1234567891']);
    $throttled->forceFill(['name' => 'Second'])->save();

    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($throttled);

    expect($result->outcome)->toBe(SocialFeedSyncOutcome::Failed)
        ->and($throttled->refresh()->needsReconnect())->toBeFalse();
});

it("reads an Instagram account's media with its access token", function (): void {
    Http::fake([
        'https://graph.instagram.com/refresh_access_token*' => Http::response(['access_token' => 'IGrefreshedToken0001', 'token_type' => 'bearer', 'expires_in' => 5184000]),
        'https://graph.instagram.com/me/media*' => Http::response(['data' => [
            ['id' => '1789', 'caption' => 'A photo', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.example.test/p.jpg', 'permalink' => 'https://www.instagram.com/p/abc/', 'timestamp' => '2026-11-04T08:00:00+0000', 'username' => 'studio'],
            ['id' => '1790', 'caption' => 'A reel', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.example.test/v.mp4', 'thumbnail_url' => 'https://cdn.example.test/v.jpg', 'permalink' => 'https://www.instagram.com/reel/def/', 'timestamp' => '2026-11-05T08:00:00+0000', 'username' => 'studio'],
        ]]),
    ]);

    $connection = nativeConnection('instagram', ['access_token' => 'IGoriginalToken0001']);

    expect(SyncSocialFeedConnectionAction::run($connection))->toBe(2);

    $video = SocialFeedItem::query()->where('external_id', '1790')->sole();

    expect($video->type)->toBe('video')
        ->and($video->media_url)->toBe('https://cdn.example.test/v.jpg');
});

it('keeps networks without a public API on an RSS address and drops fields that did nothing', function (string $provider): void {
    $driver = resolve(SocialFeedProviderRegistry::class)->getOrFail($provider);

    expect(array_keys($driver->credentialSchema()))->toBe(['feed_url'])
        ->and($driver->credentialSchema()['feed_url'])->toHaveKey('required', true)
        ->and($driver->label())->toContain('RSS address');
})->with(['facebook', 'linkedin', 'tiktok', 'x']);

it('requires the credentials each native provider reads', function (string $provider, array $credentials): void {
    $connection = nativeConnection($provider, $credentials);

    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($connection);

    expect($result->outcome)->toBe(SocialFeedSyncOutcome::Failed)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and($connection->last_sync_error)->not->toBeEmpty();
})->with([
    'bluesky handle' => ['bluesky', []],
    'youtube channel' => ['youtube', ['api_key' => 'AIzaKey1234567890']],
    'instagram token' => ['instagram', []],
]);

it('keeps the access token out of the error log when Instagram cannot be reached', function (): void {
    config()->set('capell-social-feeds.http.retry_times', 1);
    Exceptions::fake();
    Http::fake(['https://graph.instagram.com/*' => Http::failedConnection(
        'cURL error 28: Operation timed out for https://graph.instagram.com/me/media?access_token=IGsecretToken00001',
    )]);
    $connection = nativeConnection('instagram', ['access_token' => 'IGsecretToken00001']);

    expect(resolve(SyncSocialFeedConnectionAction::class)->sync($connection)->outcome)->toBe(SocialFeedSyncOutcome::Failed)
        ->and(Exceptions::reported())->not->toBeEmpty();

    foreach (Exceptions::reported() as $reported) {
        expect((string) $reported)->not->toContain('IGsecretToken00001');
    }
});
