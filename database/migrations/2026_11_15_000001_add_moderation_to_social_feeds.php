<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connections = TableName::resolve('social_feed_connections');
        $items = TableName::resolve('social_feed_items');

        if (Schema::hasTable($connections) && ! Schema::hasColumn($connections, 'blocked_words')) {
            Schema::table($connections, function (Blueprint $table): void {
                $table->json('blocked_words')->nullable();
            });
        }

        // A keyed hash of the credentials a provider refused. It is compared, never read back.
        if (Schema::hasTable($connections) && ! Schema::hasColumn($connections, 'reconnect_fingerprint')) {
            Schema::table($connections, function (Blueprint $table): void {
                $table->string('reconnect_fingerprint', 64)->nullable();
            });
        }

        if (Schema::hasTable($items)) {
            Schema::table($items, function (Blueprint $table) use ($items): void {
                if (! Schema::hasColumn($items, 'hidden_at')) {
                    $table->timestamp('hidden_at')->nullable()->default(null);
                }

                if (! Schema::hasColumn($items, 'pinned_at')) {
                    $table->timestamp('pinned_at')->nullable()->default(null);
                }
            });
        }
    }

    public function down(): void
    {
        $connections = TableName::resolve('social_feed_connections');
        $items = TableName::resolve('social_feed_items');

        if (Schema::hasTable($connections)) {
            $columns = array_values(array_filter(['blocked_words', 'reconnect_fingerprint'], static fn (string $column): bool => Schema::hasColumn($connections, $column)));

            if ($columns !== []) {
                Schema::table($connections, function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable($items)) {
            Schema::table($items, function (Blueprint $table) use ($items): void {
                $columns = array_values(array_filter(['hidden_at', 'pinned_at'], static fn (string $column): bool => Schema::hasColumn($items, $column)));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
