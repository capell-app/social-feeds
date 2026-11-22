<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Console\Commands;

use Capell\SocialFeeds\Actions\RenewExpiringSocialFeedCredentialsAction;
use Illuminate\Console\Command;
use Override;

final class RenewSocialFeedCredentialsCommand extends Command
{
    protected $signature = 'capell:social-feeds:renew-credentials';

    protected $description = 'Renew Social Feeds access tokens that are close to expiring.';

    #[Override]
    public function getDescription(): string
    {
        return (string) __('capell-social-feeds::package.commands.renew.description');
    }

    public function handle(): int
    {
        $due = RenewExpiringSocialFeedCredentialsAction::run();

        $this->components->info((string) trans_choice(
            'capell-social-feeds::package.commands.renew.completed',
            $due,
            ['count' => $due],
        ));

        return self::SUCCESS;
    }
}
