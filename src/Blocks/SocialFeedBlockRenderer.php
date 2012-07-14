<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Blocks;

use Capell\BlockLibrary\Contracts\BlockRenderer;
use Capell\BlockLibrary\Data\BlockDefinitionData;
use Capell\Frontend\Facades\Frontend;
use Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

final class SocialFeedBlockRenderer implements BlockRenderer
{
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
        $renderData = FetchSocialFeedRenderDataAction::run($config);

        if (! $renderData->shouldRender()) {
            return new HtmlString('');
        }

        $view = $definition->publicViewName();

        if (! view()->exists($view)) {
            throw new InvalidArgumentException("View [{$view}] not found.");
        }

        return new HtmlString(View::make($view, [
            'feed' => $renderData,
        ])->render());
    }
}
