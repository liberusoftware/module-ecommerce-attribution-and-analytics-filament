<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Liberu\Ecommerce\AttributionAnalytics\Actions\PruneExpiredEvents;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterCanonicalEventNames;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\EventNameResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class ListEventNames extends ListRecords
{
    protected static string $resource = EventNameResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Declare an event name'),

            Action::make('registerCanonical')
                ->label('Declare the canonical names')
                ->modalDescription('The nine names the module defines, each with the retention window its kind is worth. Names already declared here are left exactly as they are.')
                ->requiresConfirmation()
                ->action(function (): void {
                    $id = Auth::id();

                    $registered = App::make(RegisterCanonicalEventNames::class)(
                        PanelTenant::current(),
                        $id === null ? null : 'actor:'.$id,
                    );

                    Notification::make()
                        ->title(count($registered) === 0 ? 'Every canonical name was already declared' : count($registered).' canonical names declared')
                        ->success()
                        ->send();
                }),

            // Pruning takes an explicit merchant and there is no all-merchants
            // variant, here or in the console command. That is the direct
            // correction of the host fault where a segment calculation ran
            // `User::query()` across every merchant on the deployment.
            Action::make('prune')
                ->label('Prune expired events')
                ->color('danger')
                ->modalHeading('Prune expired events')
                ->modalDescription('Deletes events whose declared retention window has passed, for this merchant only. Names with no retention window are untouched. This cannot be undone and the rollups already computed from those events stay as they are.')
                ->requiresConfirmation()
                ->action(function (): void {
                    $outcome = App::make(PruneExpiredEvents::class)(PanelTenant::current());

                    Notification::make()
                        ->title($outcome->total() === 0 ? 'Nothing had expired' : $outcome->total().' events pruned')
                        ->body($outcome->sessionsClosed === 0 ? null : $outcome->sessionsClosed.' sessions were closed because every event in them had expired.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
