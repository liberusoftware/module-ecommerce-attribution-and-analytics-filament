<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterDestination;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\ForwardingDestinationResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class CreateForwardingDestination extends CreateRecord
{
    protected static string $resource = ForwardingDestinationResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var array<int, mixed> $names */
        $names = is_array($data['forwarded_event_names'] ?? null) ? $data['forwarded_event_names'] : [];

        return App::make(RegisterDestination::class)(
            PanelTenant::current(),
            (string) $data['destination_ref'],
            (string) $data['name'],
            array_values(array_map(static fn (mixed $name): string => (string) $name, $names)),
        );
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
