<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\Core\Support\TableName;
use Capell\ScreenshotFixtures\FixtureState;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seeds a synced RSS connection with cached items for disposable screenshot
 * runs, so the carousel and sync fixtures render real posts instead of the
 * empty state. No network sync is performed.
 */
final class SeedSocialFeedsScreenshotFixtureAction
{
    public const string ConnectionName = 'Capell Dispatch';

    /**
     * @var list<array{id: string, text: string, publishedDays: int, publishedTime: string}>
     */
    private const array Items = [
        ['id' => 'dispatch-2027-02-24', 'text' => 'Release notes: scheduled publishing now supports review reminders for every editor.', 'publishedDays' => -1, 'publishedTime' => '10:00'],
        ['id' => 'dispatch-2027-02-19', 'text' => 'Case study: how a regional museum rebuilt its events calendar in two weeks.', 'publishedDays' => -6, 'publishedTime' => '09:30'],
        ['id' => 'dispatch-2027-02-12', 'text' => 'Guide: structuring reusable content blocks so teams stop copying pages.', 'publishedDays' => -13, 'publishedTime' => '12:15'],
        ['id' => 'dispatch-2027-02-05', 'text' => 'Community call recap: accessibility checks editors can run before publishing.', 'publishedDays' => -20, 'publishedTime' => '16:00'],
        ['id' => 'dispatch-2027-01-29', 'text' => 'Behind the build: faster image handling for media-heavy landing pages.', 'publishedDays' => -27, 'publishedTime' => '08:45'],
    ];

    public static function run(): int
    {
        self::assertDisposableScreenshotEnvironment();

        require_once (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/scripts/screenshots/FixtureState.php';
        FixtureState::boot();

        $siteId = DB::table(TableName::resolve('sites'))->orderBy('id')->value('id');

        throw_unless(is_numeric($siteId), RuntimeException::class, 'Social Feeds screenshot fixtures require an installed site.');

        // Dates hang off one seed-time anchor so captures always read as current
        // and each status stays consistent with its dates.
        $anchor = CarbonImmutable::now('UTC')->startOfDay();

        $connection = SocialFeedConnection::query()->updateOrCreate(
            ['site_id' => (int) $siteId, 'provider' => 'rss', 'name' => self::ConnectionName],
            [
                'status' => SocialFeedConnectionStatus::Connected,
                'credentials' => ['feed_url' => 'https://dispatch.example.test/feed.xml'],
                'meta' => ['screenshot_fixture' => true],
                'last_synced_at' => $anchor->subDay()->setTime(10, 5),
                'sync_status' => 'idle',
                'last_sync_error' => null,
            ],
        );

        foreach (self::Items as $item) {
            SocialFeedItem::query()->updateOrCreate(
                ['connection_id' => $connection->getKey(), 'external_id' => $item['id']],
                [
                    'provider' => 'rss',
                    'type' => SocialFeedItemType::Link,
                    'text' => $item['text'],
                    'permalink' => 'https://dispatch.example.test/posts/' . $item['id'],
                    'author_name' => self::ConnectionName,
                    'raw' => ['screenshot_fixture' => true],
                    'published_at' => $anchor->addDays($item['publishedDays'])->setTimeFromTimeString($item['publishedTime']),
                ],
            );
        }

        return SocialFeedItem::query()->where('connection_id', $connection->getKey())->count();
    }

    private static function assertDisposableScreenshotEnvironment(): void
    {
        $configuredAppPath = getenv('CAPELL_SCREENSHOT_APP_PATH');
        $basePath = realpath(base_path());
        $appPath = is_string($configuredAppPath) ? realpath($configuredAppPath) : false;
        $environment = app()->bound('config') ? config('app.env') : getenv('APP_ENV');

        throw_unless(
            in_array($environment, ['local', 'testing'], true)
                && in_array(getenv('CAPELL_SCREENSHOT_FIXTURE'), ['1', 'true', 'record-state'], true)
                && is_string($basePath)
                && is_string($appPath)
                && $basePath === $appPath
                && ($basePath === realpath((str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/vendor/orchestra/testbench-core/laravel')
                    || str_starts_with($basePath, (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/tmp/testbench-skeletons/')),
            RuntimeException::class,
            'Social Feeds screenshot fixtures require the explicit disposable local screenshot environment.',
        );
    }
}
