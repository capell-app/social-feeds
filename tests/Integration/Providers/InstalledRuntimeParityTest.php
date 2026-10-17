<?php

declare(strict_types=1);

use Capell\BlockLibrary\Support\BlockRegistry;
use Capell\Core\Facades\CapellCore;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;

it('matches fresh installed boot after in-process installation and repeated refresh', function (): void {
    InstalledRuntimeParity::assertPackage('social-feeds', static function (Application $app): void {
        $tables = CapellCore::getProtectedTables();
        $expected = ['social_feed_connections', 'social_feed_items', 'social_feed_oauth_states'];

        expect(array_values(array_filter($tables, static fn (mixed $table): bool => in_array($table, $expected, true))))->toBe($expected);
    });
});

it('registers the optional sync schedule exactly once when enabled and never when disabled', function (bool $enabled): void {
    InstalledRuntimeParity::assertPackage('social-feeds', static function (Application $app) use ($enabled): void {
        $events = array_filter($app->make(Schedule::class)->events(), static fn (Event $event): bool => is_string($event->command) && str_contains($event->command, 'capell:social-feeds:sync'));

        expect($events)->toHaveCount($enabled ? 1 : 0);
    }, static function (Application $app) use ($enabled): void {
        $app->instance('installed-runtime.scenario', $enabled ? 'sync-enabled' : 'default');
        $app->make('config')->set('capell-social-feeds.sync_schedule_enabled', $enabled);
    });
})->with([true, false]);

it('keeps protected table registrations absent before installation', function (): void {
    InstalledRuntimeState::run(static function (): void {
        InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('social-feeds'), false);
        $tables = CapellCore::getProtectedTables();
        $owned = ['social_feed_connections', 'social_feed_items', 'social_feed_oauth_states'];

        expect(array_values(array_filter($tables, static fn (mixed $table): bool => in_array($table, $owned, true))))->toBe([]);
    });
});

it('exposes the social feed block in the block registry after in-process installation', function (): void {
    InstalledRuntimeParity::assertPackage('social-feeds', static function (Application $app): void {
        expect($app->make(BlockRegistry::class)->has('social-feed'))->toBeTrue();
    });
});
