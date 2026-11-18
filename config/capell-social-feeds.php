<?php

declare(strict_types=1);

return [
    'enabled' => env('CAPELL_SOCIAL_FEEDS_ENABLED', true),
    'http_timeout' => (int) env('CAPELL_SOCIAL_FEEDS_HTTP_TIMEOUT', 10),
    'http_connect_timeout' => (int) env('CAPELL_SOCIAL_FEEDS_HTTP_CONNECT_TIMEOUT', 3),
    'max_response_bytes' => 2 * 1024 * 1024,
    // Outbound retry policy for feed reads, which are idempotent GETs.
    'http' => [
        'retry_times' => (int) env('CAPELL_SOCIAL_FEEDS_HTTP_RETRY_TIMES', 3),
        'retry_delay_ms' => (int) env('CAPELL_SOCIAL_FEEDS_HTTP_RETRY_DELAY_MS', 500),
        'retry_after_max_ms' => (int) env('CAPELL_SOCIAL_FEEDS_HTTP_RETRY_AFTER_MAX_MS', 60000),
    ],
    // Days before an access token expires at which a sync exchanges it for a fresh one.
    'token_refresh_days' => (int) env('CAPELL_SOCIAL_FEEDS_TOKEN_REFRESH_DAYS', 14),
    'allow_private_feed_urls' => false,
    'default_limit' => (int) env('CAPELL_SOCIAL_FEEDS_DEFAULT_LIMIT', 12),
    'max_limit' => (int) env('CAPELL_SOCIAL_FEEDS_MAX_LIMIT', 48),
    'render_cache_ttl_seconds' => (int) env('CAPELL_SOCIAL_FEEDS_RENDER_CACHE_TTL_SECONDS', 60),
    'retention_items' => (int) env('CAPELL_SOCIAL_FEEDS_RETENTION_ITEMS', 200),
    'sync_schedule_enabled' => (bool) env('CAPELL_SOCIAL_FEEDS_SYNC_SCHEDULE_ENABLED', false),
    'stale_sync_minutes' => (int) env('CAPELL_SOCIAL_FEEDS_STALE_SYNC_MINUTES', 180),
];
