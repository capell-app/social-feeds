<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\BlockLibrary\Data\BlockDefinitionData;
use Capell\BlockLibrary\Support\BlockRegistry;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Translation;
use Capell\Frontend\Data\FrontendRenderContextData;
use Capell\LayoutBuilder\Support\LayoutWidgetData;
use Capell\LayoutBuilder\Support\Loader\LayoutLoader;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Support\PreparedSocialFeeds;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Reads the posts of every feed block of a page before the page is drawn: those in its own words and those in the
 * widgets of its layout.
 *
 * @method static void run(FrontendRenderContextData $context)
 */
final class PrepareSocialFeedBlocksAction
{
    use AsFake;
    use AsObject;

    public function __construct(
        private readonly BlockRegistry $definitions,
        private readonly PreparedSocialFeeds $prepared,
    ) {}

    public function handle(FrontendRenderContextData $context): void
    {
        $definition = $this->definitions->get('social-feed');
        $siteId = $context->site?->getKey();

        if (! $definition instanceof BlockDefinitionData || ! is_int($siteId)) {
            return;
        }

        foreach ($this->owners($context) as $owner) {
            $translation = $owner->loadMissing('translation')->getRelation('translation');

            if (! $translation instanceof Translation) {
                continue;
            }

            // Whether words are blocks is asked of the record they belong to.
            $translation->setRelation('translatable', $owner);
            $content = $translation->content;

            foreach (is_array($content) ? $content : [] as $block) {
                if (! is_array($block) || ($block['type'] ?? null) !== 'social-feed' || ! is_array($block['data'] ?? null)) {
                    continue;
                }

                $config = SocialFeedWidgetConfigData::fromState(array_replace($definition->defaults, $block['data']), $siteId);
                $this->prepared->put(FetchSocialFeedRenderDataAction::run($config));
            }
        }
    }

    /** @return list<Model> */
    private function owners(FrontendRenderContextData $context): array
    {
        $owners = $context->page instanceof Model ? [$context->page] : [];

        if (! $context->layout instanceof Layout || ! $context->language instanceof Language) {
            return $owners;
        }

        // The loader keeps what it read, and the page's own views ask it for the same widgets.
        $loader = resolve(LayoutLoader::class);

        foreach ($context->layout->containers ?? [] as $containerKey => $container) {
            foreach (LayoutWidgetData::fromContainer(is_array($container) ? $container : []) as $widgetData) {
                $key = LayoutWidgetData::key($widgetData);
                $widget = $key === null ? null : $loader->getLayoutWidget($context->layout, $key, $context->language, $context->page, (string) $containerKey, LayoutWidgetData::occurrence($widgetData));

                if ($widget instanceof Model) {
                    $owners[] = $widget;
                }
            }
        }

        return $owners;
    }
}
