<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Contracts\RefreshesSocialFeedCredentials;
use Capell\SocialFeeds\Contracts\SocialFeedProvider;
use Capell\SocialFeeds\Exceptions\SocialFeedReconnectRequiredException;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Carbon\CarbonImmutable;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Exchanges a provider token for a fresh one shortly before it expires, so the feed keeps updating without anyone
 * signing in again.
 *
 * @method static bool run(SocialFeedConnection $connection, SocialFeedProvider $provider)
 */
final class RefreshSocialFeedCredentialsAction
{
    use AsFake;
    use AsObject;

    /**
     * @return bool Whether the saved credentials were replaced.
     *
     * @throws SocialFeedReconnectRequiredException When the provider refuses a token that has run out.
     */
    public function handle(SocialFeedConnection $connection, SocialFeedProvider $provider): bool
    {
        if (! $provider instanceof RefreshesSocialFeedCredentials) {
            return false;
        }

        $expiresAt = $provider->credentialsExpireAt($connection);

        if (! $this->isDue($expiresAt)) {
            return false;
        }

        try {
            $credentials = $provider->refreshCredentials($connection);
        } catch (Throwable $throwable) {
            throw_if($expiresAt instanceof CarbonImmutable && $expiresAt->isPast(), $throwable);

            // The saved token may still work: Instagram renews none that is younger than a day, and an outage passes.
            // The fetch that follows finds out, and asks for a new token when the network refuses this one.
            report($throwable);

            return false;
        }

        $connection->forceFill(['credentials' => $credentials])->saveQuietly();

        return true;
    }

    /**
     * Whether the saved token is inside its renewal window. A provider that cannot renew, or a token with plenty of
     * time left, is not due.
     */
    public function isDueFor(SocialFeedConnection $connection, SocialFeedProvider $provider): bool
    {
        return $provider instanceof RefreshesSocialFeedCredentials
            && $this->isDue($provider->credentialsExpireAt($connection));
    }

    // An unknown expiry is due at once, which also records it for the next check.
    private function isDue(?CarbonImmutable $expiresAt): bool
    {
        return ! $expiresAt instanceof CarbonImmutable || ! $expiresAt->greaterThan(now()->addDays($this->refreshWindowDays()));
    }

    private function refreshWindowDays(): int
    {
        $days = config('capell-social-feeds.token_refresh_days', 14);

        return is_numeric($days) ? max(1, (int) $days) : 14;
    }
}
