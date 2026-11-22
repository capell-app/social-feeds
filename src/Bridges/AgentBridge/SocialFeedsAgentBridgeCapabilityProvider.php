<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Bridges\AgentBridge;

use Capell\AgentBridge\Contracts\CapellAgentBridgeCapabilityProvider;
use Capell\AgentBridge\Data\CapabilityData;
use Capell\AgentBridge\Data\CapabilityResultData;
use Capell\AgentBridge\Enums\CapabilityRiskEnum;
use Capell\AgentBridge\Enums\CapabilityServerEnum;
use Capell\AgentBridge\Support\CapabilitySchemas;
use Capell\AgentBridge\Support\CapellAgentBridgeCapabilityRegistry;
use Capell\SocialFeeds\Providers\SocialFeedsServiceProvider;
use Override;

final class SocialFeedsAgentBridgeCapabilityProvider implements CapellAgentBridgeCapabilityProvider
{
    public const string SYNC_STATUS = 'capell.social-feeds.sync-status';

    #[Override]
    public function registerCapabilities(CapellAgentBridgeCapabilityRegistry $registry): void
    {
        $registry->register(new CapabilityData(
            key: self::SYNC_STATUS,
            name: __('capell-social-feeds::package.agent_bridge.sync_status_name'),
            description: __('capell-social-feeds::package.agent_bridge.sync_status_description'),
            scope: 'capell.social-feeds.read',
            server: CapabilityServerEnum::Site,
            risk: CapabilityRiskEnum::Read,
            actionClass: RunSocialFeedsAgentBridgeCapabilityAction::class,
            requiredPackage: SocialFeedsServiceProvider::$packageName,
            outputDataClass: CapabilityResultData::class,
            inputSchema: [
                'type' => 'object',
                'required' => [],
                'properties' => [
                    'site_id' => ['type' => 'integer'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
            outputSchema: CapabilitySchemas::capabilityResultOutput(),
            requiresConfirmation: false,
            auditEvent: null,
        ));
    }
}
