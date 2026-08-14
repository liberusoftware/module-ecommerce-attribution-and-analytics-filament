<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages\CreateForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages\EditForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages\ListForwardingDestinations;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages\ViewForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;
use Liberu\Ecommerce\AttributionAnalytics\Models\EventNameRegistration;
use Liberu\Ecommerce\AttributionAnalytics\Models\ForwardingDestination;
use UnitEnum;

/**
 * Somewhere conversions are forwarded to: a name, a reference, and which events
 * it is interested in.
 *
 * **There is no credential field and there will not be one.** A secret belongs
 * in the host's configuration, not in a row an operator surface lists, searches
 * and puts in a browser's back button. The transport that holds the credential
 * is the host's implementation of `DeliversForwardedConversion`; this row only
 * says what should be sent there.
 *
 * Which means a destination can exist and be perfectly configured while nothing
 * is ever sent, because no transport is bound. That is the state this resource
 * has to render honestly, and the sentence it must never write is "0
 * forwarded" — a merchant reads that as their tag manager rejecting everything.
 */
final class ForwardingDestinationResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = ForwardingDestination::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'destination';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Destinations';

    protected static UnitEnum|string|null $navigationGroup = 'Forwarding';

    protected static ?int $navigationSort = 70;

    /** @return Builder<ForwardingDestination> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Destination')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(255),
                    TextInput::make('destination_ref')
                        ->label('Reference')
                        ->required()
                        ->maxLength(255)
                        ->disabledOn('edit')
                        ->helperText('How the host’s transport recognises this destination. No credential is stored here.'),
                    Select::make('forwarded_event_names')
                        ->label('Events to forward')
                        ->multiple()
                        ->required()
                        ->options(fn (): array => EventNameRegistration::query()
                            ->where('tenant_id', PanelTenant::current())
                            ->orderBy('name')
                            ->pluck('name', 'name')
                            ->all())
                        ->columnSpanFull()
                        ->helperText('Only declared event names. Forwarding an undeclared name would send a metric nobody agreed exists.'),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Destination')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Name'),
                    TextEntry::make('destination_ref')->label('Reference')->copyable(),
                    TextEntry::make('forwarded_event_names')->label('Events forwarded')->badge(),
                    IconEntry::make('is_active')->label('Active')->boolean(),

                    // Stated on the destination itself, because this is the
                    // page an operator opens when the destination "is not
                    // receiving anything".
                    TextEntry::make('transport')
                        ->label('Delivery transport')
                        ->badge()
                        ->columnSpanFull()
                        ->state(fn (): string => Seams::transportIsBound() ? 'Bound' : Seams::NO_TRANSPORT)
                        ->color(fn (): string => Seams::transportIsBound() ? 'success' : 'warning')
                        ->helperText(fn (): ?string => Seams::transportIsBound() ? null : Seams::NO_TRANSPORT_EXPLANATION),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('destination_ref')->label('Reference')->limit(24),
                TextColumn::make('forwarded_event_names')->label('Events forwarded')->badge(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([])
            ->defaultSort('name');
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListForwardingDestinations::route('/'),
            'create' => CreateForwardingDestination::route('/create'),
            'view' => ViewForwardingDestination::route('/{record}'),
            'edit' => EditForwardingDestination::route('/{record}/edit'),
        ];
    }
}
