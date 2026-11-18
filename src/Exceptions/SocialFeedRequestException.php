<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Exceptions;

use RuntimeException;

/**
 * The provider's API answered with an error status. The status and the provider's own error code or reason let a
 * driver tell a rejected credential from a throttled or failing service.
 */
final class SocialFeedRequestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?int $providerCode = null,
        public readonly ?string $reason = null,
    ) {
        parent::__construct($message);
    }
}
