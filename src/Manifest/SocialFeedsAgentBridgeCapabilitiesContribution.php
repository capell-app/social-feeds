<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Manifest;

use Capell\Core\Contracts\Extensions\ExtensionContribution;

final class SocialFeedsAgentBridgeCapabilitiesContribution implements ExtensionContribution
{
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }
}
