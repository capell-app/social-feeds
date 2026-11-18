<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Actions\HideSocialFeedItemAction;
use Capell\SocialFeeds\Actions\PinSocialFeedItemAction;
use Capell\SocialFeeds\Actions\UpsertSocialFeedItemsAction;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Support\Facades\Cache;

uses(TestCase::class);

/** @param array<string, mixed> $attributes */
function moderatedConnection(Site $site, array $attributes = []): SocialFeedConnection
{
    return SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(),
        'provider' => 'rss',
        'name' => 'News',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
        ...$attributes,
    ]);
}

function moderatedItem(SocialFeedConnection $connection, string $id, string $text, int $daysAgo): SocialFeedItem
{
    return SocialFeedItem::query()->create([
        'connection_id' => $connection->getKey(),
        'provider' => 'rss',
        'external_id' => $id,
        'type' => 'text',
        'text' => $text,
        'published_at' => now()->subDays($daysAgo),
    ]);
}

/** @return list<string> */
function renderedTexts(Site $site, SocialFeedConnection $connection, int $limit = 10): array
{
    Cache::flush();

    $data = FetchSocialFeedRenderDataAction::run(SocialFeedWidgetConfigData::fromState(['connection_id' => $connection->getKey(), 'limit' => $limit], $site->id));

    return array_values(array_map(
        static fn (mixed $item): string => is_string($item->text) ? $item->text : '',
        $data->items,
    ));
}

it('keeps hidden posts off the page and shows them again when unhidden', function (): void {
    $site = Site::factory()->create();
    $connection = moderatedConnection($site);
    moderatedItem($connection, 'a', 'Keep me', 1);
    $hidden = moderatedItem($connection, 'b', 'Hide me', 0);

    HideSocialFeedItemAction::run($hidden);
    expect(renderedTexts($site, $connection))->toBe(['Keep me']);

    HideSocialFeedItemAction::run($hidden, false);
    expect(renderedTexts($site, $connection))->toBe(['Hide me', 'Keep me']);
});

it('puts pinned posts first, newest pin first, and still honours the limit', function (): void {
    $site = Site::factory()->create();
    $connection = moderatedConnection($site);
    moderatedItem($connection, 'new', 'Newest', 0);
    $old = moderatedItem($connection, 'old', 'Old but pinned', 30);
    $older = moderatedItem($connection, 'older', 'Older and pinned later', 60);

    PinSocialFeedItemAction::run($old);
    $this->travel(1)->minute();
    PinSocialFeedItemAction::run($older);

    expect(renderedTexts($site, $connection))->toBe(['Older and pinned later', 'Old but pinned', 'Newest'])
        ->and(renderedTexts($site, $connection, 2))->toBe(['Older and pinned later', 'Old but pinned']);

    PinSocialFeedItemAction::run($older, false);
    expect(renderedTexts($site, $connection))->toBe(['Old but pinned', 'Newest', 'Older and pinned later']);
});

it('drops posts containing a blocked word, ignoring case, and fills the limit from what remains', function (): void {
    $site = Site::factory()->create();
    $connection = moderatedConnection($site, ['blocked_words' => ['giveaway', ' Spam link ']]);
    moderatedItem($connection, 'a', 'Enter our GIVEAWAY now', 0);
    moderatedItem($connection, 'b', 'Click this spam LINK', 1);
    moderatedItem($connection, 'c', 'Real news', 2);
    moderatedItem($connection, 'd', 'More real news', 3);

    expect(renderedTexts($site, $connection, 2))->toBe(['Real news', 'More real news'])
        ->and(renderedTexts($site, $connection))->not->toContain('Enter our GIVEAWAY now');

    $connection->forceFill(['blocked_words' => []])->save();
    expect(renderedTexts($site, $connection))->toContain('Enter our GIVEAWAY now');
});

it('applies a connection\'s blocked words only to that connection', function (): void {
    $site = Site::factory()->create();
    $strict = moderatedConnection($site, ['blocked_words' => ['offer'], 'name' => 'Strict']);
    $open = moderatedConnection($site, ['name' => 'Open']);
    moderatedItem($strict, 's', 'Special offer', 0);
    moderatedItem($open, 'o', 'Special offer', 0);

    Cache::flush();
    $all = FetchSocialFeedRenderDataAction::run(SocialFeedWidgetConfigData::fromState(['limit' => 10], (int) $site->getKey()))->items;

    expect($all)->toHaveCount(1);
});

it('keeps hidden and pinned choices when the same post is synced again', function (): void {
    $site = Site::factory()->create();
    $connection = moderatedConnection($site);
    $post = new SocialFeedPostData(externalId: 'same', type: SocialFeedItemType::Text, text: 'First text');
    UpsertSocialFeedItemsAction::run($connection, [$post]);
    $item = SocialFeedItem::query()->sole();
    HideSocialFeedItemAction::run($item);
    PinSocialFeedItemAction::run($item);

    UpsertSocialFeedItemsAction::run($connection, [new SocialFeedPostData(externalId: 'same', type: SocialFeedItemType::Text, text: 'Edited text')]);

    $item->refresh();

    expect($item->text)->toBe('Edited text')
        ->and($item->hidden_at)->not->toBeNull()
        ->and($item->pinned_at)->not->toBeNull();
});
