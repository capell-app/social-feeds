<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Policies;

use Capell\SocialFeeds\Models\SocialFeedConnection;
use Illuminate\Database\Eloquent\Model;

final class SocialFeedItemPolicy extends AbstractSocialFeedsResourcePolicy
{
    protected static function subject(): string
    {
        return 'SocialFeedItem';
    }

    protected function recordSiteId(Model $record): ?int
    {
        $siteId = parent::recordSiteId($record);

        if ($siteId !== null) {
            return $siteId;
        }

        $connection = $record->getRelationValue('connection');

        if (! $connection instanceof SocialFeedConnection) {
            return null;
        }

        $connectionSiteId = $connection->getAttribute('site_id');

        return is_numeric($connectionSiteId) ? (int) $connectionSiteId : null;
    }
}
