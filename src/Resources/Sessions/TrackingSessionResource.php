<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions;

use BackedEnum;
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
use Liberu\Ecommerce\AttributionAnalytics\Enums\DeviceType;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\Pages\ListTrackingSessions;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\Pages\ViewTrackingSession;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\RelationManagers\SessionEventsRelationManager;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\TrackingSession;
use UnitEnum;

/**
 * The visit, and the attribution half of this module's name.
 *
 * The campaign context belongs to the arrival rather than to each click within
 * it, so it is captured once when the session opens and carried. That is what
 * makes "which campaign produced this purchase" answerable without re-reading
 * five loose UTM columns off every event — which is what the host's schema
 * would have required, had anything ever written a row to it.
 *
 * Read-only, in every direction. `first_event_at` and `last_event_at` are
 * recomputed by the domain from the events themselves inside the transaction
 * that inserts one, so the events stay the authority and the columns cannot
 * drift. A panel that let an operator correct them would be re-introducing the
 * drift the recomputation exists to prevent.
 *
 * There is no IP address and no user agent to show, because neither is stored.
 * A coarse country and a device type from a closed enum is the whole of what
 * this module knows about where a visit came from, and that removes an entire
 * retention and lawful-basis problem rather than managing it.
 */
final class TrackingSessionResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = TrackingSession::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'session_ref';

    protected static ?string $modelLabel = 'session';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationLabel = 'Sessions';

    protected static UnitEnum|string|null $navigationGroup = 'Measurement';

    protected static ?int $navigationSort = 30;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /** @return Builder<TrackingSession> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Visit')
                ->columns(2)
                ->schema([
                    TextEntry::make('session_ref')->label('Reference')->copyable(),
                    TextEntry::make('person_ref')->label('Person')->placeholder('Not identified'),
                    TextEntry::make('started_at')->label('Started')->dateTime(),
                    TextEntry::make('closed_at')->label('Closed')->dateTime()->placeholder('Still open'),
                    TextEntry::make('first_event_at')->label('First event')->dateTime()->placeholder('No events recorded'),
                    TextEntry::make('last_event_at')->label('Last event')->dateTime()->placeholder('No events recorded'),
                ]),

            Section::make('How they arrived')
                ->columns(2)
                ->description('Captured once when the visit opened, and never re-read per event.')
                ->schema([
                    TextEntry::make('campaign_source')->label('Source')->placeholder('—'),
                    TextEntry::make('campaign_medium')->label('Medium')->placeholder('—'),
                    TextEntry::make('campaign_name')->label('Campaign')->placeholder('—'),
                    TextEntry::make('campaign_term')->label('Term')->placeholder('—'),
                    TextEntry::make('campaign_content')->label('Content')->placeholder('—'),
                    TextEntry::make('country')->label('Country')->placeholder('Not supplied'),
                    TextEntry::make('device_type')->label('Device')->placeholder('Not supplied'),
                    // A variant is a dimension somebody else's experiment
                    // supplied. This module measures experiments and does not
                    // run them, so there is nothing here that chose it.
                    TextEntry::make('variant')
                        ->label('Experiment variant')
                        ->placeholder('Not part of an experiment')
                        ->helperText('Supplied by whoever ran the experiment. This module allocates no variants.'),
                ]),

            Section::make('Consent when the visit opened')
                ->columns(2)
                ->description('A fact about the visit, not the authority on any write. A shopper who withdraws mid-visit withdraws from that moment, and the domain checks the consent stream at each event’s own occurred_at.')
                ->schema([
                    TextEntry::make('measurement_consent_at_open')
                        ->label('Measurement')
                        ->badge()
                        ->state(fn (TrackingSession $record): string => $record->measurement_consent_at_open ? 'Permitted' : 'Not permitted')
                        ->color(fn (TrackingSession $record): string => $record->measurement_consent_at_open ? 'success' : 'gray'),
                    TextEntry::make('forwarding_consent_at_open')
                        ->label('Forwarding')
                        ->badge()
                        ->state(fn (TrackingSession $record): string => $record->forwarding_consent_at_open ? 'Permitted' : 'Not permitted')
                        ->color(fn (TrackingSession $record): string => $record->forwarding_consent_at_open ? 'success' : 'gray'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('started_at')->label('Started')->dateTime()->sortable(),
                TextColumn::make('session_ref')->label('Session')->limit(16),
                TextColumn::make('campaign_source')->label('Source')->placeholder('Direct')->sortable(),
                TextColumn::make('campaign_name')->label('Campaign')->placeholder('—')->sortable(),
                TextColumn::make('country')->label('Country')->placeholder('—'),
                TextColumn::make('device_type')->label('Device')->placeholder('—'),
                TextColumn::make('person_ref')->label('Person')->limit(16)->placeholder('Not identified'),
                TextColumn::make('closed_at')->label('Closed')->dateTime()->placeholder('Open'),
            ])
            ->filters([
                // A device type is a closed enum the caller chose from, and a
                // campaign source is the merchant's own vocabulary. Neither is
                // anything a shopper typed, which is the line this panel draws
                // around what may persist into a query string.
                SelectFilter::make('device_type')
                    ->label('Device')
                    ->options(fn (): array => array_combine(
                        array_map(static fn (DeviceType $case): string => $case->value, DeviceType::cases()),
                        array_map(static fn (DeviceType $case): string => ucfirst($case->value), DeviceType::cases()),
                    )),
            ])
            ->defaultSort('started_at', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }

    /** @return array<class-string> */
    public static function getRelations(): array
    {
        return [
            SessionEventsRelationManager::class,
        ];
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListTrackingSessions::route('/'),
            'view' => ViewTrackingSession::route('/{record}'),
        ];
    }
}
