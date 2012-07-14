<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Actions\SeedSocialFeedsScreenshotFixtureAction;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Tests\TestCase;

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
