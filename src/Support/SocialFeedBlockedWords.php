<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Support;

final class SocialFeedBlockedWords
{
    /**
     * Whether a post's text contains any word or phrase the connection blocks, ignoring case.
     *
     * @param  array<array-key, mixed>|null  $words
     */
    public static function matches(?string $text, ?array $words): bool
    {
        if ($text === null || $text === '' || $words === null) {
            return false;
        }

        foreach ($words as $word) {
            if (is_string($word) && trim($word) !== '' && mb_stripos($text, trim($word)) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>|null  $words
     * @return list<string>
     */
    public static function normalise(?array $words): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $word): string => is_string($word) ? trim($word) : '', $words ?? []),
            static fn (string $word): bool => $word !== '',
        )));
    }
}
