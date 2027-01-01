<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Filament\Resources\SocialFeedItems;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\SocialFeeds\Actions\HideSocialFeedItemAction;
use Capell\SocialFeeds\Actions\PinSocialFeedItemAction;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Filament\Clusters\SocialFeedsCluster;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Capell\SocialFeeds\Filament\Resources\SocialFeedItems\Pages\ListSocialFeedItems;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Providers\SocialFeedsServiceProvider;
use Filament\Actions\Action;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Override;

final class SocialFeedItemResource extends Resource
{
    protected static ?string $cluster = SocialFeedsCluster::class;

    protected static ?string $slug = 'items';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $recordTitleAttribute = 'external_id';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('capell-social-feeds::package.resources.items'))
                ->schema([]),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('connection.name')->label(__('capell-social-feeds::package.fields.connection'))->searchable()->sortable(),
            TextColumn::make('provider')->label(__('capell-social-feeds::package.fields.provider'))->badge()->sortable()
                ->formatStateUsing(static fn (string $state): string => SocialFeedConnectionResource::providerOptions()[$state] ?? $state),
            TextColumn::make('type')->label(__('capell-social-feeds::package.fields.type'))->badge()->sortable()
                ->formatStateUsing(static fn (string $state): string => SocialFeedItemType::tryFrom($state) === null ? $state : Lang::string('capell-social-feeds::package.types.' . $state)),
            TextColumn::make('text')->label(__('capell-social-feeds::package.fields.text'))->limit(96)->searchable(),
            TextColumn::make('author_name')->label(__('capell-social-feeds::package.fields.author'))->searchable()->toggleable(),
            TextColumn::make('published_at')->label(__('capell-social-feeds::package.fields.published_at'))->dateTime()->sortable(),
            IconColumn::make('pinned_at')->label(__('capell-social-feeds::package.fields.pinned'))->boolean()
                ->state(static fn (SocialFeedItem $record): bool => $record->pinned_at !== null)->sortable(),
            IconColumn::make('hidden_at')->label(__('capell-social-feeds::package.fields.hidden'))->boolean()
                ->state(static fn (SocialFeedItem $record): bool => $record->hidden_at !== null)->sortable(),
            TextColumn::make('permalink')->label(__('capell-social-feeds::package.fields.permalink'))->limit(56)->copyable()->toggleable(),
        ])->recordActions([
            self::toggleAction('pin', 'pinned_at', 'heroicon-o-bookmark', static fn (SocialFeedItem $record, bool $on): SocialFeedItem => PinSocialFeedItemAction::run($record, $on)),
            self::toggleAction('hide', 'hidden_at', 'heroicon-o-eye-slash', static fn (SocialFeedItem $record, bool $on): SocialFeedItem => HideSocialFeedItemAction::run($record, $on)),
        ]);
    }

    #[Override]
    public static function getModel(): string
    {
        return SocialFeedItem::class;
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('connection', static fn (Builder $query): Builder => SiteScope::applyForCurrentActor($query, denyWhenMissingActor: true))
            ->with('connection');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-social-feeds::package.resources.items');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(SocialFeedsServiceProvider::$packageName);
    }

    /**
     * @return array<string, PageRegistration>
     */
    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListSocialFeedItems::route('/'),
        ];
    }

    /**
     * One button that switches a moderation flag on or off, labelled for the state the post is in.
     *
     * @param  callable(SocialFeedItem, bool): SocialFeedItem  $apply
     */
    private static function toggleAction(string $name, string $column, string $icon, callable $apply): Action
    {
        return Action::make($name)
            ->label(static fn (SocialFeedItem $record): string => __('capell-social-feeds::package.actions.' . ($record->{$column} === null ? $name : 'un' . $name)))
            ->icon($icon)
            ->authorize('update')
            ->action(static function (SocialFeedItem $record) use ($apply, $column): void {
                Gate::authorize('update', $record);
                $apply($record, $record->{$column} === null);
            });
    }
}
