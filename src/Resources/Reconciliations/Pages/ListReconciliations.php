<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\Pages;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RecordReconciliation;
use Liberu\Ecommerce\AttributionAnalytics\Data\DateRange;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\ReconciliationResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\ForwardingDestination;

final class ListReconciliations extends ListRecords
{
    protected static string $resource = ReconciliationResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            // The operator supplies exactly one number: what the destination
            // says it received. The other two are ours and are counted rather
            // than typed, because a count somebody typed is not evidence.
            Action::make('record')
                ->label('Record a reconciliation')
                ->icon('heroicon-o-scale')
                ->modalHeading('Record what a destination says it received')
                ->modalDescription('We count what we intended to send and what we sent. You supply the destination’s own figure, read from its reporting. The finding is stored as it comes out; nothing is re-sent to close a gap.')
                ->schema([
                    Select::make('destination_ref')
                        ->label('Destination')
                        ->options(fn (): array => ForwardingDestination::query()
                            ->where('tenant_id', PanelTenant::current())
                            ->orderBy('name')
                            ->pluck('name', 'destination_ref')
                            ->all())
                        ->required(),
                    DatePicker::make('from')
                        ->label('From')
                        ->required()
                        ->default(CarbonImmutable::now('UTC')->subDays(7)->format('Y-m-d')),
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
                    TextInput::make('acknowledged_count')
                        ->label('Conversions the destination reports')
                        ->numeric()
                        ->required()
                        ->helperText('May legitimately be higher than what we sent. A destination counting more than we sent usually means something is firing twice, and that is worth recording rather than clamping away.'),
                    Textarea::make('note')->label('Note')->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    $timezone = (string) $data['timezone'];
                    $note = $data['note'] ?? null;

                    $range = new DateRange(
                        CarbonImmutable::parse((string) $data['from'], $timezone)->startOfDay(),
                        CarbonImmutable::parse((string) $data['to'], $timezone)->startOfDay(),
                        $timezone,
                    );

                    $finding = App::make(RecordReconciliation::class)(
                        PanelTenant::current(),
                        (string) $data['destination_ref'],
                        $range,
                        // A Filament numeric input hands back a string, and the
                        // domain takes an `int`.
                        (int) $data['acknowledged_count'],
                        is_string($note) && $note !== '' ? $note : null,
                    );

                    Notification::make()
                        ->title(ReconciliationResource::reasonLabels()[$finding->reason->value] ?? 'Recorded')
                        ->body('Intended '.$finding->intended_count.', forwarded '.$finding->forwarded_count.', acknowledged '.$finding->acknowledged_count.'.')
                        ->status($finding->reason->isDiscrepancy() ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
