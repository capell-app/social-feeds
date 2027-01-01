<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Providers\Drivers;

use Capell\Core\Exceptions\OutboundRequestRefusedException;
use Capell\Core\Support\Http\OutboundHttp;
use Capell\Core\Support\Http\OutboundHttpPolicy;
use Capell\Core\Support\Http\OutboundHttpRetry;
use Capell\SocialFeeds\Contracts\SocialFeedProvider;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Data\SocialFeedResponseLimitData;
use Capell\SocialFeeds\Enums\SocialAuthStrategy;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Support\SocialFeedResponseFilter;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Override;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

final class RssFeedProvider implements SocialFeedProvider
{
    private const int COLUMN_LENGTH = 255;

    #[Override]
    public function key(): string
    {
        return 'rss';
    }

    #[Override]
    public function label(): string
    {
        return 'RSS / Atom';
    }

    #[Override]
    public function authStrategy(): SocialAuthStrategy
    {
        return SocialAuthStrategy::None;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function credentialSchema(): array
    {
        return [
            'feed_url' => [
                'type' => 'url',
                'required' => true,
            ],
        ];
    }

    /**
     * @return array<int, SocialFeedPostData>
     */
    #[Override]
    public function fetch(SocialFeedConnection $connection, int $limit): array
    {
        $feedUrl = Arr::get($connection->credentials ?? [], 'feed_url');

        throw_if(! is_string($feedUrl) || $feedUrl === '', InvalidArgumentException::class, __('capell-social-feeds::package.errors.feed_url_required'));

        $port = $this->validatedPort($feedUrl);
        $allowPrivate = (bool) config('capell-social-feeds.allow_private_feed_urls', false);
        $maxBytes = config('capell-social-feeds.max_response_bytes', 2 * 1024 * 1024);
        throw_unless(is_int($maxBytes) && $maxBytes > 0, InvalidArgumentException::class, 'Social feed response limit must be a positive number of bytes.');

        $budget = new SocialFeedResponseLimitData($maxBytes);
        $buffer = $this->boundedSink($budget);

        // Fetching a feed is an idempotent read, so retrying a throttled or briefly
        // unavailable host is safe.
        try {
            $response = OutboundHttpRetry::fromConfig('capell-social-feeds.http')
                ->apply(
                    $this->transport($allowPrivate, $port, $maxBytes)
                        ->beforeSending(static function () use ($budget, $buffer): void {
                            $budget->receivedBytes = 0;
                            $budget->exceeded = false;
                            ftruncate($buffer, 0);
                            rewind($buffer);
                        })
                        ->withOptions(['sink' => $buffer])
                        ->accept('application/rss+xml, application/atom+xml, application/xml, text/xml'),
                )
                ->get($feedUrl);
        } catch (Throwable $exception) {
            if (is_resource($buffer)) {
                fclose($buffer);
            }
            if ($budget->exceeded || ($exception instanceof OutboundRequestRefusedException && $exception->reason === OutboundRequestRefusedException::REASON_SIZE)) {
                throw new RuntimeException(__('capell-social-feeds::package.errors.too_large'), previous: $exception);
            }
            if ($exception instanceof OutboundRequestRefusedException) {
                throw new InvalidArgumentException($exception->reason === OutboundRequestRefusedException::REASON_UNRESOLVED
                    ? __('capell-social-feeds::package.errors.host_unknown')
                    : __('capell-social-feeds::package.errors.host_not_allowed'), previous: $exception);
            }

            // Its message names the whole address, which can carry a private key, and what is thrown here goes to the log.
            throw_if($exception instanceof ConnectionException, RuntimeException::class, __('capell-social-feeds::package.errors.unreachable'));

            throw $exception;
        }
        throw_if($budget->exceeded, RuntimeException::class, __('capell-social-feeds::package.errors.too_large'));

        throw_if($response->redirect(), RuntimeException::class, __('capell-social-feeds::package.errors.moved'));
        throw_unless($response->successful(), RuntimeException::class, __('capell-social-feeds::package.errors.http_failed', ['status' => $response->status()]));

        // Read at most the limit plus one byte too: HTTP fakes/custom handlers may not use the sink.
        $stream = $response->toPsrResponse()->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';
        try {
            while (! $stream->eof()) {
                $body .= $stream->read(min(8192, $maxBytes + 1 - strlen($body)));
                throw_if(strlen($body) > $maxBytes, RuntimeException::class, __('capell-social-feeds::package.errors.too_large'));
            }
        } finally {
            $stream->close();
            if (is_resource($buffer)) {
                fclose($buffer);
            }
        }

        return array_slice($this->parseFeed($body, $connection->name), 0, $limit);
    }

    /** @return resource */
    private function boundedSink(SocialFeedResponseLimitData $budget): mixed
    {
        if (! in_array(SocialFeedResponseFilter::NAME, stream_get_filters(), true)) {
            throw_unless(stream_filter_register(SocialFeedResponseFilter::NAME, SocialFeedResponseFilter::class), RuntimeException::class, 'Unable to register social feed response limit.');
        }
        $buffer = Utils::tryFopen('php://temp', 'w+');
        throw_if(stream_filter_append($buffer, SocialFeedResponseFilter::NAME, STREAM_FILTER_WRITE, $budget) === false, RuntimeException::class, 'Unable to bound social feed response.');

        return $buffer;
    }

    /**
     * Validates the feed URL and returns its port. Host-label refusal happens here
     * because "localhost" may never be fetched, whatever a resolver answers for it.
     */
    private function validatedPort(string $url): int
    {
        $parts = parse_url($url);

        throw_if(! is_array($parts), InvalidArgumentException::class, __('capell-social-feeds::package.errors.address_invalid'));

        $scheme = is_string($parts['scheme'] ?? null) ? strtolower($parts['scheme']) : null;
        $host = is_string($parts['host'] ?? null) ? strtolower($parts['host']) : null;

        throw_if(! in_array($scheme, ['https', 'http'], true) || $host === null || $host === '', InvalidArgumentException::class, __('capell-social-feeds::package.errors.address_invalid'));
        throw_if(! (bool) config('capell-social-feeds.allow_private_feed_urls', false) && $this->isPrivateHostLabel($host), InvalidArgumentException::class, __('capell-social-feeds::package.errors.host_not_allowed'));

        $port = $parts['port'] ?? null;

        if (is_int($port) && $port > 0 && $port <= 65535) {
            return $port;
        }

        return $scheme === 'https' ? 443 : 80;
    }

    /**
     * The guarded client pins the connection to a checked public address, refuses
     * redirects and aborts oversized responses. Only the explicit
     * allow_private_feed_urls opt-in, meant for feeds on an internal network,
     * uses an unguarded client with the same timeouts and byte limit.
     */
    private function transport(bool $allowPrivate, int $port, int $maxBytes): PendingRequest
    {
        $timeoutSeconds = max(1, (int) config('capell-social-feeds.http_timeout', 10));
        $connectTimeoutSeconds = max(1, (int) config('capell-social-feeds.http_connect_timeout', 3));

        if (! $allowPrivate) {
            return OutboundHttp::guarded(new OutboundHttpPolicy(
                schemes: ['https', 'http'],
                ports: [$port],
                maxBytes: $maxBytes,
                connectTimeoutSeconds: $connectTimeoutSeconds,
                timeoutSeconds: $timeoutSeconds,
            ));
        }

        return Http::timeout($timeoutSeconds)
            ->connectTimeout($connectTimeoutSeconds)
            ->withoutRedirecting()
            ->withOptions([
                'on_headers' => static function (ResponseInterface $response) use ($maxBytes): void {
                    throw_if((int) $response->getHeaderLine('Content-Length') > $maxBytes, RuntimeException::class, __('capell-social-feeds::package.errors.too_large'));
                },
            ]);
    }

    private function isPrivateHostLabel(string $host): bool
    {
        return in_array($host, ['localhost', 'localhost.localdomain'], true) || str_ends_with($host, '.localhost');
    }

    /**
     * @return array<int, SocialFeedPostData>
     */
    private function parseFeed(string $xml, string $fallbackAuthor): array
    {
        $previousEntityLoader = libxml_disable_entity_loader(true);
        $previousErrors = libxml_use_internal_errors(true);

        try {
            $feed = simplexml_load_string(trim($xml), SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
            libxml_disable_entity_loader($previousEntityLoader);
        }

        throw_unless($feed instanceof SimpleXMLElement, InvalidArgumentException::class, __('capell-social-feeds::package.errors.invalid_xml'));

        if ($feed->getName() === 'rss' && isset($feed->channel)) {
            return $this->parseRssItems($feed, $fallbackAuthor);
        }

        if ($feed->getName() === 'feed') {
            return $this->parseAtomEntries($feed, $fallbackAuthor);
        }

        throw new InvalidArgumentException(__('capell-social-feeds::package.errors.unsupported_xml'));
    }

    /**
     * @return array<int, SocialFeedPostData>
     */
    private function parseRssItems(SimpleXMLElement $feed, string $fallbackAuthor): array
    {
        $items = [];

        foreach ($feed->channel->item as $item) {
            $link = $this->sanitizePublicHttpUrl((string) $item->link);
            $guid = trim((string) $item->guid);
            $description = trim(strip_tags((string) $item->description));
            $mediaUrl = $this->firstMediaUrl($item);
            $text = trim((string) $item->title) ?: $description;
            $published = trim((string) $item->pubDate);

            $items[] = new SocialFeedPostData(
                externalId: $this->externalId($guid, $link, $published . "\n" . $text),
                type: $mediaUrl !== null ? SocialFeedItemType::Image : ($link !== null ? SocialFeedItemType::Link : SocialFeedItemType::Text),
                text: $text,
                permalink: $link,
                mediaUrl: $mediaUrl,
                thumbnailUrl: $mediaUrl,
                authorName: $this->authorName((string) $item->author, $fallbackAuthor),
                publishedAt: $this->parseDate($published),
                raw: ['source' => 'rss'],
            );
        }

        return $items;
    }

    /**
     * @return array<int, SocialFeedPostData>
     */
    private function parseAtomEntries(SimpleXMLElement $feed, string $fallbackAuthor): array
    {
        $items = [];

        foreach ($feed->entry as $entry) {
            $link = $this->atomLink($entry);
            $id = trim((string) $entry->id);
            $text = trim((string) $entry->title) ?: trim(strip_tags((string) ($entry->summary ?: $entry->content)));
            $published = trim((string) ($entry->published ?: $entry->updated));

            $items[] = new SocialFeedPostData(
                externalId: $this->externalId($id, $link, $published . "\n" . $text),
                type: $link !== null ? SocialFeedItemType::Link : SocialFeedItemType::Text,
                text: $text,
                permalink: $link,
                authorName: $this->authorName((string) $entry->author->name, $fallbackAuthor),
                publishedAt: $this->parseDate($published),
                raw: ['source' => 'atom'],
            );
        }

        return $items;
    }

    /**
     * What tells a post apart from the others at the next fetch. An address longer than its column is kept as its digest;
     * a post with neither ID nor address is known by its date and words.
     */
    private function externalId(string $id, ?string $link, string $content): string
    {
        $externalId = $id !== '' ? $id : ($link ?? hash('sha256', $content));

        return mb_strlen($externalId) > self::COLUMN_LENGTH ? hash('sha256', $externalId) : $externalId;
    }

    private function authorName(string $author, string $fallback): string
    {
        return mb_substr(trim($author) ?: $fallback, 0, self::COLUMN_LENGTH);
    }

    private function firstMediaUrl(SimpleXMLElement $item): ?string
    {
        foreach ($item->enclosure as $enclosure) {
            $type = strtolower((string) $enclosure->attributes()['type']);

            // A podcast's sound file, or a document, is neither a picture nor a video.
            if ($type === '' || Str::startsWith($type, ['image/', 'video/'])) {
                return $this->sanitizePublicHttpUrl((string) $enclosure->attributes()['url']);
            }
        }

        $media = $item->children('media', true);

        if (property_exists($media, 'content') && $media->content !== null) {
            $url = (string) $media->content->attributes()['url'];

            return $this->sanitizePublicHttpUrl($url);
        }

        return null;
    }

    private function atomLink(SimpleXMLElement $entry): ?string
    {
        foreach ($entry->link as $link) {
            $href = (string) $link->attributes()['href'];

            $url = $this->sanitizePublicHttpUrl($href);

            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    private function sanitizePublicHttpUrl(string $value): ?string
    {
        $url = trim($value);

        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = is_string($parts['scheme'] ?? null) ? strtolower($parts['scheme']) : null;
        $host = is_string($parts['host'] ?? null) ? $parts['host'] : null;

        return in_array($scheme, ['http', 'https'], true) && $host !== null && $host !== '' ? $url : null;
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
