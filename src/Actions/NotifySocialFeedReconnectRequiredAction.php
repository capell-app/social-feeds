<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Tells the people who can edit a connection that its provider refused the saved credentials. It runs once when the
 * connection first needs reconnecting, not on every retry.
 *
 * @method static int run(SocialFeedConnection $connection)
 */
final class NotifySocialFeedReconnectRequiredAction
{
    use AsFake;
    use AsObject;

    /**
     * @return int How many people were notified.
     */
    public function handle(SocialFeedConnection $connection): int
    {
        if (! class_exists(Notification::class)) {
            return 0;
        }

        $recipients = $this->recipients($connection);

        if ($recipients === []) {
            return 0;
        }

        $notification = Notification::make()
            ->title(__('capell-social-feeds::package.notifications.reconnect_required_title', ['name' => $connection->name]))
            ->body(__('capell-social-feeds::package.notifications.reconnect_required_body'))
            ->icon('heroicon-o-exclamation-triangle')
            ->danger();

        try {
            $notification->actions([
                Action::make('open')
                    ->label(__('capell-social-feeds::package.notifications.reconnect_required_action'))
                    ->url(SocialFeedConnectionResource::getUrl('edit', ['record' => $connection]))
                    ->markAsRead(),
            ]);
        } catch (Throwable) {
            // The admin panel is not available (for example from the console), so send the message without a link.
        }

        foreach ($recipients as $recipient) {
            $notification->sendToDatabase($recipient);
        }

        return count($recipients);
    }

    /**
     * @return list<Authenticatable&Model>
     */
    private function recipients(SocialFeedConnection $connection): array
    {
        $model = config('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, User::class)) {
            return [];
        }

        $recipients = [];

        $model::query()->each(static function (User $user) use ($connection, &$recipients): void {
            if (Gate::forUser($user)->allows('update', $connection)) {
                $recipients[] = $user;
            }
        });

        return $recipients;
    }
}
