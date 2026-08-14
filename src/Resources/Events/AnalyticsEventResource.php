<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events;

use BackedEnum;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\Pages\ListAnalyticsEvents;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\Pages\ViewAnalyticsEvent;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Models\AnalyticsEvent;
use Liberu\Ecommerce\AttributionAnalytics\Models\EventNameRegistration;
use UnitEnum;

/**
 * The event stream. Read, and only read.
 *
 * **There is no create page, no edit page and no delete action**, and every one
 * of those abilities is closed by name rather than left to the absence of a
 * route. An event is the aggregate of this module and it is immutable: one
 * that was wrong is corrected by a compensating event, never by an edit. The
 * domain enforces that in an `updating` hook that refuses any column outside
 * `{person_ref, search_term}`, and the single place in the fleet permitted to
 * write those two is `RedactPerson`. This panel offers that one door and no
 * other.
 *
 * **Nothing shopper-typed is searchable or filterable.** `search_term` is free
 * text a shopper wrote into a search box, and both a table search term and a
 * filter's state persist into the query string — so a searchable column here
 * would put one shopper's words into an operator's browser history, their
 * bookmarks, and any URL they paste into a ticket. `person_ref` is filterable
 * for the same reason it is not: it is the reference that makes a row about
 * somebody. The two things this table filters on are an event name and a date,
 * and both are the merchant's own vocabulary.
 *
 * The list deliberately omits `search_term` altogether; it is on the record's
 * own page, where an operator has arrived on purpose rather than by scrolling.
 */
final class AnalyticsEventResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = AnalyticsEvent::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'event_ref';

    protected static ?string $modelLabel = 'event';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?string $navigationLabel = 'Event stream';

    protected static UnitEnum|string|null $navigationGroup = 'Measurement';

    protected static ?int $navigationSort = 20;

    public static function canCreate(): bool
    {
        return false;
    }

    /** An event is never edited. The domain refuses it and so does this panel. */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /** @return Builder<AnalyticsEvent> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Event')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Name'),
                    TextEntry::make('event_ref')->label('Reference')->copyable(),
                    // Two times, always. They differ by hours for an offline
                    // point-of-sale batch and by days for a replayed export,
                    // and `created_at` is neither and does not exist here.
                    TextEntry::make('occurred_at')->label('Happened')->dateTime(),
                    TextEntry::make('received_at')->label('Received')->dateTime(),
                    TextEntry::make('session_ref')->label('Session'),
                    TextEntry::make('person_ref')->label('Person')->placeholder('Not identified'),
                ]),

            Section::make('What it was about')
                ->columns(2)
                ->schema([
                    TextEntry::make('subject_ref')->label('Subject')->placeholder('—'),
                    TextEntry::make('subject_kind')->label('Kind')->placeholder('—'),
                    TextEntry::make('quantity')->label('Quantity')->placeholder(Render::NOT_AVAILABLE),
                    // Money as it was reported, with the currency it was
                    // reported in. This module computes none, so an amount that
                    // was never supplied is not available rather than zero.
                    TextEntry::make('amount')
                        ->label('Amount reported')
                        ->state(fn (AnalyticsEvent $record): string => Render::money($record->amount())),
                    TextEntry::make('search_term')
                        ->label('Search term')
                        ->placeholder('—')
                        ->helperText('Typed by the shopper. It is not searchable or filterable anywhere in this panel, and erasure removes it.')
                        ->columnSpanFull(),
                    KeyValueEntry::make('attributes_json')
                        ->label('Attributes supplied by the caller')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('occurred_at')->label('Happened')->dateTime()->sortable(),
                TextColumn::make('name')->label('Event')->badge()->sortable(),
                TextColumn::make('session_ref')->label('Session')->limit(16),
                TextColumn::make('person_ref')->label('Person')->limit(16)->placeholder('Not identified'),
                TextColumn::make('subject_ref')->label('Subject')->limit(16)->placeholder('—'),
                TextColumn::make('amount_minor')
                    ->label('Amount reported')
                    ->state(fn (AnalyticsEvent $record): string => Render::money($record->amount())),
                TextColumn::make('received_at')->label('Received')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // An event name is declared vocabulary, so the options are the
                // registry rather than whatever strings happen to be in the
                // table — a filter that offers a value nobody declared is a
                // filter offering a typo.
                SelectFilter::make('name')
                    ->label('Event name')
                    ->options(fn (): array => EventNameRegistration::query()
                        ->where('tenant_id', PanelTenant::current())
                        ->orderBy('name')
                        ->pluck('name', 'name')
                        ->all()),
            ])
            ->defaultSort('occurred_at', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListAnalyticsEvents::route('/'),
            'view' => ViewAnalyticsEvent::route('/{record}'),
        ];
    }
}
