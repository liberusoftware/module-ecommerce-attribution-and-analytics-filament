<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RedactPerson;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\AnalyticsEventResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class ListAnalyticsEvents extends ListRecords
{
    protected static string $resource = AnalyticsEventResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            // The one door through which an event ever changes.
            //
            // Erasure redacts, it does not delete: deleting the events would
            // destroy the rollups computed from them and make last quarter's
            // report irreproducible. Nulling the person reference and removing
            // the free text the shopper typed leaves the event, its time and
            // its contribution to every aggregate exactly where they were.
            Action::make('redactPerson')
                ->label('Erase a person')
                ->color('danger')
                ->icon('heroicon-o-user-minus')
                ->modalHeading('Erase a person from this merchant’s record')
                ->modalDescription('Nulls the person reference on their events, sessions and consent, and removes any search terms they typed. The events themselves stay, so the rollups already computed from them remain reproducible. This affects this merchant only — the same person’s record at another merchant is untouched, and this panel cannot tell you whether one exists.')
                ->schema([
                    TextInput::make('person_ref')
                        ->label('Person reference')
                        ->required()
                        ->maxLength(255)
                        ->helperText('The opaque reference shown in the Person column. This module never resolves it to a name.'),
                    Textarea::make('reason')
                        ->label('Reason')
                        ->maxLength(1000)
                        ->helperText('Recorded against the erasure so a later audit can see why it happened.'),
                ])
                ->action(function (array $data): void {
                    $reason = $data['reason'] ?? null;
                    $id = Auth::id();

                    $record = App::make(RedactPerson::class)(
                        PanelTenant::current(),
                        (string) $data['person_ref'],
                        $id === null ? null : 'actor:'.$id,
                        is_string($reason) && $reason !== '' ? $reason : null,
                    );

                    Notification::make()
                        ->title('Erased')
                        ->body($record->events_redacted.' events, '.$record->sessions_redacted.' sessions and '.$record->memberships_removed.' segment memberships were redacted for this merchant.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
