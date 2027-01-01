<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Enums;

enum SocialFeedLayout: string
{
    case Grid = 'grid';
    case List = 'list';

    /** Any other stored value shows as the grid. */
    public static function fromState(mixed $value): self
    {
        return is_string($value) ? self::tryFrom($value) ?? self::Grid : self::Grid;
    }
}
