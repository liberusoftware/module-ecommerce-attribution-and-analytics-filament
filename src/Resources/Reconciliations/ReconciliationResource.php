<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations;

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
use Liberu\Ecommerce\AttributionAnalytics\Enums\DiscrepancyReason;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\Pages\ListReconciliations;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\Pages\ViewReconciliation;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Models\ForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Models\ReconciliationFinding;
use UnitEnum;

/**
 * Three counts and their difference, recorded and never closed.
 *
 * **The module never re-sends to close a gap**, and there is no button here
 * that would. A duplicate conversion is a worse error than a missing one: a
 * missing one under-reports a campaign, a duplicate one over-reports it and
 * every downstream bid, budget and commission computed from it. So a
 * discrepancy is a finding an operator reads and acts on outside this panel,
 * not a queue this panel drains.
 *
 * A finding is also never resolved or dismissed. It is a dated statement about
 * a period that was true when it was recorded; recording a later one for the
 * same period is how a correction is expressed, and both stay.
 *
 * `acknowledged_count` can exceed `forwarded_count`, and the difference column
 * is signed for that reason: a destination reporting *more* than we sent is a
 * real and instructive discrepancy — usually a tag firing twice — and clamping
 * it at zero would hide exactly that.
 */
final class ReconciliationResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = ReconciliationFinding::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'finding_ref';

    protected static ?string $modelLabel = 'reconciliation finding';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationLabel = 'Reconciliation';

    protected static UnitEnum|string|null $navigationGroup = 'Forwarding';

    protected static ?int $navigationSort = 90;

    public static function canCreate(): bool
    {
        return false;
    }

    /** A finding is a dated statement. Correcting one means recording another. */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /** @return Builder<ReconciliationFinding> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            DiscrepancyReason::None->value => 'Agrees',
            DiscrepancyReason::UnderDelivered->value => 'Fewer arrived than we sent',
            DiscrepancyReason::OverDelivered->value => 'More arrived than we sent',
            DiscrepancyReason::NotAcknowledged->value => 'Nothing was ever sent',
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('The period')
                ->columns(2)
                ->schema([
                    TextEntry::make('destination_ref')->label('Destination'),
                    TextEntry::make('range')
                        ->label('Range')
                        ->state(fn (ReconciliationFinding $record): string => Render::range($record->range())),
                    TextEntry::make('recorded_at')->label('Recorded')->dateTime(),
                    TextEntry::make('finding_ref')->label('Reference')->copyable(),
                ]),

            Section::make('The three counts')
                ->columns(3)
                ->description('What we meant to send, what we sent, and what the destination says it received. Anything else about this period is somebody else’s number.')
                ->schema([
                    TextEntry::make('intended_count')->label('Intended'),
                    TextEntry::make('forwarded_count')->label('Forwarded'),
                    TextEntry::make('acknowledged_count')->label('Acknowledged by the destination'),
                    TextEntry::make('difference')
                        ->label('Difference')
                        ->state(fn (ReconciliationFinding $record): string => sprintf('%+d', $record->acknowledged_count - $record->forwarded_count))
                        ->helperText('Acknowledged minus forwarded. Positive means the destination counted more than we sent, which usually means something is firing twice.'),
                    TextEntry::make('reason')
                        ->label('Finding')
                        ->badge()
                        ->state(fn (ReconciliationFinding $record): string => self::reasonLabels()[$record->reason->value] ?? $record->reason->value)
                        ->color(fn (ReconciliationFinding $record): string => $record->reason->isDiscrepancy() ? 'danger' : 'success'),
                    TextEntry::make('note')->label('Note')->placeholder('—')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('recorded_at')->label('Recorded')->dateTime()->sortable(),
                TextColumn::make('destination_ref')->label('Destination')->limit(24),
                TextColumn::make('range_from')
                    ->label('Period')
                    ->state(fn (ReconciliationFinding $record): string => Render::range($record->range()))
                    ->sortable(),
                TextColumn::make('intended_count')->label('Intended')->numeric(),
                TextColumn::make('forwarded_count')->label('Forwarded')->numeric(),
                TextColumn::make('acknowledged_count')->label('Acknowledged')->numeric(),
                TextColumn::make('reason')
                    ->label('Finding')
                    ->badge()
                    ->state(fn (ReconciliationFinding $record): string => self::reasonLabels()[$record->reason->value] ?? $record->reason->value)
                    ->color(fn (ReconciliationFinding $record): string => $record->reason->isDiscrepancy() ? 'danger' : 'success'),
            ])
            ->filters([
                SelectFilter::make('destination_ref')
                    ->label('Destination')
                    ->options(fn (): array => ForwardingDestination::query()
                        ->where('tenant_id', PanelTenant::current())
                        ->orderBy('name')
                        ->pluck('name', 'destination_ref')
                        ->all()),
            ])
            ->defaultSort('recorded_at', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListReconciliations::route('/'),
            'view' => ViewReconciliation::route('/{record}'),
        ];
    }
}
