<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Filament\Resources\SocialFeedConnections;

use BackedEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Components\Forms\SiteSelect;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\CreateSocialFeedConnection;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\EditSocialFeedConnection;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\ListSocialFeedConnections;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Providers\SocialFeedsServiceProvider;
use Capell\SocialFeeds\Support\SocialFeedProviderRegistry;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Override;

final class SocialFeedConnectionResource extends Resource
{
    protected static ?string $slug = 'social-feeds/connections';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShare;

    protected static ?string $recordTitleAttribute = 'name';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('capell-social-feeds::package.resources.connections'))
                ->schema([
                    TextInput::make('name')->label(__('capell-social-feeds::package.fields.name'))->required()->maxLength(255),
                    Select::make('provider')->label(__('capell-social-feeds::package.fields.provider'))->options(self::providerOptions())->required(),
                    Select::make('status')->label(__('capell-social-feeds::package.fields.status'))->options(self::statusOptions())->required()->default(SocialFeedConnectionStatus::Connected->value),
                    SiteSelect::make('site_id')->label(__('capell-social-feeds::package.fields.site_id')),
                    TextInput::make('credentials.feed_url')->label(__('capell-social-feeds::package.fields.feed_url'))->url()->maxLength(2048)
                        ->helperText(__('capell-social-feeds::package.fields.feed_url_help'))
                        ->visible(static fn (Get $get): bool => self::usesField($get('provider'), 'feed_url')),
                    TextInput::make('credentials.handle')->label(__('capell-social-feeds::package.fields.handle'))
                        ->helperText(__('capell-social-feeds::package.fields.handle_help'))->maxLength(255)
                        ->visible(static fn (Get $get): bool => self::usesField($get('provider'), 'handle')),
                    TextInput::make('credentials.channel_id')->label(__('capell-social-feeds::package.fields.channel_id'))
                        ->helperText(__('capell-social-feeds::package.fields.channel_id_help'))->maxLength(255)
                        ->visible(static fn (Get $get): bool => self::usesField($get('provider'), 'channel_id')),
                    TextInput::make('credentials.api_key')->label(__('capell-social-feeds::package.fields.api_key'))->password()->revealable()->maxLength(2048)
                        ->visible(static fn (Get $get): bool => self::usesField($get('provider'), 'api_key')),
                    TextInput::make('credentials.access_token')->label(__('capell-social-feeds::package.fields.access_token'))
                        ->helperText(__('capell-social-feeds::package.fields.access_token_help'))->password()->revealable()->maxLength(2048)
                        ->visible(static fn (Get $get): bool => self::usesField($get('provider'), 'access_token')),
                    TagsInput::make('blocked_words')->label(__('capell-social-feeds::package.fields.blocked_words'))
                        ->helperText(__('capell-social-feeds::package.fields.blocked_words_help'))->columnSpanFull(),
                    KeyValue::make('meta')->label(__('capell-social-feeds::package.fields.meta'))->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label(__('capell-social-feeds::package.fields.name'))->searchable()->sortable(),
            TextColumn::make('provider')->label(__('capell-social-feeds::package.fields.provider'))->badge()->sortable(),
            TextColumn::make('status')->label(__('capell-social-feeds::package.fields.status'))->badge()->sortable(),
            TextColumn::make('sync_status')->label(__('capell-social-feeds::package.fields.sync_status'))->badge()->sortable(),
            TextColumn::make('items_count')->label(__('capell-social-feeds::package.fields.items'))->counts('items')->numeric()->sortable(),
            TextColumn::make('last_synced_at')->label(__('capell-social-feeds::package.fields.last_synced_at'))->dateTime()->sortable(),
            TextColumn::make('reconnect')->label(__('capell-social-feeds::package.fields.reconnect'))->badge()->color('danger')
                ->state(static fn (SocialFeedConnection $record): ?string => $record->needsReconnect() ? Lang::string('capell-social-feeds::package.statuses.reconnect_required') : null),
            TextColumn::make('last_sync_error')->label(__('capell-social-feeds::package.fields.last_sync_error'))->limit(80)->toggleable(),
        ])->recordActions([
            EditAction::make(),
            self::syncNowAction(),
        ]);
    }

    #[Override]
    public static function getModel(): string
    {
        return SocialFeedConnection::class;
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return SiteScope::applyForCurrentActor(parent::getEloquentQuery(), denyWhenMissingActor: true)->withCount('items');
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Marketing;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-social-feeds::package.resources.connections');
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
            'index' => ListSocialFeedConnections::route('/'),
            'create' => CreateSocialFeedConnection::route('/create'),
            'edit' => EditSocialFeedConnection::route('/{record}/edit'),
        ];
    }

    /** Whether the chosen provider reads the named credential, so the form shows only the fields that take effect. */
    private static function usesField(mixed $provider, string $field): bool
    {
        if (! is_string($provider) || $provider === '') {
            return false;
        }

        $driver = resolve(SocialFeedProviderRegistry::class)->get($provider);

        return $driver !== null && array_key_exists($field, $driver->credentialSchema());
    }

    /**
     * @return array<string, string>
     */
    private static function providerOptions(): array
    {
        return collect(resolve(SocialFeedProviderRegistry::class)->all())
            ->mapWithKeys(static fn (mixed $provider, string $key): array => [$key => $provider->label()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return [
            SocialFeedConnectionStatus::Connected->value => __('capell-social-feeds::package.statuses.connected'),
            SocialFeedConnectionStatus::Disconnected->value => __('capell-social-feeds::package.statuses.disconnected'),
            SocialFeedConnectionStatus::Error->value => __('capell-social-feeds::package.statuses.error'),
            SocialFeedConnectionStatus::Pending->value => __('capell-social-feeds::package.statuses.pending'),
        ];
    }

    private static function syncNowAction(): Action
    {
        return Action::make('sync_now')
            ->label(static fn (SocialFeedConnection $record): string => __('capell-social-feeds::package.actions.' . ($record->status === SocialFeedConnectionStatus::Error ? 'retry_sync' : 'sync_now')))
            ->authorize('update')
            ->disabled(static fn (SocialFeedConnection $record): bool => ! in_array($record->status, [SocialFeedConnectionStatus::Connected, SocialFeedConnectionStatus::Error], true))
            ->tooltip(static fn (SocialFeedConnection $record): ?string => in_array($record->status, [SocialFeedConnectionStatus::Connected, SocialFeedConnectionStatus::Error], true) ? null : Lang::string('capell-social-feeds::package.notifications.connection_sync_skipped'))
            ->icon('heroicon-o-arrow-path')
            ->action(function (SocialFeedConnection $record): void {
                Gate::authorize('update', $record);
                $result = resolve(SyncSocialFeedConnectionAction::class)->sync($record, retryFailed: true);

                if ($result->outcome !== SocialFeedSyncOutcome::Succeeded) {
                    $failed = in_array($result->outcome, [SocialFeedSyncOutcome::Failed, SocialFeedSyncOutcome::ReconnectRequired], true);
                    Notification::make('capell_social_feeds_connection_sync_' . ($failed ? 'failed' : 'skipped'))
                        ->title(__('capell-social-feeds::package.notifications.connection_sync_' . ($failed ? 'failed' : 'skipped')))
                        ->body($failed ? Lang::string('capell-social-feeds::package.notifications.connection_sync_repair') : null)
                        ->status($failed ? 'danger' : 'warning')
                        ->send();

                    return;
                }

                Notification::make('capell_social_feeds_connection_synced')
                    ->title(trans_choice(
                        'capell-social-feeds::package.notifications.connection_synced',
                        $result->count,
                        ['count' => $result->count],
                    ))
                    ->success()
                    ->send();
            });
    }
}
