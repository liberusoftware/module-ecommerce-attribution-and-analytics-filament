<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterDestination;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\ForwardingDestinationResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class EditForwardingDestination extends EditRecord
{
    protected static string $resource = ForwardingDestinationResource::class;

    /**
     * `RegisterDestination` is the domain's upsert, and it is what this saves
     * through — so an event name nobody declared is refused here exactly as it
     * is on the way in.
     *
     * It also sets `is_active` to true, which is why this form offers no
     * deactivation toggle: the domain publishes no action that deactivates a
     * destination, and a checkbox here would have to write the column directly.
     * That is a gap in the domain package rather than one this panel should
     * paper over; see docs/runbook.md.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var array<int, mixed> $names */
        $names = is_array($data['forwarded_event_names'] ?? null) ? $data['forwarded_event_names'] : [];

        return App::make(RegisterDestination::class)(
            PanelTenant::current(),
            (string) $record->getAttribute('destination_ref'),
            (string) $data['name'],
            array_values(array_map(static fn (mixed $name): string => (string) $name, $names)),
        );
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
