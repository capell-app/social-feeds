<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages;

use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;
use Override;

final class EditSocialFeedConnection extends EditRecord
{
    protected static string $resource = SocialFeedConnectionResource::class;

    /**
     * @return array<int, DeleteAction>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()
            ->modalHeading(__('capell-social-feeds::social_feed_connection.delete_modal.heading'))
            ->modalDescription(__('capell-social-feeds::social_feed_connection.delete_modal.description'))];
    }

    /**
     * The model leaves its credentials out of its array, so the address, handle and channel are added here. A saved
     * key or token stays on the server: its field is empty and says that one is saved.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['credentials'] = Arr::only($this->savedCredentials(), ['feed_url', 'handle', 'channel_id']);

        return $data;
    }

    /**
     * Keeps what the form does not show: a key or token whose field was left empty, and when that token runs out.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();
        $entered = array_filter(Arr::wrap($data['credentials'] ?? []), filled(...));
        $sameProvider = $record instanceof SocialFeedConnection && $record->provider === ($data['provider'] ?? null);
        $saved = $sameProvider ? $this->savedCredentials() : [];

        // The date belongs to the token it was saved with.
        if (isset($entered['access_token']) && $entered['access_token'] !== ($saved['access_token'] ?? null)) {
            unset($saved['expires_at']);
        }

        $data['credentials'] = [...$saved, ...$entered];

        return $data;
    }

    /**
     * Read again from the database, because the daily renewal can replace a token while the form is open.
     *
     * @return array<string, mixed>
     */
    private function savedCredentials(): array
    {
        $record = $this->getRecord();
        $current = $record instanceof SocialFeedConnection ? $record->fresh() : null;

        return $current instanceof SocialFeedConnection ? ($current->credentials ?? []) : [];
    }
}
