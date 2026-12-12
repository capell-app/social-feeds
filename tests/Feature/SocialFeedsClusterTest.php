<?php

declare(strict_types=1);

use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\SocialFeeds\Filament\Clusters\SocialFeedsCluster;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Capell\SocialFeeds\Filament\Resources\SocialFeedItems\SocialFeedItemResource;
use Capell\SocialFeeds\Tests\TestCase;

uses(TestCase::class);

it('shows social feeds as one Marketing sidebar item with its screens inside the cluster', function (): void {
    // Catches: a screen dropping out of the cluster and coming back as its own sidebar item.
    expect(SocialFeedsCluster::getNavigationGroup())->toBe(NavigationGroupEnum::Marketing)
        ->and(SocialFeedsCluster::getNavigationLabel())->toBe('Social feeds')
        ->and(SocialFeedsCluster::getClusterBreadcrumb())->toBe('Social feeds')
        ->and(SocialFeedConnectionResource::getCluster())->toBe(SocialFeedsCluster::class)
        ->and(SocialFeedItemResource::getCluster())->toBe(SocialFeedsCluster::class)
        ->and(SocialFeedConnectionResource::getNavigationGroup())->toBeNull()
        ->and(SocialFeedItemResource::getNavigationGroup())->toBeNull();
});

it('keeps the clustered social feeds screens at their existing admin addresses', function (): void {
    // The cluster adds its own slug in front, so screen slugs leave the package prefix out.
    expect(SocialFeedsCluster::getSlug() . '/' . SocialFeedConnectionResource::getSlug())->toBe('social-feeds/connections')
        ->and(SocialFeedsCluster::getSlug() . '/' . SocialFeedItemResource::getSlug())->toBe('social-feeds/items');
});
