<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\ComputeFunnelRollup;
use Liberu\Ecommerce\AttributionAnalytics\Data\DateRange;
use Liberu\Ecommerce\AttributionAnalytics\Data\FunnelMeasurement;
use Liberu\Ecommerce\AttributionAnalytics\Data\FunnelStepMeasurement;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\FunnelResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Models\FunnelDefinition;
use Liberu\Ecommerce\AttributionAnalytics\Queries\MeasureFunnel;

/**
 * The declaration, and the measurement derived from it on demand.
 *
 * The range is a property of this page rather than of the funnel, because a
 * funnel has no range — it is a statement about which events form a journey.
 * The default is the last thirty days in UTC and the page says so on screen,
 * because a report that does not name its window and its timezone is not a
 * number, it is an argument: a merchant in Auckland and one in Los Angeles
 * reading the same "daily" figure bucketed by the database server's clock are
 * reading two different days.
 *
 * Nothing on this page is cached and nothing recomputes itself. The measurement
 * is a query against the events every time the page renders, which is why it
 * can be trusted to be current, and why the separately stored funnel *rollup*
 * carries the moment it was computed instead.
 */
final class ViewFunnel extends ViewRecord
{
    protected static string $resource = FunnelResource::class;

    public string $measureFrom = '';

    public string $measureTo = '';

    public string $measureTimezone = 'UTC';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $today = CarbonImmutable::now('UTC')->startOfDay();

        $this->measureFrom = $today->subDays(30)->format('Y-m-d');
        $this->measureTo = $today->addDay()->format('Y-m-d');
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Change the definition'),

            Action::make('setRange')
                ->label('Change the measured range')
                ->icon('heroicon-o-calendar-days')
                ->modalDescription('The range is half-open: it includes the first day and stops at the start of the last. The timezone is what the days are bucketed in.')
                ->fillForm(fn (): array => [
                    'from' => $this->measureFrom,
                    'to' => $this->measureTo,
                    'timezone' => $this->measureTimezone,
                ])
                ->schema([
                    DatePicker::make('from')->label('From')->required(),
                    DatePicker::make('to')->label('To, exclusive')->required(),
                    Select::make('timezone')
                        ->label('Bucketed in')
                        ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                        ->searchable()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->measureFrom = (string) $data['from'];
                    $this->measureTo = (string) $data['to'];
                    $this->measureTimezone = (string) $data['timezone'];
                }),

            // Nothing schedules anything in this module. There is no rollup
            // worker and no refresh loop, so an operator asks for a rollup and
            // the panel never implies one appeared by itself.
            Action::make('computeRollup')
                ->label('Store a rollup of this range')
                ->icon('heroicon-o-archive-box-arrow-down')
                ->modalDescription('Stores the step counts for the range above, stamped with the range, the timezone, the definition version and the moment it was computed. Nothing recomputes it afterwards.')
                ->requiresConfirmation()
                ->action(function (): void {
                    /** @var FunnelDefinition $funnel */
                    $funnel = $this->getRecord();

                    $rollups = App::make(ComputeFunnelRollup::class)(
                        PanelTenant::current(),
                        (string) $funnel->funnel_ref,
                        $this->range(),
                    );

                    Notification::make()
                        ->title(count($rollups).' step rollups stored')
                        ->body('Stamped '.Render::range($this->range()).', definition version '.$funnel->definition_version.'.')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function range(): DateRange
    {
        return new DateRange(
            CarbonImmutable::parse($this->measureFrom, $this->measureTimezone)->startOfDay(),
            CarbonImmutable::parse($this->measureTo, $this->measureTimezone)->startOfDay(),
            $this->measureTimezone,
        );
    }

    public function measurement(): FunnelMeasurement
    {
        /** @var FunnelDefinition $funnel */
        $funnel = $this->getRecord();

        return App::make(MeasureFunnel::class)(
            PanelTenant::current(),
            (string) $funnel->funnel_ref,
            $this->range(),
        );
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Definition')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Name'),
                    TextEntry::make('funnel_ref')->label('Reference')->copyable(),
                    TextEntry::make('steps')->label('Steps')->badge(),
                    TextEntry::make('window_seconds')
                        ->label('Journey window')
                        ->formatStateUsing(fn (int $state): string => $state.' seconds'),
                    TextEntry::make('definition_version')
                        ->label('Definition version')
                        ->helperText('Raised whenever the steps or the window change. Two measurements under different versions are two answers, not a disagreement.'),
                ]),

            Section::make('Measurement')
                ->description('Derived from the events every time this page loads. Nothing here is stored or scheduled.')
                ->columns(2)
                ->schema([
                    TextEntry::make('measured_range')
                        ->label('Range')
                        ->state(fn (): string => Render::range($this->range())),

                    // A completion rate is `?int` basis points, and null is not
                    // zero. Null means nobody entered the funnel in this range;
                    // `0%` would mean everyone who entered dropped out, which
                    // is a different and much more alarming fact. Rendering the
                    // first as the second is the one mistake this whole module
                    // was extracted to stop making.
                    TextEntry::make('completion')
                        ->label('Completion rate')
                        ->badge()
                        ->state(fn (): string => Render::basisPoints($this->measurement()->completionBasisPoints()))
                        ->color(fn (): string => $this->measurement()->completionBasisPoints() === null ? 'gray' : 'success')
                        ->helperText(fn (): ?string => $this->measurement()->measured
                            ? null
                            : 'Nobody entered this funnel in this range, so there is no rate to report. This is not a rate of zero.'),

                    RepeatableEntry::make('steps_measured')
                        ->label('Steps')
                        ->columnSpanFull()
                        ->state(fn (): array => array_map(
                            static fn (FunnelStepMeasurement $step): array => [
                                'position' => $step->position,
                                'event_name' => $step->eventName,
                                'sessions' => $step->measured ? number_format($step->sessions) : Render::NOT_MEASURED,
                            ],
                            $this->measurement()->steps,
                        ))
                        ->schema([
                            TextEntry::make('position')->label('Step'),
                            TextEntry::make('event_name')->label('Event'),
                            TextEntry::make('sessions')->label('Sessions reaching it'),
                        ]),
                ]),
        ]);
    }
}
