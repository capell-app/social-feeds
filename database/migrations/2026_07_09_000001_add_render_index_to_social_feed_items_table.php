<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'social_feed_items';

    private const string INDEX = 'social_feed_items_connection_published_idx';

    public function up(): void
    {
        if (! Schema::hasTable(TableName::resolve(self::TABLE)) || Schema::hasIndex(TableName::resolve(self::TABLE), TableName::namedIndex('social_feed_items', self::INDEX))) {
            return;
        }

        Schema::table(TableName::resolve(self::TABLE), function (Blueprint $table): void {
            $table->index(['connection_id', 'published_at'], TableName::namedIndex('social_feed_items', self::INDEX));
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(TableName::resolve(self::TABLE)) || ! Schema::hasIndex(TableName::resolve(self::TABLE), TableName::namedIndex('social_feed_items', self::INDEX))) {
            return;
        }

        Schema::table(TableName::resolve(self::TABLE), function (Blueprint $table): void {
            $table->dropIndex(TableName::namedIndex('social_feed_items', self::INDEX));
        });
    }
};
