<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups;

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
use Liberu\Ecommerce\AttributionAnalytics\Enums\RollupKind;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\Pages\ListRollups;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\Pages\ViewRollup;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Models\Rollup;
use UnitEnum;

/**
 * Stored aggregates, each stamped with what it was computed from.
 *
 * **Nothing here refreshes itself.** There is no rollup scheduler in this
 * module and no worker; `computed_at` is the moment an operator or the host
 * asked for it, and it stays that moment until somebody asks again. The panel
 * says so rather than showing a number that reads as live — the host's reports
 * re-derived every figure on each request and were therefore always current and
 * never reproducible, and this module made the opposite trade deliberately.
 *
 * A rollup is a row per (kind, definition, version, dimension, range, zone), so
 * two rollups over the same range computed under different definitions are two
 * rows rather than a conflict. The version and the timezone are columns here
 * for that reason and not for decoration.
 */
final class RollupResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = Rollup::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'definition_ref';

    protected static ?string $modelLabel = 'rollup';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Rollups';

    protected static UnitEnum|string|null $navigationGroup = 'Measurement';

    protected static ?int $navigationSort = 60;

    public static function canCreate(): bool
    {
        return false;
    }

    /** A rollup is recomputed, never edited. Editing one would decouple it from the events it claims to aggregate. */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /** @return Builder<Rollup> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('What was aggregated')
                ->columns(2)
                ->schema([
                    TextEntry::make('kind')->label('Kind')->badge(),
                    TextEntry::make('definition_ref')->label('Definition'),
                    TextEntry::make('definition_version')->label('Definition version'),
                    TextEntry::make('dimension_ref')->label('Dimension')->placeholder('Not broken down'),
                ]),

            Section::make('Over what, and when')
                ->columns(2)
                ->schema([
                    TextEntry::make('range')
                        ->label('Range')
                        ->state(fn (Rollup $record): string => Render::range($record->range()))
                        ->helperText('Half-open: it includes the start and stops at the end.'),
                    TextEntry::make('computed_at')
                        ->label('Computed')
                        ->dateTime()
                        ->helperText('Nothing recomputes this. Ask for a new rollup from the list page to take a fresh reading.'),
                ]),

            Section::make('The numbers')
                ->columns(3)
                ->schema([
                    TextEntry::make('occurrences')->label('Occurrences'),
                    TextEntry::make('subjects')->label('Distinct sessions'),
                    TextEntry::make('amount')
                        ->label('Amount reported')
                        // Summed from the money events carried, in the currency
                        // they carried. This module computes no money and this
                        // total is not a revenue figure — it is what callers
                        // told us, added up.
                        ->state(fn (Rollup $record): string => Render::money($record->amount()))
                        ->helperText('The amounts reported to us, added up. This module computes no money and this is not a revenue figure.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('kind')->label('Kind')->badge()->sortable(),
                TextColumn::make('definition_ref')->label('Definition')->sortable(),
                TextColumn::make('dimension_ref')->label('Dimension')->placeholder('—'),
                TextColumn::make('range_from')
                    ->label('Range')
                    ->state(fn (Rollup $record): string => Render::range($record->range()))
                    ->sortable(),
                TextColumn::make('occurrences')->label('Occurrences')->numeric()->sortable(),
                TextColumn::make('subjects')->label('Sessions')->numeric()->sortable(),
                TextColumn::make('amount_minor')
                    ->label('Amount reported')
                    ->state(fn (Rollup $record): string => Render::money($record->amount())),
                TextColumn::make('computed_at')->label('Computed')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Kind')
                    ->options(fn (): array => array_combine(
                        array_map(static fn (RollupKind $case): string => $case->value, RollupKind::cases()),
                        ['Event occurrences', 'Funnel step', 'Campaign conversions'],
                    )),
            ])
            ->defaultSort('computed_at', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListRollups::route('/'),
            'view' => ViewRollup::route('/{record}'),
        ];
    }
}
