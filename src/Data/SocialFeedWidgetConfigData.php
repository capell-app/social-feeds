<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Data;

use Capell\SocialFeeds\Enums\SocialFeedLayout;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

final readonly class SocialFeedWidgetConfigData
{
    public function __construct(
        public int $siteId,
        public ?int $connectionId,
        public ?string $provider,
        public SocialFeedLayout $layout,
        public int $limit,
        public int $columns,
        public bool $showCaption,
        public bool $showAuthor,
        public bool $showDate,
        public bool $showMedia,
        public string $mediaAltStrategy,
        public string $emptyState,
    ) {}

    /**
     * @param  array<string, mixed>  $state
     */
    public static function fromState(array $state, int $siteId): self
    {
        $maxLimit = max(1, (int) config('capell-social-feeds.max_limit', 48));
        $limit = self::clamp((int) Arr::get($state, 'limit', config('capell-social-feeds.default_limit', 12)), 1, $maxLimit);

        return new self(
            siteId: $siteId,
            connectionId: is_numeric(Arr::get($state, 'connection_id')) ? (int) Arr::get($state, 'connection_id') : null,
            provider: is_string(Arr::get($state, 'provider')) && Arr::get($state, 'provider') !== '' ? Arr::get($state, 'provider') : null,
            layout: SocialFeedLayout::fromState(Arr::get($state, 'layout')),
            limit: $limit,
            columns: self::clamp((int) Arr::get($state, 'columns', 3), 1, 6),
            showCaption: (bool) Arr::get($state, 'show_caption', true),
            showAuthor: (bool) Arr::get($state, 'show_author', true),
            showDate: (bool) Arr::get($state, 'show_date', true),
            showMedia: (bool) Arr::get($state, 'show_media', true),
            mediaAltStrategy: self::mediaAltStrategy(Arr::get($state, 'media_alt_strategy', 'auto')),
            emptyState: self::emptyState(Arr::get($state, 'empty_state', 'hidden')),
        );
    }

    public function mediaAltText(SocialFeedRenderItemData $item): string
    {
        if ($this->mediaAltStrategy === 'decorative') {
            return '';
        }

        $caption = $this->compactText($item->text);

        if ($this->mediaAltStrategy === 'auto' && $this->showCaption && $caption !== null) {
            return '';
        }

        if ($caption !== null) {
            return $this->limitText($caption);
        }

        $authorName = $this->compactText($item->authorName);

        if ($authorName !== null) {
            return Lang::string('capell-social-feeds::package.media_by', ['author' => $this->limitText($authorName, 80)]);
        }

        return Lang::string('capell-social-feeds::package.media_without_author');
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return min(max($value, $min), $max);
    }

    private static function mediaAltStrategy(mixed $value): string
    {
        return in_array($value, ['auto', 'caption', 'decorative'], true) ? (string) $value : 'auto';
    }

    private static function emptyState(mixed $value): string
    {
        return in_array($value, ['hidden', 'message'], true) ? (string) $value : 'hidden';
    }

    private function compactText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = preg_replace('/\s+/', ' ', trim(strip_tags($value)));

        return is_string($text) && $text !== '' ? $text : null;
    }

    private function limitText(string $value, int $limit = 120): string
    {
        return Str::limit($value, $limit, '…');
    }
}
