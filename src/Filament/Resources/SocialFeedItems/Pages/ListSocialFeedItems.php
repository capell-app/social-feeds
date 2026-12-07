<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Filament\Resources\SocialFeedItems\Pages;

use Capell\SocialFeeds\Filament\Resources\SocialFeedItems\SocialFeedItemResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Override;

final class ListSocialFeedItems extends ListRecords
{
    protected static string $resource = SocialFeedItemResource::class;

    /** @return array<string, Tab> */
    #[Override]
    public function getTabs(): array
    {
        $hidden = SocialFeedItemResource::getEloquentQuery()
            ->setEagerLoads([])
            ->reorder()
            ->whereNotNull('hidden_at')
            ->count();

        return [
            'all' => Tab::make(__('capell-admin::generic.all')),
            'hidden' => Tab::make(__('capell-social-feeds::package.tabs.hidden'))
                ->badge($hidden ?: null)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('hidden_at')),
            'pinned' => Tab::make(__('capell-social-feeds::package.tabs.pinned'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('pinned_at')),
        ];
    }
}
