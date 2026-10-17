<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;

return static function (Application $app): void {
    $app->make('config')->set('capell-social-feeds.sync_schedule_enabled', true);
};
