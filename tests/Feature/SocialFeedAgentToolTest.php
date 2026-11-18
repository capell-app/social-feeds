<?php

declare(strict_types=1);

use Capell\BlockLibrary\Data\BlockDefinitionData;
use Capell\BlockLibrary\Support\BlockRegistry;
use Capell\Core\Models\Site;
use Capell\Core\Support\Agent\AgentToolDefinitionNormalizer;
use Capell\Core\Support\Security\PublicOutputLeakPolicy;
use Capell\Frontend\Contracts\FrontendContextReader;
use Capell\SocialFeeds\Actions\BuildSocialFeedAgentIslandAction;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Blocks\SocialFeedBlockRenderer;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Support\Facades\View;

uses(TestCase::class);

/**
 * @return array{connection: SocialFeedConnection, definition: BlockDefinitionData}
 */
function socialFeedAgentFixture(string $text = 'Launch update'): array
{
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
        'external_id' => 'external-post-key',
        'type' => 'link',
        'text' => $text,
        'permalink' => 'https://example.test/posts/public-post',
        'author_name' => 'Example Author',
        'published_at' => '2026-11-02 09:30:00',
    ]);

    return ['connection' => $connection, 'definition' => resolve(BlockRegistry::class)->getOrFail('social-feed')];
}

/**
 * @param  array<string, mixed>  $state
 */
function renderSocialFeedForAgent(SocialFeedConnection $connection, BlockDefinitionData $definition, array $state = []): string
{
    return new SocialFeedBlockRenderer()->render($definition, [
        'connection_id' => $connection->getKey(),
        'layout' => 'list',
        'limit' => 3,
        ...$state,
    ])->toHtml();
}

/**
 * @return array<string, mixed>|null
 */
function socialFeedIsland(string $html): ?array
{
    if (preg_match('~<script\s+type="application/json"\s+id="capell-social-feed-posts"\s*>(.*?)</script>~s', $html, $match) !== 1) {
        return null;
    }

    /** @var array<string, mixed> $island */
    $island = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

    return $island;
}

/**
 * @return array<string, mixed>|null
 */
function socialFeedAgentManifest(string $html): ?array
{
    if (preg_match('~<script\s+type="application/json"\s+data-capell-agent-tools\s*>(.*?)</script>~s', $html, $match) !== 1) {
        return null;
    }

    /** @var array<string, mixed> $manifest */
    $manifest = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

    return $manifest;
}

it('publishes a valid read-only socialfeeds.list tool bound to a semantic island', function (): void {
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture();

    $html = renderSocialFeedForAgent($connection, $definition);
    $manifest = socialFeedAgentManifest($html);
    $tool = data_get($manifest, 'tools.0');
    expect($tool)->toBeArray();
    /** @var array<string, mixed> $tool */
    $normalized = resolve(AgentToolDefinitionNormalizer::class)->normalize($tool);

    expect($normalized->name)->toBe('socialfeeds.list')
        ->and(data_get($manifest, 'tools'))->toHaveCount(1)
        ->and(data_get($tool, 'effect'))->toBe('read')
        ->and(data_get($tool, 'binding'))->toBe(['type' => 'fragment', 'target' => 'capell-social-feed-posts'])
        ->and(data_get($tool, 'inputSchema.properties'))->toBe([]);

    // The id is semantic: no record key, connection id or editor selector.
    $id = BuildSocialFeedAgentIslandAction::ISLAND_ID;
    $connectionKey = $connection->getKey();
    assert(is_int($connectionKey));
    expect($id)->toBe('capell-social-feed-posts')
        ->and($id)->not->toMatch('/\d/')
        ->and($id)->not->toContain((string) $connectionKey)
        ->and($id)->not->toContain('external-post-key')
        ->and($html)->toContain('id="' . $id . '"');
});

it('puts only the post fields the page shows in the island', function (): void {
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture();

    $island = socialFeedIsland(renderSocialFeedForAgent($connection, $definition));

    expect($island)->toBe(['posts' => [[
        'text' => 'Launch update',
        'permalink' => 'https://example.test/posts/public-post',
        'author' => 'Example Author',
        'published_at' => '2026-11-02T09:30:00+00:00',
    ]]]);
});

it('leaves hidden caption, author and date out of the island', function (): void {
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture();

    $island = socialFeedIsland(renderSocialFeedForAgent($connection, $definition, [
        'show_caption' => false,
        'show_author' => false,
        'show_date' => false,
    ]));

    expect($island)->toBe(['posts' => [['permalink' => 'https://example.test/posts/public-post']]]);
});

it('escapes post text for a script context', function (): void {
    $hostile = 'Closing </script><script>alert(1)</script> and <!-- comment';
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture($hostile);

    $html = renderSocialFeedForAgent($connection, $definition);

    // Only the island and manifest close their own script elements.
    expect(substr_count($html, '</script>'))->toBe(2)
        ->and($html)->not->toContain('<!--')
        ->and($html)->not->toContain('<script>alert(1)')
        ->and(data_get(socialFeedIsland($html), 'posts.0.text'))->toBe($hostile);
});

it('publishes the island once per request', function (): void {
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture();

    $first = renderSocialFeedForAgent($connection, $definition);
    $second = renderSocialFeedForAgent($connection, $definition);

    expect(socialFeedIsland($first))->not->toBeNull()
        ->and($second)->toContain('capell-social-feed__item')
        ->and($second)->not->toContain('capell-social-feed-posts')
        ->and($second)->not->toContain('data-capell-agent-tools');

    request()->attributes->remove('capell.social-feeds.agent-island');

    expect(socialFeedIsland(renderSocialFeedForAgent($connection, $definition)))->not->toBeNull();
});

it('keeps the island out of the admin preview view', function (): void {
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture();
    $publicHtml = renderSocialFeedForAgent($connection, $definition);
    expect(socialFeedIsland($publicHtml))->not->toBeNull();

    /** @var view-string $previewView */
    $previewView = $definition->previewViewName();
    $previewHtml = View::make($previewView, [
        'feed' => FetchSocialFeedRenderDataAction::run(
            SocialFeedWidgetConfigData::fromState([
                ...$definition->defaults,
                'connection_id' => $connection->getKey(),
                'layout' => 'list',
            ], (int) $connection->site_id),
        ),
    ])->render();

    expect($previewHtml)->toContain('capell-social-feed__item')
        ->and($previewHtml)->not->toContain('capell-social-feed-posts')
        ->and($previewHtml)->not->toContain('data-capell-agent-tools');
});

it('publishes no island when the feed has no posts', function (): void {
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture();
    SocialFeedItem::query()->delete();

    $html = renderSocialFeedForAgent($connection, $definition, ['empty_state' => 'message']);

    expect($html)->toContain('capell-social-feed__empty')
        ->and($html)->not->toContain('capell-social-feed-posts')
        ->and($html)->not->toContain('data-capell-agent-tools');
});

it('keeps private and authoring data out of the rendered island', function (): void {
    ['connection' => $connection, 'definition' => $definition] = socialFeedAgentFixture();

    $html = renderSocialFeedForAgent($connection, $definition);
    $policy = resolve(PublicOutputLeakPolicy::class);

    expect($html)->not->toContain('secret-token')
        ->and($html)->not->toContain('Private Feed Name')
        ->and($html)->not->toContain('external-post-key')
        ->and($html)->not->toContain('connection_id');

    foreach ($policy->blockedPublicValuePatterns() as $pattern) {
        expect(preg_match($pattern, $html))->toBe(0, $pattern);
    }

    foreach ($policy->authoringJsonKeys() as $key) {
        expect($html)->not->toContain('"' . $key . '"');
    }
});
