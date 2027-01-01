<?php

declare(strict_types=1);

use Capell\BlockLibrary\Support\BlockRegistry;
use Capell\Core\Data\VendorAssetData;
use Capell\Core\Enums\ContentStructure;
use Capell\Core\Enums\VendorAssetEnum;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\Translation;
use Capell\Frontend\Contracts\FrontendContextReader;
use Capell\Frontend\Data\FrontendRenderContextData;
use Capell\Frontend\Events\FrontendRenderPreparing;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Blocks\SocialFeedBlockRenderer;
use Capell\SocialFeeds\Data\SocialFeedRenderData;
use Capell\SocialFeeds\Data\SocialFeedRenderItemData;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedLayout;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\TestCase;
use Capell\Tests\Support\LaravelDefaultCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(TestCase::class);

it('registers a safe premium social feed block definition', function (): void {
    $definition = resolve(BlockRegistry::class)->getOrFail('social-feed');

    expect($definition->safeForPublicOutput)->toBeTrue()
        ->and($definition->variantKeys())->toBe(['list', 'grid']);
});

it('indexes cached feed items for public render lookups', function (): void {
    expect(Schema::hasIndex('social_feed_items', 'social_feed_items_connection_published_idx'))->toBeTrue();
});

it('renders cached items without leaking private connection details or raw html', function (): void {
    $site = Site::factory()->create();
    app()->instance(FrontendContextReader::class, Mockery::mock(FrontendContextReader::class, ['site' => $site]));

    $connection = SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(),
        'provider' => 'rss',
        'name' => 'Private Feed Name',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml', 'api_key' => 'secret-token'],
    ]);

    SocialFeedItem::query()->create([
        'connection_id' => $connection->getKey(),
        'provider' => 'rss',
        'external_id' => 'public-post',
        'type' => 'link',
        'text' => '<script>alert("x")</script> Launch update',
        'permalink' => 'https://example.test/posts/public-post',
        'author_name' => 'Example Author',
        'published_at' => now(),
    ]);

    $definition = resolve(BlockRegistry::class)->getOrFail('social-feed');
    $html = (new SocialFeedBlockRenderer)->render($definition, [
        'connection_id' => $connection->getKey(),
        'layout' => 'list',
        'limit' => 3,
    ])->toHtml();

    expect($html)->toContain('capell-social-feed--list')
        ->and($html)->toContain('Launch update')
        ->and($html)->toContain('Example Author')
        ->and($html)->not->toContain('secret-token')
        ->and($html)->not->toContain('connection_id')
        ->and($html)->not->toContain('<script>alert("x")</script>');
});

it('draws the feed of a page without reading the database', function (): void {
    config()->set('capell-social-feeds.render_cache_ttl_seconds', 0);
    $site = Site::factory()->create();
    $page = Page::factory()->create(['site_id' => $site->getKey(), 'content_structure_override' => ContentStructure::Blocks->value]);
    $block = ['connection_id' => null, 'layout' => 'list', 'limit' => 3];
    $page->setRelation('translation', new Translation()->setRawAttributes(['translatable_id' => $page->getKey(), 'content' => json_encode([['type' => 'social-feed', 'data' => $block]])]));
    $context = Mockery::mock(FrontendContextReader::class, ['site' => $site]);
    app()->instance(FrontendContextReader::class, $context);
    $connection = SocialFeedConnection::query()->create(['site_id' => $site->getKey(), 'provider' => 'rss', 'name' => 'News', 'status' => SocialFeedConnectionStatus::Connected]);
    SocialFeedItem::query()->create(['connection_id' => $connection->getKey(), 'provider' => 'rss', 'external_id' => 'a', 'type' => 'link', 'text' => 'Ready beforehand', 'published_at' => now()]);

    event(new FrontendRenderPreparing($context, new FrontendRenderContextData($page, $site, null, null, null)));
    DB::enableQueryLog();
    $html = resolve(SocialFeedBlockRenderer::class)->render(resolve(BlockRegistry::class)->getOrFail('social-feed'), $block)->toHtml();

    expect($html)->toContain('Ready beforehand')->and(DB::getQueryLog())->toBe([]);
});

it('fetches render data within a bounded query budget', function (): void {
    $site = Site::factory()->create();
    $connection = SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(),
        'provider' => 'rss',
        'name' => 'Campaign Feed',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    foreach (range(1, 5) as $postNumber) {
        SocialFeedItem::query()->create([
            'connection_id' => $connection->getKey(),
            'provider' => 'rss',
            'external_id' => "budget-post-{$postNumber}",
            'type' => 'link',
            'text' => "Budget post {$postNumber}",
            'permalink' => "https://example.test/posts/budget-{$postNumber}",
            'author_name' => 'Example Author',
            'published_at' => now()->subMinutes($postNumber),
        ]);
    }

    $queryCount = 0;
    DB::listen(static function () use (&$queryCount): void {
        $queryCount++;
    });

    $renderData = FetchSocialFeedRenderDataAction::run(SocialFeedWidgetConfigData::fromState([
        'connection_id' => $connection->getKey(),
        'layout' => 'grid',
        'limit' => 3,
    ], siteId: (int) $site->getKey()));
    $items = $renderData->items;

    expect($queryCount)->toBeLessThanOrEqual(2)
        ->and($items)->toHaveCount(3);
});

it('caches public render data for repeated widget renders', function (): void {
    config()->set('capell-social-feeds.render_cache_ttl_seconds', 300);
    $site = Site::factory()->create();

    $connection = SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(),
        'provider' => 'rss',
        'name' => 'Cached Feed',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);

    SocialFeedItem::query()->create([
        'connection_id' => $connection->getKey(),
        'provider' => 'rss',
        'external_id' => 'cached-post',
        'type' => 'link',
        'text' => 'Cached post',
        'permalink' => 'https://example.test/posts/cached',
        'author_name' => 'Example Author',
        'published_at' => now(),
    ]);

    $config = SocialFeedWidgetConfigData::fromState([
        'connection_id' => $connection->getKey(),
        'layout' => 'grid',
        'limit' => 3,
    ], siteId: (int) $site->getKey());

    $queryCount = 0;
    DB::listen(static function () use (&$queryCount): void {
        $queryCount++;
    });

    $firstRender = FetchSocialFeedRenderDataAction::run($config);
    $secondRender = FetchSocialFeedRenderDataAction::run($config);

    expect($queryCount)->toBe(1)
        ->and($firstRender->items)->toHaveCount(1)
        ->and($secondRender->items)->toHaveCount(1)
        ->and($secondRender->items[0]->text)->toBe('Cached post');
});

it('scopes render items and cache identity to the trusted site', function (): void {
    config()->set('capell-social-feeds.render_cache_ttl_seconds', 300);
    $site = Site::factory()->create();
    $otherSite = Site::factory()->create();

    foreach ([[$site, 'Visible post'], [$otherSite, 'Other tenant post']] as [$owner, $text]) {
        $connection = SocialFeedConnection::query()->create([
            'site_id' => $owner->getKey(),
            'provider' => 'rss',
            'name' => $text,
            'status' => SocialFeedConnectionStatus::Connected,
            'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
        ]);
        SocialFeedItem::query()->create([
            'connection_id' => $connection->getKey(),
            'provider' => 'rss',
            'external_id' => str($text)->slug()->toString(),
            'type' => 'link',
            'text' => $text,
            'permalink' => 'https://example.test/post',
            'published_at' => now(),
        ]);
    }

    $state = ['layout' => 'list', 'limit' => 10];
    $siteFeed = FetchSocialFeedRenderDataAction::run(SocialFeedWidgetConfigData::fromState($state, (int) $site->getKey()));
    $otherSiteFeed = FetchSocialFeedRenderDataAction::run(SocialFeedWidgetConfigData::fromState($state, (int) $otherSite->getKey()));

    expect(collect($siteFeed->items)->pluck('text')->all())->toBe(['Visible post'])
        ->and(collect($otherSiteFeed->items)->pluck('text')->all())->toBe(['Other tenant post']);
});

it('renders prepared social feed data in Blade without database queries', function (): void {
    $renderData = new SocialFeedRenderData(
        config: SocialFeedWidgetConfigData::fromState([
            'layout' => 'list',
            'limit' => 1,
        ], siteId: 10),
        items: [
            new SocialFeedRenderItemData(
                provider: 'rss',
                type: 'image',
                text: 'Prepared post',
                permalink: 'https://example.test/posts/prepared',
                mediaUrl: 'https://example.test/images/prepared.jpg',
                thumbnailUrl: null,
                authorName: 'Prepared Author',
                authorAvatarUrl: null,
                publishedAt: now()->toImmutable(),
            ),
        ],
    );

    $queryCount = 0;
    DB::listen(static function () use (&$queryCount): void {
        $queryCount++;
    });

    $html = view('capell-social-feeds::blocks.social-feed', ['feed' => $renderData])->render();

    expect($queryCount)->toBe(0)
        ->and($html)->toContain('Prepared post')
        ->and($html)->toContain('Prepared Author');
});

it('derives social feed media alt text when captions are hidden', function (): void {
    $renderData = new SocialFeedRenderData(
        config: SocialFeedWidgetConfigData::fromState([
            'layout' => 'list',
            'limit' => 1,
            'show_caption' => false,
        ], siteId: 10),
        items: [
            new SocialFeedRenderItemData(
                provider: 'rss',
                type: 'image',
                text: 'Image-focused launch',
                permalink: 'https://example.test/posts/image-focused',
                mediaUrl: 'https://example.test/images/image-focused.jpg',
                thumbnailUrl: null,
                authorName: 'Example Author',
                authorAvatarUrl: null,
                publishedAt: now()->toImmutable(),
            ),
        ],
    );

    $html = view('capell-social-feeds::blocks.social-feed', ['feed' => $renderData])->render();

    expect($html)->toContain('aria-label="Image-focused launch"')
        ->and($html)->not->toContain('capell-social-feed__caption');
});

it('keeps social feed media decorative when configured', function (): void {
    $renderData = new SocialFeedRenderData(
        config: SocialFeedWidgetConfigData::fromState([
            'layout' => 'grid',
            'limit' => 1,
            'media_alt_strategy' => 'decorative',
        ], siteId: 10),
        items: [
            new SocialFeedRenderItemData(
                provider: 'rss',
                type: 'image',
                text: 'Decorative repeat',
                permalink: 'https://example.test/posts/decorative-repeat',
                mediaUrl: 'https://example.test/images/decorative-repeat.jpg',
                thumbnailUrl: null,
                authorName: 'Example Author',
                authorAvatarUrl: null,
                publishedAt: now()->toImmutable(),
            ),
        ],
    );

    $html = view('capell-social-feeds::blocks.social-feed', ['feed' => $renderData])->render();

    expect($html)->not->toContain('aria-label=');
});

it('shows the feed again from a cache that keeps no objects', function (): void {
    LaravelDefaultCache::use();
    $site = Site::factory()->create();
    $connection = SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(),
        'provider' => 'rss',
        'name' => 'Feed',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);
    SocialFeedItem::query()->create([
        'connection_id' => $connection->getKey(),
        'provider' => 'rss',
        'external_id' => 'post',
        'type' => 'link',
        'text' => 'A post',
        'permalink' => 'https://example.test/post',
        'author_name' => 'Example Author',
        'published_at' => now()->startOfSecond(),
    ]);
    $config = SocialFeedWidgetConfigData::fromState(['layout' => 'list', 'limit' => 3], siteId: (int) $site->getKey());

    $first = FetchSocialFeedRenderDataAction::run($config);
    SocialFeedItem::query()->delete();

    expect($first->items)->toHaveCount(1)
        ->and(FetchSocialFeedRenderDataAction::run($config))->toEqual($first);
});

it('brings styles for each layout it offers and for every part of a post', function (): void {
    // Outcome: a visitor sees every offered layout and part of a post styled
    $styles = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/css/social-feed.css');
    $registered = CapellCore::getVendorAssetsForType(VendorAssetEnum::TailwindImport)->contains(static fn (VendorAssetData $asset): bool => $asset->value === 'resources/css/social-feed.css' && $asset->packageName === 'capell-app/social-feeds');

    expect($registered)->toBeTrue();

    foreach (SocialFeedLayout::cases() as $layout) {
        expect($styles)->toMatch('/\.capell-social-feed--' . $layout->value . '\s/');
    }

    foreach (['items', 'item', 'author', 'caption', 'date', 'link', 'media'] as $part) {
        expect($styles)->toContain('.capell-social-feed__' . $part);
    }
});
