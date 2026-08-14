<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\Pages;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\ComputeCampaignRollup;
use Liberu\Ecommerce\AttributionAnalytics\Actions\ComputeEventRollup;
use Liberu\Ecommerce\AttributionAnalytics\Data\DateRange;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\RollupResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Models\EventNameRegistration;

/**
 * An operator asks for a rollup. Nothing produces one on its own.
 *
 * These two actions are deliberately phrased as "take a reading" rather than
 * "refresh": there is nothing to refresh, because nothing here is live. A
 * rollup is a stored statement about a range that was true when it was
 * computed, and the panel never implies otherwise.
 */
final class ListRollups extends ListRecords
{
    protected static string $resource = RollupResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('computeEventRollup')
                ->label('Take an event reading')
                ->icon('heroicon-o-archive-box-arrow-down')
                ->modalHeading('Roll up one event name over a range')
                ->modalDescription('Counts the occurrences and the distinct sessions, and adds up whatever amounts the caller reported. Stored stamped with the range, the timezone and this moment.')
                ->schema([
                    Select::make('event_name')
                        ->label('Event name')
                        ->options(fn (): array => self::registeredEventNames())
                        ->required(),
                    TextInput::make('dimension_ref')
                        ->label('Broken down by subject')
                        ->maxLength(255)
                        ->helperText('Optional. An opaque product or order reference; this module never resolves it to a name.'),
                    ...self::rangeFields(),
                ])
                ->action(function (array $data): void {
                    $dimension = $data['dimension_ref'] ?? null;
                    $range = self::rangeFrom($data);

                    $rollup = App::make(ComputeEventRollup::class)(
                        PanelTenant::current(),
                        (string) $data['event_name'],
                        $range,
                        is_string($dimension) && $dimension !== '' ? $dimension : null,
                    );

                    Notification::make()
                        ->title('Reading stored')
                        ->body($rollup->occurrences.' occurrences across '.$rollup->subjects.' sessions, '.Render::range($range).'.')
                        ->success()
                        ->send();
                }),

            Action::make('computeCampaignRollup')
                ->label('Take a campaign reading')
                ->icon('heroicon-o-megaphone')
                ->modalHeading('Roll up one campaign’s conversions over a range')
                ->modalDescription('Counts the events of one name that arrived in sessions carrying this campaign. The campaign is read from the session, where it was captured once at arrival.')
                ->schema([
                    TextInput::make('campaign_name')->label('Campaign')->required()->maxLength(255),
                    Select::make('event_name')
                        ->label('Event name')
                        ->options(fn (): array => self::registeredEventNames())
                        ->required(),
                    ...self::rangeFields(),
                ])
                ->action(function (array $data): void {
                    $range = self::rangeFrom($data);

                    $rollup = App::make(ComputeCampaignRollup::class)(
                        PanelTenant::current(),
                        (string) $data['campaign_name'],
                        (string) $data['event_name'],
                        $range,
                    );

                    Notification::make()
                        ->title('Reading stored')
                        ->body($rollup->occurrences.' occurrences across '.$rollup->subjects.' sessions, '.Render::range($range).'.')
                        ->success()
                        ->send();
                }),
        ];
    }

    /** @return array<string, string> */
    private static function registeredEventNames(): array
    {
        return EventNameRegistration::query()
            ->where('tenant_id', PanelTenant::current())
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();
    }

    /**
     * A range is three answers, and the third is not optional.
     *
     * A day without its timezone is not a day. The host bucketed one report in
     * the database server's zone and another in the application's, and neither
     * said which — so a merchant in Auckland and one in Los Angeles read the
     * same figure as two different days.
     *
     * @return array<int, DatePicker|Select>
     */
    private static function rangeFields(): array
    {
        return [
            DatePicker::make('from')
                ->label('From')
                ->required()
                ->default(CarbonImmutable::now('UTC')->subDays(30)->format('Y-m-d')),
            DatePicker::make('to')
                ->label('To, exclusive')
                ->required()
                ->default(CarbonImmutable::now('UTC')->addDay()->format('Y-m-d')),
            Select::make('timezone')
                ->label('Bucketed in')
                ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                ->searchable()
                ->default('UTC')
                ->required(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private static function rangeFrom(array $data): DateRange
    {
        $timezone = (string) $data['timezone'];

        return new DateRange(
            CarbonImmutable::parse((string) $data['from'], $timezone)->startOfDay(),
            CarbonImmutable::parse((string) $data['to'], $timezone)->startOfDay(),
            $timezone,
        );
    }
}
