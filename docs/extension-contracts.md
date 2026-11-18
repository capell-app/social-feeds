# Extension and action examples

Use the action functions with records and Data objects supplied by your application.
They pass each argument to the package operation and return its result.

These adapters show container registration. Use the owning package registry when
a contract requires contributor discovery.

Contract adapters wrap an existing implementation. Call their registration function
from your service provider with that implementation; tagged contracts keep their declared tag.
Resolve the backend by its concrete class before registration so the replacement contract
does not resolve itself. Static contract metadata uses one backend class per adapter.

## Contract `Capell\SocialFeeds\Contracts\SocialFeedHostResolver`

<!-- example: contract Capell\SocialFeeds\Contracts\SocialFeedHostResolver -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\SocialFeeds;

final class SocialFeedHostResolverAdapter implements \Capell\SocialFeeds\Contracts\SocialFeedHostResolver
{
    public function __construct(private readonly \Capell\SocialFeeds\Contracts\SocialFeedHostResolver $backend) {}

    #[\Override]
    public function resolve(string $host): array
    {
        return $this->backend->resolve($host);
    }
}

function registerSocialFeedHostResolverAdapter(\Capell\SocialFeeds\Contracts\SocialFeedHostResolver $backend): void
{
    app()->bind(SocialFeedHostResolverAdapter::class, static fn (): SocialFeedHostResolverAdapter => new SocialFeedHostResolverAdapter($backend));
    app()->bind(\Capell\SocialFeeds\Contracts\SocialFeedHostResolver::class, SocialFeedHostResolverAdapter::class);
}
```

## Contract `Capell\SocialFeeds\Contracts\SocialFeedProvider`

<!-- example: contract Capell\SocialFeeds\Contracts\SocialFeedProvider -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\SocialFeeds;

final class SocialFeedProviderAdapter implements \Capell\SocialFeeds\Contracts\SocialFeedProvider
{
    public function __construct(private readonly \Capell\SocialFeeds\Contracts\SocialFeedProvider $backend) {}

    #[\Override]
    public function authStrategy(): \Capell\SocialFeeds\Enums\SocialAuthStrategy
    {
        return $this->backend->authStrategy();
    }

    #[\Override]
    public function credentialSchema(): array
    {
        return $this->backend->credentialSchema();
    }

    #[\Override]
    public function fetch(\Capell\SocialFeeds\Models\SocialFeedConnection $connection, int $limit): array
    {
        return $this->backend->fetch($connection, $limit);
    }

    #[\Override]
    public function key(): string
    {
        return $this->backend->key();
    }

    #[\Override]
    public function label(): string
    {
        return $this->backend->label();
    }
}

function registerSocialFeedProviderAdapter(\Capell\SocialFeeds\Contracts\SocialFeedProvider $backend): void
{
    app()->bind(SocialFeedProviderAdapter::class, static fn (): SocialFeedProviderAdapter => new SocialFeedProviderAdapter($backend));
    app()->bind(\Capell\SocialFeeds\Contracts\SocialFeedProvider::class, SocialFeedProviderAdapter::class);
}
```

## Contract `Capell\SocialFeeds\Contracts\SocialFeedProviderProvider`

<!-- example: contract Capell\SocialFeeds\Contracts\SocialFeedProviderProvider -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\SocialFeeds;

final class SocialFeedProviderProviderAdapter implements \Capell\SocialFeeds\Contracts\SocialFeedProviderProvider
{
    public function __construct(private readonly \Capell\SocialFeeds\Contracts\SocialFeedProviderProvider $backend) {}

    #[\Override]
    public function registerProviders(\Capell\SocialFeeds\Support\SocialFeedProviderRegistry $registry): void
    {
        $this->backend->registerProviders($registry);
    }
}

function registerSocialFeedProviderProviderAdapter(\Capell\SocialFeeds\Contracts\SocialFeedProviderProvider $backend): void
{
    app()->bind(SocialFeedProviderProviderAdapter::class, static fn (): SocialFeedProviderProviderAdapter => new SocialFeedProviderProviderAdapter($backend));
    app()->bind(\Capell\SocialFeeds\Contracts\SocialFeedProviderProvider::class, SocialFeedProviderProviderAdapter::class);
    app()->tag([SocialFeedProviderProviderAdapter::class], \Capell\SocialFeeds\Contracts\SocialFeedProviderProvider::TAG);
}
```

## Contract `Capell\SocialFeeds\Contracts\RefreshesSocialFeedCredentials`

A provider whose access token expires can also implement this contract. Capell never binds it: before each sync it checks whether the provider object implements it, asks when the saved token expires, and renews it once the token is inside the renewal window or the expiry is unknown. A provider that does not implement it is synced as it is. When your provider refuses the token, throw `SocialFeedReconnectRequiredException` so the connection is marked as needing a reconnect.

Register the provider through a `SocialFeedProviderProvider`, which the package discovers by its tag. Call the registration function from a service provider's `register()` method: the tag is read once, when the provider registry is first resolved, so a later registration is ignored.

<!-- example: contract Capell\SocialFeeds\Contracts\RefreshesSocialFeedCredentials -->

```php
<?php

declare(strict_types=1);

namespace App\CapellExamples\SocialFeeds;

final class ExpiringTokenProvider implements \Capell\SocialFeeds\Contracts\SocialFeedProvider, \Capell\SocialFeeds\Contracts\RefreshesSocialFeedCredentials
{
    #[\Override]
    public function key(): string
    {
        return 'example-network';
    }

    #[\Override]
    public function label(): string
    {
        return 'Example network';
    }

    #[\Override]
    public function authStrategy(): \Capell\SocialFeeds\Enums\SocialAuthStrategy
    {
        return \Capell\SocialFeeds\Enums\SocialAuthStrategy::OAuth2;
    }

    #[\Override]
    public function credentialSchema(): array
    {
        return ['access_token' => ['type' => 'password', 'required' => true]];
    }

    #[\Override]
    public function fetch(\Capell\SocialFeeds\Models\SocialFeedConnection $connection, int $limit): array
    {
        // Return one SocialFeedPostData per post, newest first, for up to $limit posts.
        return [];
    }

    #[\Override]
    public function credentialsExpireAt(\Capell\SocialFeeds\Models\SocialFeedConnection $connection): ?\Carbon\CarbonImmutable
    {
        $expiresAt = $connection->credentials['expires_at'] ?? null;

        return is_string($expiresAt) && $expiresAt !== '' ? \Carbon\CarbonImmutable::parse($expiresAt) : null;
    }

    #[\Override]
    public function refreshCredentials(\Capell\SocialFeeds\Models\SocialFeedConnection $connection): array
    {
        $credentials = $connection->credentials ?? [];
        $response = \Illuminate\Support\Facades\Http::asForm()->post('https://api.example.test/token/refresh', [
            'access_token' => $credentials['access_token'] ?? '',
        ]);

        if ($response->status() === 401) {
            throw new \Capell\SocialFeeds\Exceptions\SocialFeedReconnectRequiredException('The network rejected the saved token.');
        }

        // Return the complete replacement credentials, including the new expiry.
        return [
            ...$credentials,
            'access_token' => $response->throw()->json('access_token'),
            'expires_at' => \Carbon\CarbonImmutable::now()->addSeconds((int) $response->json('expires_in'))->toIso8601String(),
        ];
    }
}

final class ExampleProviders implements \Capell\SocialFeeds\Contracts\SocialFeedProviderProvider
{
    #[\Override]
    public function registerProviders(\Capell\SocialFeeds\Support\SocialFeedProviderRegistry $registry): void
    {
        $registry->register(new ExpiringTokenProvider);
    }
}

function registerExampleProviders(): void
{
    app()->tag([ExampleProviders::class], \Capell\SocialFeeds\Contracts\SocialFeedProviderProvider::TAG);
}
```

## Action `fetchRenderData`

<!-- example: action fetchRenderData -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\SocialFeeds;

function runFetchRenderData(\Capell\SocialFeeds\Data\SocialFeedWidgetConfigData $config): \Capell\SocialFeeds\Data\SocialFeedRenderData
{
    return \Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction::run($config);
}
```

## Action `syncConnection`

<!-- example: action syncConnection -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\SocialFeeds;

function runSyncConnection(\Capell\SocialFeeds\Models\SocialFeedConnection|int $connection, ?int $limit = null): int
{
    return \Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction::run($connection, $limit);
}
```

## Action `upsertItems`

<!-- example: action upsertItems -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\SocialFeeds;

function runUpsertItems(\Capell\SocialFeeds\Models\SocialFeedConnection $connection, array $posts): int
{
    return \Capell\SocialFeeds\Actions\UpsertSocialFeedItemsAction::run($connection, $posts);
}
```
