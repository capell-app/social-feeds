<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Exceptions;

use RuntimeException;

/**
 * The provider rejected the saved credentials, so retrying the same request cannot succeed until an
 * editor reconnects the account.
 */
final class SocialFeedReconnectRequiredException extends RuntimeException {}
