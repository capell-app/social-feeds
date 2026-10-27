<?php

declare(strict_types=1);

use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Capell\SocialFeeds\Tests\TestCase;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use Illuminate\Support\Facades\Route;

uses(TestCase::class);

it('keeps the authored first use entry point on the upstream registered surface', function (): void {
    $panel = Panel::make()->id('first-use')->path('admin');
    resolve(PanelRegistry::class)->register($panel);
    Filament::setCurrentPanel($panel);
    Route::prefix('admin')->name('filament.first-use.')->group(static function () use ($panel): void {
        SocialFeedConnectionResource::registerRoutes($panel);
    });
    $journey = json_decode((string) file_get_contents(__DIR__ . '/../../docs/first-use.json'), true, flags: JSON_THROW_ON_ERROR);

    throw_unless(is_array($journey) && is_string($journey['destination'] ?? null), RuntimeException::class, 'Expected a first-use destination.');

    expect(parse_url(SocialFeedConnectionResource::getUrl('index', panel: 'first-use'), PHP_URL_PATH))->toBe($journey['destination']);
});
