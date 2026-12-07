<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages;

use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Override;

final class ListSocialFeedConnections extends ListRecords
{
    protected static string $resource = SocialFeedConnectionResource::class;

    /** @return array<string, Tab> */
    #[Override]
    public function getTabs(): array
    {
        $needsAttention = SocialFeedConnectionResource::getEloquentQuery()
            ->reorder()
            ->where('status', SocialFeedConnectionStatus::Error)
            ->count();

        return [
            'all' => Tab::make(__('capell-admin::generic.all')),
            'needs_attention' => Tab::make(__('capell-social-feeds::package.tabs.needs_attention'))
                ->badge($needsAttention ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', SocialFeedConnectionStatus::Error)),
            'connected' => Tab::make(__('capell-social-feeds::package.statuses.connected'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', SocialFeedConnectionStatus::Connected)),
        ];
    }

    /**
     * @return array<int, CreateAction>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
