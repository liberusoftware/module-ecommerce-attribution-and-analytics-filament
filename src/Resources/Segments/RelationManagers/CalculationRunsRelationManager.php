<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\AttributionAnalytics\Enums\SegmentRunStatus;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Models\SegmentCalculationRun;

/**
 * Every calculation of this segment, and **the failed ones are the point**.
 *
 * A calculation whose criteria cannot all be evaluated aborts and writes
 * nothing, leaving the previous snapshot in place. That decision exists because
 * a half-evaluated segment is worse than a stale one: a stale one is dated and
 * an operator can see it, a half-evaluated one looks current and is wrong, and
 * silently dropping a criterion under an all-conditions match widens the
 * segment to everybody.
 *
 * A panel that listed only the runs that completed would hide exactly the state
 * that decision was made to make visible. So an aborted run is a first-class
 * row here, carrying the criterion that could not be answered and the reason,
 * and its member count renders as "not measured" rather than as zero — an
 * aborted run did not find nobody, it did not look.
 *
 * `modifyQueryUsing` adds the tenant predicate because
 * `SegmentDefinition::runs()` joins on `segment_ref`, which is unique per
 * tenant rather than globally. Two merchants who both call a segment `vip`
 * would otherwise read each other's calculation history.
 *
 * The rows are not clickable. A run has no page, and `recordUrl`/`recordAction`
 * are unwired so that no row offers one.
 */
final class CalculationRunsRelationManager extends RelationManager
{
    use DeniesUnpublishedRelationAbilities;

    protected static string $relationship = 'runs';

    protected static ?string $title = 'Calculation runs';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tenant_id', PanelTenant::current()))
            ->columns([
                TextColumn::make('started_at')->label('Started')->dateTime()->sortable(),
                TextColumn::make('status')
                    ->label('Outcome')
                    ->badge()
                    ->state(fn (SegmentCalculationRun $record): string => $record->status === SegmentRunStatus::Completed ? 'Completed' : 'Aborted')
                    ->color(fn (SegmentCalculationRun $record): string => $record->status === SegmentRunStatus::Completed ? 'success' : 'danger'),
                TextColumn::make('member_count')
                    ->label('Members')
                    // An aborted run wrote no memberships. Its zero is the
                    // column's default and not a count of anybody, so it is
                    // rendered as what it is.
                    ->state(fn (SegmentCalculationRun $record): string => $record->status === SegmentRunStatus::Completed
                        ? Render::count($record->member_count)
                        : Render::NOT_MEASURED),
                TextColumn::make('candidates_considered')->label('People considered'),
                TextColumn::make('definition_version')->label('Definition version'),
                TextColumn::make('unavailable_criterion')
                    ->label('Criterion that failed')
                    ->badge()
                    ->color('danger')
                    ->placeholder('—'),
                TextColumn::make('abort_reason')
                    ->label('Why it aborted')
                    ->wrap()
                    ->placeholder('—'),
                TextColumn::make('finished_at')->label('Finished')->dateTime()->placeholder('—'),
            ])
            ->filters([])
            ->defaultSort('started_at', 'desc')
            ->recordUrl(null)
            ->recordAction(null)
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
