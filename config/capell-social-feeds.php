<?php

declare(strict_types=1);

return [
    'enabled' => env('CAPELL_SOCIAL_FEEDS_ENABLED', true),
    'http_timeout' => (int) env('CAPELL_SOCIAL_FEEDS_HTTP_TIMEOUT', 10),
    'http_connect_timeout' => (int) env('CAPELL_SOCIAL_FEEDS_HTTP_CONNECT_TIMEOUT', 3),
    'allow_private_feed_urls' => false,
    'default_limit' => (int) env('CAPELL_SOCIAL_FEEDS_DEFAULT_LIMIT', 12),
    'max_limit' => (int) env('CAPELL_SOCIAL_FEEDS_MAX_LIMIT', 48),
    'render_cache_ttl_seconds' => (int) env('CAPELL_SOCIAL_FEEDS_RENDER_CACHE_TTL_SECONDS', 60),
    'retention_items' => (int) env('CAPELL_SOCIAL_FEEDS_RETENTION_ITEMS', 200),
    'sync_schedule_enabled' => (bool) env('CAPELL_SOCIAL_FEEDS_SYNC_SCHEDULE_ENABLED', false),
    'stale_sync_minutes' => (int) env('CAPELL_SOCIAL_FEEDS_STALE_SYNC_MINUTES', 180),
];
