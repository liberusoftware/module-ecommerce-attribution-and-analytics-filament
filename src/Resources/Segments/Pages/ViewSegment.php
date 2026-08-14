<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RunSegmentCalculation;
use Liberu\Ecommerce\AttributionAnalytics\Data\SegmentCriterion;
use Liberu\Ecommerce\AttributionAnalytics\Enums\MatchType;
use Liberu\Ecommerce\AttributionAnalytics\Enums\SegmentRunStatus;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\SegmentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;
use Liberu\Ecommerce\AttributionAnalytics\Models\SegmentCalculationRun;
use Liberu\Ecommerce\AttributionAnalytics\Models\SegmentDefinition;

/**
 * The definition, the seam it depends on, and the snapshot currently in force.
 *
 * "Currently in force" is the last run that *completed*. If the last run
 * aborted, the snapshot an operator is targeting is older than the run history
 * suggests, and this page says which — that is the whole reason an aborted run
 * is kept rather than discarded.
 */
final class ViewSegment extends ViewRecord
{
    protected static string $resource = SegmentResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Change the definition'),

            // Calculation is asked for. Nothing in this module schedules one,
            // and the console entry point takes an explicit merchant for the
            // same reason this button does: the host's version ran over every
            // user on the deployment.
            Action::make('calculate')
                ->label('Calculate now')
                ->icon('heroicon-o-play')
                ->modalHeading('Calculate this segment for this merchant')
                ->modalDescription('Evaluates every criterion for every person we have observed for this merchant, and stores the result as a new dated snapshot. If any criterion cannot be evaluated the run aborts and writes nothing, leaving the previous snapshot exactly where it is.')
                ->requiresConfirmation()
                ->action(function (): void {
                    /** @var SegmentDefinition $segment */
                    $segment = $this->getRecord();

                    $run = App::make(RunSegmentCalculation::class)(
                        PanelTenant::current(),
                        (string) $segment->segment_ref,
                    );

                    if ($run->status === SegmentRunStatus::Aborted) {
                        Notification::make()
                            ->title('The calculation aborted and nothing was written')
                            ->body('The criterion ['.(string) $run->unavailable_criterion.'] could not be evaluated. '.(string) $run->abort_reason.' The previous snapshot is still in force.')
                            ->danger()
                            ->persistent()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Snapshot stored')
                        ->body($run->member_count.' of '.$run->candidates_considered.' people observed for this merchant are in this segment.')
                        ->success()
                        ->send();
                }),
        ];
    }

    private function latestCompletedRun(): ?SegmentCalculationRun
    {
        /** @var SegmentDefinition $segment */
        $segment = $this->getRecord();

        return SegmentCalculationRun::query()
            ->where('tenant_id', PanelTenant::current())
            ->where('segment_ref', $segment->segment_ref)
            ->where('status', SegmentRunStatus::Completed->value)
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->first();
    }

    private function latestRun(): ?SegmentCalculationRun
    {
        /** @var SegmentDefinition $segment */
        $segment = $this->getRecord();

        return SegmentCalculationRun::query()
            ->where('tenant_id', PanelTenant::current())
            ->where('segment_ref', $segment->segment_ref)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Definition')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Name'),
                    TextEntry::make('segment_ref')->label('Reference')->copyable(),
                    TextEntry::make('match_type')
                        ->label('A person is in it when')
                        ->state(fn (SegmentDefinition $record): string => $record->match_type === MatchType::All
                            ? 'every criterion is satisfied'
                            : 'any criterion is satisfied'),
                    TextEntry::make('definition_version')->label('Definition version'),
                    TextEntry::make('description')->label('Description')->placeholder('—')->columnSpanFull(),

                    RepeatableEntry::make('criteria_stated')
                        ->label('Criteria')
                        ->columnSpanFull()
                        ->state(fn (SegmentDefinition $record): array => array_map(
                            static fn (SegmentCriterion $criterion): array => [
                                'field' => SegmentResource::fieldOptions()[$criterion->field->value] ?? $criterion->field->value,
                                'operator' => SegmentResource::operatorOptions()[$criterion->operator->value] ?? $criterion->operator->value,
                                'value' => (string) $criterion->value,
                                'scope_ref' => $criterion->scopeRef,
                                'seam' => $criterion->field->requiresSeam() ? 'Answered by Orders through the criterion seam' : 'Answered from what we observed',
                            ],
                            $record->criteria(),
                        ))
                        ->schema([
                            TextEntry::make('field')->label('Fact'),
                            TextEntry::make('operator')->label('Comparison'),
                            TextEntry::make('value')->label('Value'),
                            TextEntry::make('scope_ref')->label('Restricted to')->placeholder('—'),
                            TextEntry::make('seam')->label('Answered by'),
                        ]),
                ]),

            Section::make('The snapshot in force')
                ->columns(2)
                ->description('A membership is a dated snapshot of one calculation, never a column on a person. Every run, including the ones that aborted, is listed below.')
                ->schema([
                    TextEntry::make('snapshot_members')
                        ->label('People in the segment')
                        // Never zero when nothing ever ran. A segment nobody
                        // has calculated has not found nobody — the question
                        // has not been asked.
                        ->state(fn (): string => Render::count($this->latestCompletedRun()?->member_count)),
                    TextEntry::make('snapshot_at')
                        ->label('Calculated')
                        ->state(fn (): string => $this->latestCompletedRun()?->finished_at?->toDayDateTimeString() ?? 'Never calculated'),
                    TextEntry::make('snapshot_version')
                        ->label('Calculated under definition version')
                        ->state(fn (): string => (string) ($this->latestCompletedRun()?->definition_version ?? '—'))
                        ->helperText(fn (): ?string => $this->staleVersionWarning()),
                    TextEntry::make('seam_state')
                        ->label('Criterion resolver')
                        ->badge()
                        ->state(fn (): string => Seams::criterionResolverIsBound() ? 'Bound' : Seams::NO_CRITERION_RESOLVER)
                        ->color(fn (): string => Seams::criterionResolverIsBound() ? 'success' : 'warning')
                        ->helperText(fn (): ?string => Seams::criterionResolverIsBound() ? null : Seams::NO_CRITERION_RESOLVER_EXPLANATION),
                    TextEntry::make('last_run_state')
                        ->label('Most recent run')
                        ->columnSpanFull()
                        ->state(function (): string {
                            $run = $this->latestRun();

                            if (! $run instanceof SegmentCalculationRun) {
                                return 'This segment has never been calculated.';
                            }

                            if ($run->status === SegmentRunStatus::Aborted) {
                                return 'The most recent run aborted on ['.(string) $run->unavailable_criterion.'] and wrote nothing, so the figures above are older than that run.';
                            }

                            return 'The most recent run completed.';
                        }),
                ]),
        ]);
    }

    private function staleVersionWarning(): ?string
    {
        /** @var SegmentDefinition $segment */
        $segment = $this->getRecord();

        $run = $this->latestCompletedRun();

        if (! $run instanceof SegmentCalculationRun || $run->definition_version === $segment->definition_version) {
            return null;
        }

        return 'The definition has changed to version '.$segment->definition_version.' since this snapshot was taken.';
    }
}
