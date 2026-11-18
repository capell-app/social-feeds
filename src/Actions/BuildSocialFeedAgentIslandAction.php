<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Data\SocialFeedAgentIslandData;
use Capell\SocialFeeds\Data\SocialFeedRenderData;
use Capell\SocialFeeds\Data\SocialFeedRenderItemData;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Builds the read-only `socialfeeds.list` agent tool and the JSON data island it reads.
 *
 * The island holds only what the rendered feed already shows a visitor: the
 * caption, permalink, author name and date, each only when the block displays
 * it. It never carries connection, record or provider identifiers.
 */
final class BuildSocialFeedAgentIslandAction
{
    use AsFake;
    use AsObject;

    public const string TOOL_NAME = 'socialfeeds.list';

    /** A stable, semantic island id: never a record key or an editor selector. */
    public const string ISLAND_ID = 'capell-social-feed-posts';

    public function handle(SocialFeedRenderData $feed): ?SocialFeedAgentIslandData
    {
        $posts = array_values(array_filter(
            array_map(fn (SocialFeedRenderItemData $item): array => $this->post($feed, $item), $feed->items),
            static fn (array $post): bool => $post !== [],
        ));

        if ($posts === []) {
            return null;
        }

        return new SocialFeedAgentIslandData(
            id: self::ISLAND_ID,
            island: ['posts' => $posts],
            manifest: [
                'capellAgentSchema' => 1,
                'tools' => [[
                    'name' => self::TOOL_NAME,
                    'description' => __('capell-social-feeds::package.agent_list_posts'),
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [],
                        'additionalProperties' => false,
                    ],
                    'outputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'posts' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'text' => ['type' => 'string'],
                                        'permalink' => ['type' => 'string', 'format' => 'uri'],
                                        'author' => ['type' => 'string'],
                                        'published_at' => ['type' => 'string', 'format' => 'date-time'],
                                    ],
                                    'additionalProperties' => false,
                                ],
                            ],
                        ],
                        'required' => ['posts'],
                        'additionalProperties' => false,
                    ],
                    'effect' => 'read',
                    'binding' => ['type' => 'fragment', 'target' => self::ISLAND_ID],
                ]],
            ],
        );
    }

    /**
     * @return array<string, string>
     */
    private function post(SocialFeedRenderData $feed, SocialFeedRenderItemData $item): array
    {
        $config = $feed->config;

        return array_filter([
            'text' => $config->showCaption ? $item->text : null,
            'permalink' => $item->permalink,
            'author' => $config->showAuthor ? $item->authorName : null,
            'published_at' => $config->showDate ? $item->publishedAt?->toIso8601String() : null,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }
}
