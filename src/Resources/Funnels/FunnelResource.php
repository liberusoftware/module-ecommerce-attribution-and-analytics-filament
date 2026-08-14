<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels;

use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\CreateFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\EditFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\ListFunnels;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\ViewFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\EventNameRegistration;
use Liberu\Ecommerce\AttributionAnalytics\Models\FunnelDefinition;
use UnitEnum;

/**
 * A funnel is a declaration, and its measurement is a query.
 *
 * There is no table of per-session funnel progress and there will not be one.
 * The host declared `conversion_events` for exactly that and never wrote a row
 * to it, and a stored progress table drifts from the events the moment a late
 * event arrives. Progress is derived on demand from the events, on the record's
 * own page.
 *
 * The steps are chosen from the event-name registry rather than typed, because
 * a funnel step naming an event nobody declared can never be entered, and a
 * funnel that can never be entered renders as `0%` — which is precisely the
 * lie this module is built around not telling.
 *
 * Editing the steps or the window raises the definition version. Two
 * measurements of the same range under different definitions are two different
 * answers rather than a conflict, and the version is shown next to both.
 */
final class FunnelResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = FunnelDefinition::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'funnel';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-funnel';

    protected static ?string $navigationLabel = 'Funnels';

    protected static UnitEnum|string|null $navigationGroup = 'Definitions';

    protected static ?int $navigationSort = 40;

    /** @return Builder<FunnelDefinition> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    /** @return array<string, string> */
    public static function registeredEventNames(): array
    {
        return EventNameRegistration::query()
            ->where('tenant_id', PanelTenant::current())
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Funnel')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('funnel_ref')
                        ->label('Reference')
                        ->required()
                        ->maxLength(255)
                        ->disabledOn('edit')
                        ->helperText('How other systems name this funnel. It cannot change, because rollups already computed carry it.'),
                    TextInput::make('window_seconds')
                        ->label('Journey window, in seconds')
                        ->numeric()
                        ->required()
                        ->minValue(1)
                        ->default(86400)
                        ->helperText('How long a shopper may take to get from the first step to the last before the journey stops counting.'),
                ]),

            Section::make('Steps, in order')
                ->description('At least two, each a declared event name, and no name repeated. A step naming an event that was never declared can never be reached.')
                ->schema([
                    Repeater::make('steps')
                        ->label('Steps')
                        ->simple(
                            Select::make('step')
                                ->label('Event name')
                                ->options(fn (): array => self::registeredEventNames())
                                ->required(),
                        )
                        ->minItems(2)
                        ->reorderable()
                        ->defaultItems(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('funnel_ref')->label('Reference')->limit(24),
                TextColumn::make('steps')
                    ->label('Steps')
                    ->badge()
                    ->state(fn (FunnelDefinition $record): array => $record->steps),
                TextColumn::make('window_seconds')
                    ->label('Window')
                    ->formatStateUsing(fn (int $state): string => $state.'s'),
                TextColumn::make('definition_version')->label('Version')->sortable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([])
            ->defaultSort('name');
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListFunnels::route('/'),
            'create' => CreateFunnel::route('/create'),
            'view' => ViewFunnel::route('/{record}'),
            'edit' => EditFunnel::route('/{record}/edit'),
        ];
    }
}
