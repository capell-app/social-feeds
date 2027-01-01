<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\Admin\Support\SiteScope;
use Capell\Core\Models\Site;
use Capell\Core\Models\Translation;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The feed connections an editor can choose for a page: those of the page's own site, when the editor may use that site.
 *
 * @method static array<int, string> run(?Model $record, ?Site $contextSite = null)
 */
final class ResolveSocialFeedConnectionOptionsAction
{
    use AsFake;
    use AsObject;

    /** @return array<int, string> */
    public function handle(?Model $record, ?Site $contextSite = null): array
    {
        if ($record instanceof Translation) {
            $record = $record->translatable;
        }

        $siteId = $record instanceof Site ? $record->getKey() : $record?->getAttribute('site_id') ?? $contextSite?->getKey();

        if (! is_numeric($siteId) || ! SiteScope::applyForCurrentActor(Site::query(), 'id', denyWhenMissingActor: true)->whereKey((int) $siteId)->exists()) {
            return [];
        }

        return SocialFeedConnection::query()
            ->where('site_id', (int) $siteId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(static fn (SocialFeedConnection $connection): array => [$connection->id => $connection->name])
            ->all();
    }
}
