<?php

declare(strict_types=1);

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;

// The optional sync schedule scenario; the parity test and the baseline generator share this file.
return static function (Application $app): void {
    $app->instance('installed-runtime.scenario', 'sync-enabled');
    $app->make(Repository::class)->set('capell-social-feeds.sync_schedule_enabled', true);
};
