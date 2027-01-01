<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Blocks;

use Capell\BlockLibrary\Contracts\BlockRenderer;
use Capell\BlockLibrary\Data\BlockDefinitionData;
use Capell\Frontend\Facades\Frontend;
use Capell\SocialFeeds\Actions\BuildSocialFeedAgentIslandAction;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Support\PreparedSocialFeeds;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

final class SocialFeedBlockRenderer implements BlockRenderer
{
    private const string AGENT_ISLAND_CLAIMED = 'capell.social-feeds.agent-island';

    /**
     * @param  array<string, mixed>  $state
     */
    public function render(BlockDefinitionData $definition, array $state = []): Htmlable
    {
        $siteId = Frontend::site()?->getKey();

        if (! is_int($siteId)) {
            return new HtmlString('');
        }

        $config = SocialFeedWidgetConfigData::fromState(array_replace($definition->defaults, $state), $siteId);
        $renderData = resolve(PreparedSocialFeeds::class)->get($config) ?? FetchSocialFeedRenderDataAction::run($config);

        if (! $renderData->shouldRender()) {
            return new HtmlString('');
        }

        $view = $definition->publicViewName();

        if (! view()->exists($view)) {
            throw new InvalidArgumentException("View [{$view}] not found.");
        }

        // Only the public render publishes the agent island; the admin preview
        // renders its own view without one.
        $agentIsland = BuildSocialFeedAgentIslandAction::run($renderData);

        // One island per page: it has a single semantic id, and the agent bridge
        // keeps only the first tool of each name.
        if ($agentIsland !== null) {
            $attributes = request()->attributes;
            $agentIsland = $attributes->has(self::AGENT_ISLAND_CLAIMED) ? null : $agentIsland;
            $attributes->set(self::AGENT_ISLAND_CLAIMED, true);
        }

        return new HtmlString(View::make($view, [
            'feed' => $renderData,
            'agentIsland' => $agentIsland,
        ])->render());
    }
}
