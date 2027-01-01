<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\Core\Events\FrontendSurrogateKeysInvalidated;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** @method static void run(?int $siteId) */
final class InvalidateSocialFeedRenderCacheAction
{
    use AsFake;
    use AsObject;

    public static function revisionKey(?int $siteId): string
    {
        return 'capell-social-feeds.render-revision.' . ($siteId ?? 'global');
    }

    public function handle(?int $siteId): void
    {
        // Version every widget variant together, including provider-wide and empty feeds.
        Cache::forever(self::revisionKey($siteId), (string) Str::uuid());

        // Stored pages are found by their site or page. A feed without a site is on no page.
        if ($siteId !== null) {
            event(new FrontendSurrogateKeysInvalidated(['site-' . $siteId]));
        }
    }
}
