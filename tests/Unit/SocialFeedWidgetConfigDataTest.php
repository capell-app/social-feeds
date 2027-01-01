<?php

declare(strict_types=1);

use Capell\SocialFeeds\Data\SocialFeedRenderItemData;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Enums\SocialFeedLayout;
use Capell\SocialFeeds\Tests\TestCase;

uses(TestCase::class);

it('normalises editor state into bounded widget config', function (): void {
    config()->set('capell-social-feeds.max_limit', 24);

    $config = SocialFeedWidgetConfigData::fromState([
        'connection_id' => '9',
        'provider' => 'youtube',
        'layout' => 'list',
        'limit' => 500,
        'columns' => 99,
        'show_caption' => false,
        'media_alt_strategy' => 'caption',
        'empty_state' => 'message',
    ], siteId: 10);

    expect($config->connectionId)->toBe(9)
        ->and($config->provider)->toBe('youtube')
        ->and($config->layout)->toBe(SocialFeedLayout::List)
        ->and($config->limit)->toBe(24)
        ->and($config->columns)->toBe(6)
        ->and($config->showCaption)->toBeFalse()
        ->and($config->mediaAltStrategy)->toBe('caption')
        ->and($config->emptyState)->toBe('message');
});

it('shows a stored layout that is no longer offered as a grid', function (mixed $stored): void {
    expect(SocialFeedWidgetConfigData::fromState(['layout' => $stored], siteId: 10)->layout)->toBe(SocialFeedLayout::Grid);
})->with(['slideshow', 'carousel', 'paginated', null]);

it('describes a picture in the language of the page', function (): void {
    app()->setLocale('de');
    $config = SocialFeedWidgetConfigData::fromState(['show_caption' => false], siteId: 10);
    $item = static fn (?string $author): SocialFeedRenderItemData => new SocialFeedRenderItemData(provider: 'rss', type: 'image', text: null, permalink: null, mediaUrl: 'https://example.test/a.jpg', thumbnailUrl: null, authorName: $author, authorAvatarUrl: null, publishedAt: null);

    expect($config->mediaAltText($item('Jörg Müller')))->toBe('Bild oder Video von Jörg Müller')
        ->and($config->mediaAltText($item(null)))->toBe('Bild oder Video im Originalbeitrag');
});
