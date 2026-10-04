<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Actions\SeedSocialFeedsScreenshotFixtureAction;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

uses(TestCase::class);

function withSocialFeedsScreenshotFixtureEnvironment(Closure $callback): void
{
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());

    try {
        $callback();
    } finally {
        putenv('CAPELL_SCREENSHOT_FIXTURE');
        putenv('CAPELL_SCREENSHOT_APP_PATH');
    }
}

it('seeds a synced rss connection whose cached items render', function (): void {
    $site = Site::factory()->create();

    withSocialFeedsScreenshotFixtureEnvironment(function () use ($site): void {
        expect(SeedSocialFeedsScreenshotFixtureAction::run())->toBe(5)
            ->and(SeedSocialFeedsScreenshotFixtureAction::run())->toBe(5);

        $feed = FetchSocialFeedRenderDataAction::run(SocialFeedWidgetConfigData::fromState(['limit' => 5], (int) $site->getKey()));

        expect($feed->items)->toHaveCount(5);
    });
});

it('refuses to seed outside the disposable screenshot environment', function (): void {
    expect(fn (): int => SeedSocialFeedsScreenshotFixtureAction::run())
        ->toThrow(RuntimeException::class, 'explicit disposable local screenshot environment');
});

it('requires --force on the social feeds screenshot fixture command', function (): void {
    $this->artisan('capell:social-feeds-screenshot-fixture')->assertFailed();
});

it('anchors screenshot dates to the current lifecycle', function (string $date): void {
    Date::setTestNow($date);

    try {
        $now = CarbonImmutable::now('UTC');
        Site::factory()->create();
        withSocialFeedsScreenshotFixtureEnvironment(function () use ($now): void {
            SeedSocialFeedsScreenshotFixtureAction::run();
            expect(SocialFeedItem::query()->count())->toBe(5)
                ->and(SocialFeedItem::query()->where('published_at', '<', $now->subDays(30))->count())->toBe(0)
                ->and(SocialFeedItem::query()->where('published_at', '>=', $now)->count())->toBe(0)
                ->and(SocialFeedConnection::query()->where('last_synced_at', '<', $now)->count())->toBe(1)
                ->and(SocialFeedItem::query()->where('published_at', '>', SocialFeedConnection::query()->value('last_synced_at'))->count())->toBe(0);
        });
    } finally {
        Date::setTestNow();
    }
})->with(['2026-10-02 00:01:00', '2028-12-31 23:59:00']);
