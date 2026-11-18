<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Models;

use Capell\Core\Concerns\HasCapellTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property int $id
 * @property int $connection_id
 * @property string $provider
 * @property string $external_id
 * @property string $type
 * @property string|null $text
 * @property string|null $permalink
 * @property string|null $media_url
 * @property string|null $thumbnail_url
 * @property string|null $author_name
 * @property string|null $author_avatar_url
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $hidden_at
 * @property CarbonImmutable|null $pinned_at
 */
final class SocialFeedItem extends Model
{
    use HasCapellTable;

    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'social_feed_items';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<SocialFeedConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(SocialFeedConnection::class, 'connection_id');
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'raw' => 'array',
            'published_at' => 'immutable_datetime',
            'hidden_at' => 'immutable_datetime',
            'pinned_at' => 'immutable_datetime',
        ];
    }
}
