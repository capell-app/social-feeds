<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Support;

use Capell\Core\Support\Http\OutboundHttpRetry;
use Capell\SocialFeeds\Exceptions\SocialFeedRequestException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Reads JSON from a provider's own HTTPS API. The address is fixed by the provider driver, never by an editor, so
 * unlike an RSS address it needs no host check. Responses are size-limited and redirects are not followed, so a
 * token sent in a header or query string cannot be passed on to another host.
 */
final class SocialFeedJsonClient
{
    /**
     * @param  array<string, scalar>  $query
     * @param  array<string, string>  $headers
     * @return array<array-key, mixed>
     *
     * @throws SocialFeedRequestException When the provider answers with an error status.
     */
    public function get(string $url, array $query = [], array $headers = []): array
    {
        throw_unless(str_starts_with($url, 'https://'), InvalidArgumentException::class, 'Social feed API requests must use HTTPS.');

        $maxBytes = config('capell-social-feeds.max_response_bytes', 2 * 1024 * 1024);
        throw_unless(is_int($maxBytes) && $maxBytes > 0, InvalidArgumentException::class, 'Social feed response limit must be a positive number of bytes.');

        $response = OutboundHttpRetry::fromConfig('capell-social-feeds.http')
            ->apply(
                Http::timeout(config()->integer('capell-social-feeds.http_timeout', 10))
                    ->connectTimeout(config()->integer('capell-social-feeds.http_connect_timeout', 3))
                    ->withoutRedirecting()
                    ->withHeaders($headers)
                    ->withOptions([
                        'on_headers' => static function (ResponseInterface $response) use ($maxBytes): void {
                            throw_if((int) $response->getHeaderLine('Content-Length') > $maxBytes, RuntimeException::class, 'Social feed response exceeds the byte limit.');
                        },
                    ])
                    ->acceptJson(),
            )
            ->get($url, $query);

        $body = $response->body();
        throw_if(strlen($body) > $maxBytes, RuntimeException::class, 'Social feed response exceeds the byte limit.');

        // The status goes in the message; the URL and query string, which may carry a token, never do.
        if (! $response->successful()) {
            $error = $response->json('error');
            $error = is_array($error) ? $error : [];
            $errors = is_array($error['errors'] ?? null) ? $error['errors'] : [];
            $firstError = $errors[0] ?? null;
            $firstReason = is_array($firstError) ? ($firstError['reason'] ?? null) : null;

            throw new SocialFeedRequestException(
                __('capell-social-feeds::package.errors.http_failed', ['status' => $response->status()]),
                $response->status(),
                is_int($error['code'] ?? null) ? $error['code'] : null,
                is_string($firstReason) ? $firstReason : null,
            );
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(__('capell-social-feeds::package.errors.invalid_json'), previous: $exception);
        }

        throw_unless(is_array($decoded), RuntimeException::class, __('capell-social-feeds::package.errors.invalid_json'));

        return $decoded;
    }
}
