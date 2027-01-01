<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Filament\BuilderBlocks;

use Capell\Admin\Contracts\Widgets\FilamentWidget;
use Capell\BlockLibrary\Contracts\FilamentBuilderBlock;
use Capell\Core\Models\Site;
use Capell\Frontend\Facades\Frontend;
use Capell\SocialFeeds\Actions\ResolveSocialFeedConnectionOptionsAction;
use Capell\SocialFeeds\Enums\SocialFeedLayout;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Override;

final class SocialFeedBuilderBlock implements FilamentBuilderBlock, FilamentWidget
{
    #[Override]
    public static function getBuilderBlockName(): string
    {
        return 'social-feed';
    }

    #[Override]
    public static function getWidgetName(): string
    {
        return self::getBuilderBlockName();
    }

    #[Override]
    public static function make(): Block
    {
        $texts = 'capell-social-feeds::package.blocks.social_feed.';

        return Block::make(self::getBuilderBlockName())
            ->label(__($texts . 'label'))
            ->schema([
                Select::make('connection_id')
                    ->label(__($texts . 'settings.connection_id'))
                    ->placeholder(__($texts . 'all_connections'))
                    ->helperText(static fn (?Model $record, Component $livewire, Get $get): string => self::connectionHelp($get('connection_id'), self::connections($record, $livewire)))
                    ->options(static fn (?Model $record, Component $livewire): array => self::connections($record, $livewire))
                    ->live(),
                TextInput::make('limit')
                    ->label(__($texts . 'settings.limit'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(config()->integer('capell-social-feeds.max_limit', 48))
                    ->default(config()->integer('capell-social-feeds.default_limit', 12))
                    ->required(),
                Select::make('layout')
                    ->label(__($texts . 'settings.layout'))
                    ->options([
                        SocialFeedLayout::Grid->value => __($texts . 'variants.grid'),
                        SocialFeedLayout::List->value => __($texts . 'variants.list'),
                    ])
                    ->afterStateHydrated(static fn (Select $component, mixed $state): Select => $component->state(SocialFeedLayout::fromState($state)->value))
                    ->default(SocialFeedLayout::Grid->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                Select::make('columns')
                    ->label(__($texts . 'settings.columns'))
                    ->helperText(__($texts . 'columns_help'))
                    ->options([2 => '2', 3 => '3', 4 => '4'])
                    ->afterStateHydrated(static fn (Select $component, mixed $state): Select => $component->state(is_numeric($state) ? min(4, max(2, (int) $state)) : 3))
                    ->default(3)
                    ->selectablePlaceholder(false)
                    ->visible(static fn (Get $get): bool => $get('layout') === SocialFeedLayout::Grid->value),
                Toggle::make('show_caption')->label(__($texts . 'settings.show_caption'))->default(true),
                Toggle::make('show_author')->label(__($texts . 'settings.show_author'))->default(true),
                Toggle::make('show_date')->label(__($texts . 'settings.show_date'))->default(true),
                Toggle::make('show_media')->label(__($texts . 'settings.show_media'))->helperText(__($texts . 'show_media_help'))->default(true),
            ])
            ->columns(2);
    }

    /** @return array<int, string> */
    private static function connections(?Model $record, Component $livewire): array
    {
        $site = property_exists($livewire, 'site') ? $livewire->site : Frontend::site();

        return ResolveSocialFeedConnectionOptionsAction::run($record, $site instanceof Site ? $site : null);
    }

    /** @param  array<int, string>  $connections */
    private static function connectionHelp(mixed $chosen, array $connections): string
    {
        $key = match (true) {
            is_numeric($chosen) && ! array_key_exists((int) $chosen, $connections) => 'connection_gone',
            $connections === [] => 'connections_none',
            default => 'connection_help',
        };

        return __('capell-social-feeds::package.blocks.social_feed.' . $key);
    }
}
