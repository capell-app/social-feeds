<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Models;

use Capell\Core\Concerns\HasCapellTable;
use Capell\Core\Models\Site;
use Capell\SocialFeeds\Actions\InvalidateSocialFeedRenderCacheAction;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;
use RuntimeException;

/**
 * @property int $id
 * @property int|null $site_id
 * @property string $provider
 * @property string $name
 * @property SocialFeedConnectionStatus $status
 * @property array<string, mixed>|null $credentials
 * @property array<string, mixed>|null $meta
 * @property list<string>|null $blocked_words
 * @property string|null $reconnect_fingerprint
 * @property CarbonImmutable|null $last_synced_at
 * @property string|null $sync_status
 * @property string|null $last_sync_error
 */
final class SocialFeedConnection extends Model
{
    use HasCapellTable;

    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'social_feed_connections';

    protected $guarded = ['id'];

    /** Credentials and their fingerprint never leave the model in an array, JSON or export. */
    protected $hidden = ['credentials', 'reconnect_fingerprint'];

    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /**
     * @return HasMany<SocialFeedItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SocialFeedItem::class, 'connection_id');
    }

    /** Whether the provider rejected the saved credentials and an editor must sign in again. */
    public function needsReconnect(): bool
    {
        return is_array($this->meta) && is_string($this->meta['reconnect_required_at'] ?? null) && $this->meta['reconnect_required_at'] !== '';
    }

    /**
     * A keyed hash (HMAC-SHA256 with the application key) of the saved credentials, so a later sync can tell whether
     * an editor replaced them. It cannot be reversed to the credentials and is stored only to be compared.
     *
     * The stored ciphertext is not used because encrypting the same value twice gives different bytes, which would
     * make an unchanged save look like a change.
     */
    public function credentialsFingerprint(): string
    {
        $key = config()->string('app.key');
        throw_if($key === '', RuntimeException::class, 'An application key is required to fingerprint credentials.');

        return hash_hmac('sha256', json_encode($this->credentials ?? [], JSON_THROW_ON_ERROR), $key);
    }

    public function isConnected(): bool
    {
        return $this->status === SocialFeedConnectionStatus::Connected;
    }

    /** Its blocked words, its site and the connection itself decide what a page shows, so a change makes those pages again. */
    #[Override]
    protected static function booted(): void
    {
        self::updated(static function (self $connection): void {
            if ($connection->wasChanged(['blocked_words', 'site_id'])) {
                $previousSiteId = $connection->getOriginal('site_id');
                self::refreshPages($connection, $connection->site_id, is_numeric($previousSiteId) ? (int) $previousSiteId : null);
            }
        });

        self::deleted(static function (self $connection): void {
            self::refreshPages($connection, $connection->site_id);
        });
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'meta' => 'array',
            'blocked_words' => 'array',
            'status' => SocialFeedConnectionStatus::class,
            'last_synced_at' => 'immutable_datetime',
            'last_sync_started_at' => 'immutable_datetime',
            'last_sync_queued_at' => 'immutable_datetime',
        ];
    }

    private static function refreshPages(self $connection, ?int ...$siteIds): void
    {
        $connection->getConnection()->afterCommit(static function () use ($siteIds): void {
            foreach (array_unique($siteIds) as $siteId) {
                InvalidateSocialFeedRenderCacheAction::run($siteId);
            }
        });
    }
}
