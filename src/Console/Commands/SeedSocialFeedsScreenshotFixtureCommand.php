<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Console\Commands;

use Capell\SocialFeeds\Actions\SeedSocialFeedsScreenshotFixtureAction;
use Illuminate\Console\Command;
use Throwable;

final class SeedSocialFeedsScreenshotFixtureCommand extends Command
{
    protected $signature = 'capell:social-feeds-screenshot-fixture {--force : Confirm an intentional disposable screenshot seed}';

    protected $description = 'Seed Social Feeds record state for an explicit disposable screenshot run';

    public function handle(): int
    {
        if (! $this->option('force')) {
            $this->error('Refusing to seed screenshot fixtures without --force.');

            return self::FAILURE;
        }

        try {
            $count = SeedSocialFeedsScreenshotFixtureAction::run();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Social Feeds screenshot fixture initialized with %d cached items.', $count));

        return self::SUCCESS;
    }
}
