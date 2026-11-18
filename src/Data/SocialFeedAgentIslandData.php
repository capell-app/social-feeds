<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Data;

final readonly class SocialFeedAgentIslandData
{
    /**
     * @param  array{posts: list<array<string, string>>}  $island
     * @param  array{capellAgentSchema: int, tools: list<array<string, mixed>>}  $manifest
     */
    public function __construct(
        public string $id,
        public array $island,
        public array $manifest,
    ) {}
}
